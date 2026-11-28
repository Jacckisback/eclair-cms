<?php
// SPDX-License-Identifier: AGPL-3.0-only
// Copyright (c) 2026 Thierry Gustin
declare(strict_types=1);

namespace Eclair;

defined('ECLAIR') || exit;

/**
 * Clés d'accès (passkeys) : WebAuthn niveau 2 en PHP pur, signatures vérifiées par openssl (ES256, RS256) et sodium (EdDSA).
 *
 * Une clé d'accès remplace le mot de passe ET le code de double authentification : la vérification de l'utilisateur par
 * l'appareil (empreinte, visage, code) est exigée, et contrôlée ici (drapeau UV). Attestation « none » : le site ne cherche
 * pas à connaître le modèle de l'appareil, aucune déclaration ni chaîne de certificats n'est lue. Les clés publiques sont
 * rangées avec le compte (data/users.php, modifié sous le verrou des données) :
 *   $user['passkeys'] = ['handle' => identifiant WebAuthn du compte, 'keys' => [['id', 'alg', 'pub', 'count', 'name',
 *   'created', 'used', 'last'], …]]
 * Ce fichier n'est chargé que par les pages et les demandes qui s'en servent.
 */
final class Passkeys
{
    /** Clés par compte. */
    public const MAX = 5;
    /** Durée de vie d'un défi, en secondes. */
    private const TTL = 300;
    /**
     * Clé publique P-256 sans propriétaire (sa clé privée n'a jamais été gardée) : vérifiée, et toujours refusée, à la place
     * d'une clé inconnue, pour que la réponse prenne le même temps que le compte existe ou non.
     */
    private const DUMMY = ['alg' => -7, 'pub' => 'MFkwEwYHKoZIzj0CAQYIKoZIzj0DAQcDQgAEyiLdLRR3qY7EsF71JFbOSwkJn56Xn8op-QTHmhq7CVeWyZNrp3kS-19kbnwRhMWrjUWeCiN-CdeSSvlSfxPypA'];

    /* ───────────────────────────── Disponibilité ───────────────────────────── */

    /** Algorithmes de signature vérifiables ici (identifiants COSE, par ordre de préférence) : ES256 et RS256 avec openssl, EdDSA avec sodium. */
    public static function algorithms(): array
    {
        $ssl = function_exists('openssl_verify') && defined('OPENSSL_KEYTYPE_EC');
        return array_merge($ssl ? [-7] : [], function_exists('sodium_crypto_sign_verify_detached') ? [-8] : [], $ssl ? [-257] : []);
    }

    /**
     * Où WebAuthn peut servir : [origine exacte (schéma + hôte + port), identifiant du site (l'hôte seul), ''], ou
     * ['', '', raison] : « crypto » (ni openssl ni sodium), « host » (ce n'est pas l'adresse officielle du site) ou « https »
     * (contexte non sécurisé).
     * L'adresse des réglages, une fois vérifiée (Settings::verified), fait foi : ni l'origine attendue ni l'identifiant du
     * site ne dépendent alors des en-têtes de la requête (proxy, X-Forwarded-Proto) ; la requête doit seulement viser cet hôte.
     * Sans adresse vérifiée, schéma et hôte sont ceux que le noyau lit dans la requête (Req::isHttps, Req::host).
     */
    public static function site(): array
    {
        if (self::algorithms() === []) {
            return ['', '', 'crypto'];
        }
        $scheme = Req::isHttps() ? 'https' : 'http';
        $host = Req::host();
        if (Settings::verified()) {
            $p = parse_url((string) Settings::get('url')) ?: [];
            $scheme = strtolower((string) ($p['scheme'] ?? ''));
            $official = strtolower((string) ($p['host'] ?? '')) . (isset($p['port']) ? ':' . $p['port'] : '');
            if (self::bare($scheme, $official) !== self::bare($scheme, $host)) {
                return ['', '', 'host'];
            }
        }
        $host = self::bare($scheme, $host);
        $id = (string) preg_replace('/:\d+$/', '', $host);
        // Contexte sécurisé : https, ou http sur localhost. Une adresse IP n'est jamais un identifiant de site valide.
        $local = $id === 'localhost' || str_ends_with($id, '.localhost');
        if (($scheme !== 'https' && !($scheme === 'http' && $local)) || str_starts_with($id, '[') || filter_var($id, FILTER_VALIDATE_IP) !== false) {
            return ['', '', 'https'];
        }
        return [$scheme . '://' . $host, $id, ''];
    }

    /** La fonction peut-elle servir à cette adresse ? */
    public static function available(): bool
    {
        return self::site()[2] === '';
    }

    /** Pourquoi les clés d'accès ne sont pas proposées ici (expliqué dans « Mon profil »). */
    public static function unavailable(string $why): string
    {
        return match ($why) {
            'crypto' => t('Les clés d’accès demandent l’extension PHP openssl ou sodium : active-la dans le panneau PHP de ton hébergeur.'),
            'host' => t('Les clés d’accès ne fonctionnent que sur l’adresse officielle du site : {url}', ['url' => (string) Settings::get('url')]),
            default => t('Les clés d’accès exigent une connexion sécurisée : elles ne fonctionnent que sur un site en https://, avec un nom de domaine.'),
        };
    }

    /** Hôte sans le port par défaut du schéma : la forme que le navigateur donne à une origine. */
    private static function bare(string $scheme, string $host): string
    {
        return (string) preg_replace($scheme === 'https' ? '/:443$/' : '/:80$/', '', $host);
    }

    /* ───────────────────────────── Mon profil ───────────────────────────── */

    /** Clés d'accès d'un compte (liste toujours bien formée, même si le fichier des comptes a été modifié à la main). */
    public static function keys(array $user): array
    {
        $keys = $user['passkeys']['keys'] ?? [];
        return is_array($keys) ? array_values(array_filter($keys, static fn (mixed $k): bool => is_array($k) && is_string($k['id'] ?? null))) : [];
    }

    /**
     * POST api/passkey, en deux temps. Sans réponse d'authentificateur : action sensible confirmée par le mot de passe,
     * puis défi et options de navigator.credentials.create(). Avec (champ « attestation ») : réponse vérifiée, clé
     * enregistrée. Le défi, lié à la session et au compte, n'est donné qu'après la confirmation : le présenter la prouve.
     */
    public static function register(array $user): never
    {
        [$origin, $rp, $why] = self::site();
        $uid = (string) $user['id'];
        if ($why !== '') {
            Http::json(['ok' => false, 'error' => self::unavailable($why)], 400);
        }
        // Mot de passe provisoire : il se remplace d'abord (Admin::handle le refuse déjà pour cette adresse).
        if (!empty($user['must_change'])) {
            Http::json(['ok' => false, 'error' => t('Choisis d’abord ton mot de passe personnel (page Mon profil).')], 403);
        }
        $full = t('Tu as déjà {n} clés d’accès : supprimes-en une pour en ajouter une autre.', ['n' => self::MAX]);
        if (Req::input('attestation') === '') {
            if (!Auth::confirmed($user)) {
                Http::json(['ok' => false, 'error' => t('Mot de passe incorrect.')], 403);
            }
            // Identifiant WebAuthn du compte (user.id) : 32 octets aléatoires créés une fois, ni l'e-mail ni l'identifiant interne.
            $saved = Users::update($uid, static function (array $u): ?array {
                if (is_string($u['passkeys']['handle'] ?? null) && $u['passkeys']['handle'] !== '') {
                    return null;
                }
                $u['passkeys'] = ['handle' => self::b64(random_bytes(32)), 'keys' => self::keys($u)];
                return $u;
            });
            $keys = $saved ? self::keys($saved) : [];
            if (!$saved || count($keys) >= self::MAX) {
                Http::json(['ok' => false, 'error' => $full], 400);
            }
            Http::json(['ok' => true, 'publicKey' => [
                'challenge' => self::issue('create', $uid),
                'rp' => ['id' => $rp, 'name' => (string) Settings::get('name')],
                'user' => ['id' => $saved['passkeys']['handle'], 'name' => (string) $saved['email'], 'displayName' => (string) $saved['name']],
                'pubKeyCredParams' => array_map(static fn (int $alg): array => ['type' => 'public-key', 'alg' => $alg], self::algorithms()),
                // Les clés déjà enregistrées : un même appareil n'est pas ajouté deux fois.
                'excludeCredentials' => array_map(static fn (array $k): array => ['type' => 'public-key', 'id' => $k['id']], $keys),
                // Clé découvrable exigée : la connexion ne donne aucune liste de clés (allowCredentials vide), une clé qui ne
                // l'est pas serait enregistrée sans jamais pouvoir servir. requireResidentKey : même demande, anciens navigateurs.
                'authenticatorSelection' => ['residentKey' => 'required', 'requireResidentKey' => true, 'userVerification' => 'required'],
                'attestation' => 'none',
                'timeout' => self::TTL * 1000,
            ]]);
        }
        [$challenge] = self::take('create', $uid);
        $key = self::attested(self::bin(Req::input('attestation'), 4096), self::bin(Req::input('client'), 4096), $challenge, $origin, $rp);
        $state = 'refused';
        if ($key !== null) {
            $key += ['name' => Sanitize::text(Req::input('label'), 40) ?: t('Clé d’accès'), 'created' => time(), 'used' => 0, 'last' => ''];
            Users::update($uid, static function (array $u) use ($key, &$state): ?array {
                // Revérifié sous verrou : 5 clés au plus par compte, et un identifiant de clé ne sert qu'une fois sur tout le site.
                $keys = self::keys($u);
                $state = count($keys) >= self::MAX ? 'full' : (self::find($key['id']) !== null || !is_string($u['passkeys']['handle'] ?? null) ? 'refused' : 'ok');
                if ($state !== 'ok') {
                    return null;
                }
                $u['passkeys']['keys'] = [...$keys, $key];
                return $u;
            });
        }
        if ($state !== 'ok') {
            Http::json(['ok' => false, 'error' => $state === 'full' ? $full : t('Clé d’accès refusée : recommence l’ajout.')], 400);
        }
        Log::security('passkey_added');
        Session::flash('ok', t('Clé d’accès ajoutée : tu peux maintenant te connecter avec elle.'));
        Http::json(['ok' => true]);
    }

    /** Supprime une clé d'un compte ; false si elle n'y est pas. */
    public static function remove(string $uid, string $id): bool
    {
        $done = false;
        Users::update($uid, static function (array $u) use ($id, &$done): ?array {
            $keys = self::keys($u);
            $kept = array_values(array_filter($keys, static fn (array $k): bool => $k['id'] !== $id));
            $done = count($kept) < count($keys);
            if (!$done) {
                return null;
            }
            $u['passkeys']['keys'] = $kept;
            return $u;
        });
        return $done;
    }

    /* ───────────────────────────── Connexion ───────────────────────────── */

    /**
     * POST login/passkey, en deux temps. Sans réponse d'authentificateur : défi et options de navigator.credentials.get(),
     * sans liste de clés (clés découvrables) : la réponse ne dit rien d'aucun compte. Avec (champ « id ») : réponse vérifiée
     * et session ouverte. Mêmes limites de tentatives, même journal et même ouverture de session que la connexion par mot
     * de passe ; un refus a toujours la même réponse, que la clé soit inconnue, supprimée, d'un autre compte ou mal signée.
     * Tant qu'aucun compte n'a de clé (la page de connexion ne montre alors pas le bouton), cette adresse ne fait rien.
     */
    public static function login(): never
    {
        [$origin, $rp, $why] = self::site();
        if (!Req::isPost() || $why !== '' || array_filter(Users::all(), [self::class, 'keys']) === []) {
            Http::redirect(admin_url('login'));
        }
        if (!Security::checkFormToken()) {
            Http::json(['ok' => false, 'error' => t('Session expirée : réessaie.')], 419);
        }
        // Déjà connecté (dans un autre onglet) : rien à vérifier, la page de connexion n'a plus qu'à s'en aller.
        if (Auth::user()) {
            Http::json(['ok' => true, 'next' => admin_url()]);
        }
        $locked = t('Trop de tentatives. Par sécurité, réessaie dans quelques minutes.');
        $id = mb_substr(Req::input('id'), 0, 1400);
        if ($id === '') {
            // Une tentative est réservée dès le défi : au plus une session anonyme par tentative comptée. Le compteur est celui
            // de l'appareil s'il est reconnu pour un compte (son propriétaire n'est pas bloqué par les essais des autres, comme
            // pour le mot de passe), sinon celui du réseau.
            $limits = array_slice(Auth::limits('', null), 0, 1, true);
            foreach (Users::all() as $u) {
                $own = Auth::limits((string) $u['email'], $u);
                if (str_starts_with((string) array_key_first($own), 'login-dev:')) {
                    $limits = $own;
                    break;
                }
            }
            $held = self::reserve($limits, [], '');
            if ($held === null) {
                self::refuse($locked, 429);
            }
            Http::json(['ok' => true, 'publicKey' => [
                'challenge' => self::issue('get', '', $held),
                'rpId' => $rp,
                'allowCredentials' => [],
                'userVerification' => 'required',
                'timeout' => self::TTL * 1000,
            ]]);
        }
        [$challenge, $held] = self::take('get', '');
        if ($challenge === '') {
            self::refuse(t('Délai dépassé : recommence la connexion.'), 401);
        }
        $found = self::find($id);
        $owner = $found[0] ?? null;
        $email = (string) ($owner['email'] ?? '');
        // Compteurs du compte visé, comme pour le mot de passe ; une clé inconnue a le sien, calculé de la même façon.
        $held = self::reserve(Auth::limits($owner ? $email : 'passkey|' . $id, $owner), $held, $email);
        if ($held === null) {
            self::refuse($locked, 429);
        }
        // Même travail que la clé soit connue ou non : une clé sans propriétaire est vérifiée (et refusée) à sa place.
        $count = self::asserted($found[1] ?? self::DUMMY, self::bin(Req::input('auth'), 1024), self::bin(Req::input('client'), 4096),
            self::bin(Req::input('sig'), 1024), $challenge, $origin, $rp);
        // L'authentificateur rend l'identifiant WebAuthn du compte (clé découvrable) : il doit être celui du propriétaire de la clé.
        $handle = (string) ($owner['passkeys']['handle'] ?? '');
        $state = $count === null || $owner === null || $handle === '' || !hash_equals($handle, Req::input('user')) ? 'refused' : 'gone';
        $user = null;
        if ($state === 'gone') {
            $mark = hash('sha256', $challenge);
            $user = Users::update((string) $owner['id'], static function (array $u) use ($id, $count, $mark, &$state): ?array {
                // Sous verrou, sur le compte tel qu'il est maintenant : clé toujours enregistrée, mot de passe personnel choisi,
                // défi jamais encore accepté pour cette clé (deux demandes simultanées avec la même réponse : une seule passe),
                // compteur de signatures qui avance (sinon la clé a peut-être été copiée).
                $keys = self::keys($u);
                foreach ($keys as $i => $k) {
                    if ($k['id'] !== $id) {
                        continue;
                    }
                    $last = (int) ($k['count'] ?? 0);
                    $state = match (true) {
                        !empty($u['must_change']) => 'must_change',
                        hash_equals((string) ($k['last'] ?? ''), $mark) => 'replay',
                        ($count !== 0 || $last !== 0) && $count <= $last => 'counter',
                        default => 'ok',
                    };
                    if ($state !== 'ok') {
                        return null;
                    }
                    $keys[$i] = ['count' => $count, 'used' => time(), 'last' => $mark] + $k;
                    $u['passkeys']['keys'] = $keys;
                    return $u;
                }
                return null;
            });
        }
        // Session ouverte comme après un mot de passe (nouvel identifiant, version du compte), mais sans la confirmation
        // « mot de passe saisi récemment » : les actions sensibles le demanderont.
        if ($state !== 'ok' || $user === null || !Auth::login($user, false)) {
            if ($state === 'counter') {
                Log::security('passkey_counter', ['email' => $email]);
            }
            Log::security('login_failed', ['email' => $email, 'via' => 'passkey']);
            self::refuse(t('Connexion par clé d’accès refusée. Réessaie, ou utilise ton mot de passe.'), 401);
        }
        foreach (array_keys($held) as $key) {
            RateLimit::release((string) $key);
        }
        unset($_SESSION['pending'], $_SESSION['next']);
        $next = Req::input('next');
        Http::json(['ok' => true, 'next' => preg_match('~^/[a-z0-9/_-]*$~', $next) ? admin_url(ltrim($next, '/')) : admin_url()]);
    }

    /**
     * Réserve une tentative sur chaque compteur pas encore tenu, avant toute vérification (RateLimit::attempt).
     * Renvoie les compteurs tenus, à rendre si la connexion réussit, ou null si l'un d'eux est bloqué.
     */
    private static function reserve(array $limits, array $held, string $email): ?array
    {
        foreach ($limits as $key => [$max, $window, $block]) {
            if (isset($held[$key])) {
                continue;
            }
            if (!RateLimit::attempt((string) $key, $max, $window, $block, $fresh)) {
                if ($fresh) {
                    Log::security('login_locked', ['email' => $email, 'via' => 'passkey']);
                }
                return null;
            }
            $held[$key] = true;
        }
        return $held;
    }

    /** Refus d'une connexion : la session anonyme qui ne portait que le défi ne laisse aucun fichier derrière elle. */
    private static function refuse(string $error, int $status): never
    {
        if (session_status() === PHP_SESSION_ACTIVE && $_SESSION === []) {
            Session::end();
        }
        Http::json(['ok' => false, 'error' => $error], $status);
    }

    /** Propriétaire d'une clé : [compte, clé], ou null. */
    private static function find(string $id): ?array
    {
        foreach (Users::all() as $u) {
            foreach (self::keys($u) as $k) {
                if ($k['id'] === $id) {
                    return [$u, $k];
                }
            }
        }
        return null;
    }

    /* ───────────────────────────── Défis ───────────────────────────── */

    /**
     * Nouveau défi : 32 octets aléatoires, liés à la session (et, pour un ajout, au compte), valables 5 minutes.
     * Un seul défi en attente par session : le nouveau remplace le précédent.
     */
    private static function issue(string $op, string $uid, array $held = []): string
    {
        $challenge = self::b64(random_bytes(32));
        Session::start();
        $_SESSION['passkey'] = ['c' => $challenge, 'op' => $op, 'uid' => $uid, 'held' => $held, 't' => time()];
        return $challenge;
    }

    /**
     * Défi en attente, retiré de la session avant toute vérification : il ne sert qu'une fois, que la suite réussisse ou non.
     * Renvoie [défi, compteurs réservés avec lui] ; le défi est vide s'il n'y en a pas pour cette opération et ce compte,
     * ou s'il a expiré.
     */
    private static function take(string $op, string $uid): array
    {
        $p = Session::resume() ? ($_SESSION['passkey'] ?? null) : null;
        unset($_SESSION['passkey']);
        if (!is_array($p) || ($p['op'] ?? '') !== $op || (string) ($p['uid'] ?? '') !== $uid || !is_string($p['c'] ?? null)
            || time() - (int) ($p['t'] ?? 0) > self::TTL) {
            return ['', []];
        }
        return [$p['c'], is_array($p['held'] ?? null) ? $p['held'] : []];
    }

    /* ───────────────────────────── Vérifications WebAuthn ───────────────────────────── */

    /**
     * Réponse d'inscription (WebAuthn § 7.1) : clientDataJSON, puis objet d'attestation au format « none » exactement
     * (ni déclaration, ni certificat, ni octet en trop). Renvoie la clé à enregistrer ['id', 'alg', 'pub', 'count'], ou null.
     */
    private static function attested(string $object, string $json, string $challenge, string $origin, string $rp): ?array
    {
        if (self::client($json, 'webauthn.create', $challenge, $origin) === null) {
            return null;
        }
        try {
            $at = 0;
            $o = self::cbor($object, $at);
        } catch (\UnexpectedValueException) {
            return null;
        }
        if ($at !== strlen($object) || !is_array($o) || count($o) !== 3 || ($o['fmt'] ?? null) !== 'none' || ($o['attStmt'] ?? null) !== []
            || !is_string($o['authData'] ?? null)) {
            return null;
        }
        return self::authenticator($o['authData'], $rp, true);
    }

    /**
     * Réponse de connexion (WebAuthn § 7.2) pour une clé enregistrée : clientDataJSON, données de l'authentificateur, puis
     * signature sur « données de l'authentificateur || SHA-256(clientDataJSON) ». Renvoie le compteur de signatures, ou null.
     */
    private static function asserted(array $key, string $auth, string $json, string $sig, string $challenge, string $origin, string $rp): ?int
    {
        $hash = self::client($json, 'webauthn.get', $challenge, $origin);
        $data = $hash === null ? null : self::authenticator($auth, $rp, false);
        return $data !== null && self::verify($key, $auth . $hash, $sig) ? $data['count'] : null;
    }

    /**
     * clientDataJSON : type de cérémonie, défi (comparé en temps constant) et origine exacte du site, jamais depuis le cadre
     * d'un autre site. Renvoie son empreinte SHA-256 (elle fait partie du message signé), ou null.
     */
    private static function client(string $json, string $type, string $challenge, string $origin): ?string
    {
        $c = json_decode($json, true, 8);
        if ($challenge === '' || $origin === '' || !is_array($c) || ($c['type'] ?? null) !== $type
            || !is_string($c['challenge'] ?? null) || !hash_equals($challenge, $c['challenge'])
            || ($c['origin'] ?? null) !== $origin || ($c['crossOrigin'] ?? false) !== false) {
            return null;
        }
        return hash('sha256', $json, true);
    }

    /**
     * Données de l'authentificateur (WebAuthn § 6.1) : empreinte de l'identifiant du site, drapeaux, compteur de signatures
     * puis, à l'inscription seulement, identifiant et clé publique de la clé créée. Présence (UP) et vérification (UV) de
     * l'utilisateur exigées. Des extensions annoncées (ED) doivent former une table CBOR valide ; aucun octet en trop.
     * Renvoie ['count'] (et 'id', 'alg', 'pub' à l'inscription), ou null.
     */
    private static function authenticator(string $d, string $rp, bool $create): ?array
    {
        $n = strlen($d);
        if ($n < 37 || !hash_equals(hash('sha256', $rp, true), substr($d, 0, 32))) {
            return null;
        }
        $flags = ord($d[32]);
        // UP (0x01) et UV (0x04) ; AT (0x40 : clé créée jointe) à l'inscription, et seulement là.
        if (($flags & 0x05) !== 0x05 || (($flags & 0x40) !== 0) !== $create) {
            return null;
        }
        $out = ['count' => (int) unpack('N', $d, 33)[1]];
        $at = 37;
        try {
            if ($create) {
                // AAGUID (16 octets, ignoré : aucune attestation), longueur de l'identifiant (2 octets), identifiant, clé COSE.
                $len = $n >= 55 ? (int) unpack('n', $d, 53)[1] : 0;
                if ($len < 1 || $len > 1023 || $n < 55 + $len) {
                    return null;
                }
                $at = 55 + $len;
                $key = self::cose(self::cbor($d, $at));
                if ($key === null) {
                    return null;
                }
                $out = ['id' => self::b64(substr($d, 55, $len))] + $key + $out;
            }
            if (($flags & 0x80) !== 0 && !is_array(self::cbor($d, $at))) {
                return null;
            }
        } catch (\UnexpectedValueException) {
            return null;
        }
        return $at === $n ? $out : null;
    }

    /**
     * Clé publique COSE (RFC 9052) d'un algorithme proposé, avec ses paramètres exacts et rien d'autre. Renvoie
     * ['alg', 'pub'], ou null : pour ES256 et RS256, « pub » est la clé au format SubjectPublicKeyInfo (DER), acceptée par
     * openssl (un point hors de la courbe est refusé) ; pour EdDSA, les 32 octets de la clé Ed25519. En base64url.
     */
    private static function cose(mixed $k): ?array
    {
        $alg = is_array($k) ? ($k[3] ?? null) : null;
        if (!is_int($alg) || !in_array($alg, self::algorithms(), true)) {
            return null;
        }
        $bytes = static fn (int $label, int $min, int $max): string => is_string($k[$label] ?? null) && strlen($k[$label]) >= $min && strlen($k[$label]) <= $max ? $k[$label] : '';
        // EdDSA : type OKP (1), courbe Ed25519 (6), x.
        if ($alg === -8) {
            $x = $bytes(-2, 32, 32);
            return count($k) === 4 && ($k[1] ?? null) === 1 && ($k[-1] ?? null) === 6 && $x !== '' ? ['alg' => $alg, 'pub' => self::b64($x)] : null;
        }
        if ($alg === -7) {
            // ES256 : type EC2 (2), courbe P-256 (1), x et y de 32 octets (point non compressé).
            $x = $bytes(-2, 32, 32);
            $y = $bytes(-3, 32, 32);
            if (count($k) !== 5 || ($k[1] ?? null) !== 2 || ($k[-1] ?? null) !== 1 || $x === '' || $y === '') {
                return null;
            }
            $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . "\x04" . $x . $y;
        } else {
            // RS256 : type RSA (3), module n de 2048 à 4096 bits, exposant e = 65537.
            $n = ltrim($bytes(-1, 256, 513), "\0");
            if (count($k) !== 4 || ($k[1] ?? null) !== 3 || strlen($n) < 256 || ltrim($bytes(-2, 1, 8), "\0") !== "\x01\x00\x01") {
                return null;
            }
            // DER : chaque élément ci-dessous dépasse 255 octets, sa longueur tient donc toujours sur deux octets (0x82).
            $seq = static fn (string $tag, string $body): string => $tag . "\x82" . pack('n', strlen($body)) . $body;
            $modulus = $seq("\x02", (ord($n[0]) > 0x7f ? "\0" : '') . $n);
            $der = $seq("\x30", hex2bin('300d06092a864886f70d0101010500') . $seq("\x03", "\0" . $seq("\x30", $modulus . "\x02\x03\x01\x00\x01")));
        }
        $pub = self::b64($der);
        $details = ($res = @openssl_pkey_get_public(self::pem($pub))) ? openssl_pkey_get_details($res) : false;
        $ok = is_array($details) && ($alg === -7
            ? $details['type'] === OPENSSL_KEYTYPE_EC && ($details['ec']['curve_name'] ?? '') === 'prime256v1'
            : $details['type'] === OPENSSL_KEYTYPE_RSA && $details['bits'] >= 2048 && $details['bits'] <= 4096);
        return $ok ? ['alg' => $alg, 'pub' => $pub] : null;
    }

    /** Signature d'une clé enregistrée : ES256 et RS256 par openssl (SHA-256), EdDSA par sodium (64 octets). */
    private static function verify(array $key, string $data, string $sig): bool
    {
        $alg = (int) ($key['alg'] ?? 0);
        $pub = (string) ($key['pub'] ?? '');
        try {
            if ($alg === -8) {
                $raw = self::bin($pub, 32);
                return function_exists('sodium_crypto_sign_verify_detached') && strlen($raw) === 32 && strlen($sig) === 64
                    && sodium_crypto_sign_verify_detached($sig, $data, $raw);
            }
            return ($alg === -7 || $alg === -257) && $sig !== '' && function_exists('openssl_verify')
                && @openssl_verify($data, $sig, self::pem($pub), OPENSSL_ALGO_SHA256) === 1;
        } catch (\Throwable) {
            return false;
        }
    }

    private static function pem(string $pub): string
    {
        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode(self::bin($pub, 1024)), 64, "\n") . "-----END PUBLIC KEY-----\n";
    }

    /**
     * Décodeur CBOR minimal et strict (RFC 8949, forme canonique de CTAP2) pour l'objet d'attestation, la clé COSE et les
     * extensions de l'authentificateur : entiers, chaînes d'octets, textes UTF-8, booléens et tables à clés entières ou
     * textuelles. Tout le reste est refusé : tableaux, étiquettes, flottants, null, longueurs indéfinies, entiers et longueurs
     * qui ne sont pas sous leur forme la plus courte, clés en double, plus de 8 entrées par table ou de 4 niveaux.
     * Lit UNE valeur à la position $at et avance $at : à l'appelant de refuser les octets en trop. Textes et chaînes
     * d'octets deviennent tous deux des chaînes PHP (aucune vérification ne dépend de leur différence).
     *
     * @throws \UnexpectedValueException
     */
    private static function cbor(string $d, int &$at, int $depth = 0): int|string|bool|array
    {
        $n = strlen($d);
        $head = $at < $n && $depth < 4 ? ord($d[$at++]) : 0xff;
        $major = $head >> 5;
        $arg = $head & 31;
        if ($major === 7 && ($arg === 20 || $arg === 21)) {
            return $arg === 21;
        }
        if ($major > 5 || $major === 4 || $arg > 27) {
            throw new \UnexpectedValueException('CBOR');
        }
        if ($arg >= 24) {
            $size = 1 << ($arg - 24); // argument sur 1, 2, 4 ou 8 octets
            $min = [24, 0x100, 0x10000, 0x100000000][$arg - 24];
            // Au-delà de ce qu'un entier PHP peut porter (8 octets, bit de poids fort à 1) : refusé.
            if ($size > $n - $at || ($size === 8 && ord($d[$at]) > 0x7f)) {
                throw new \UnexpectedValueException('CBOR');
            }
            for ($arg = 0, $i = 0; $i < $size; $i++) {
                $arg = ($arg << 8) | ord($d[$at++]);
            }
            if ($arg < $min) {
                throw new \UnexpectedValueException('CBOR');
            }
        }
        if ($major < 2) {
            return $major === 0 ? $arg : -1 - $arg;
        }
        if ($major === 5) {
            if ($arg > 8) {
                throw new \UnexpectedValueException('CBOR');
            }
            $map = [];
            for ($i = 0; $i < $arg; $i++) {
                $kind = $at < $n ? ord($d[$at]) >> 5 : 7;
                $key = self::cbor($d, $at, $depth + 1);
                // Clé entière (0, 1) ou textuelle (3), jamais deux fois ; un texte que PHP confondrait avec un entier (« 3 ») est refusé.
                if (($kind > 1 && $kind !== 3) || ($kind === 3 && preg_match('/^-?\d+$/', (string) $key)) || array_key_exists($key, $map)) {
                    throw new \UnexpectedValueException('CBOR');
                }
                $map[$key] = self::cbor($d, $at, $depth + 1);
            }
            return $map;
        }
        if ($arg > $n - $at) {
            throw new \UnexpectedValueException('CBOR');
        }
        $s = substr($d, $at, $arg);
        $at += $arg;
        if ($major === 3 && !mb_check_encoding($s, 'UTF-8')) {
            throw new \UnexpectedValueException('CBOR');
        }
        return $s;
    }

    /* ───────────────────────────── base64url ───────────────────────────── */

    private static function b64(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    /** Décodage base64url strict : alphabet exact, forme canonique, taille bornée ; chaîne vide si refusé. */
    private static function bin(string $b64, int $max): string
    {
        if ($b64 === '' || strlen($b64) > intdiv($max * 4 + 2, 3) || !preg_match('/^[A-Za-z0-9_-]+$/', $b64)) {
            return '';
        }
        $bin = base64_decode(strtr($b64, '-_', '+/'), true);
        return is_string($bin) && self::b64($bin) === $b64 ? $bin : '';
    }
}
