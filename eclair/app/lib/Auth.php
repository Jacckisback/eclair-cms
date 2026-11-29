<?php
// SPDX-License-Identifier: AGPL-3.0-only
// Copyright (c) 2026 Thierry Gustin
declare(strict_types=1);

namespace Eclair;

defined('ECLAIR') || exit;

/** Connexion, double authentification, durée de session et permissions. */
final class Auth
{
    private const ABSOLUTE = 172800; // une session ne dure jamais plus de 48 h
    private const SUDO = 900;        // actions sensibles : mot de passe redemandé au-delà de 15 min
    private const DEVICE = 'eclair_dev';
    private const EDITOR_CAN = ['content', 'media', 'categories', 'menus', 'messages', 'redirects'];
    /**
     * Contributeur : ses brouillons et ses images seulement. « publish » (mettre en ligne, modifier ou retirer ce qui l'est,
     * changer ou supprimer une image) reste aux rédacteurs et aux administrateurs : voir Content::save.
     */
    private const CONTRIBUTOR_CAN = ['content', 'media'];
    /**
     * Compteur « par compte » : l'e-mail est rangé dans un groupe signé par la clé du site (3 chiffres hexadécimaux,
     * 4 096 groupes). Des e-mails inventés ne créent donc jamais plus de 4 096 fichiers, et un compte existant ou non
     * se comporte pareil (aucune énumération possible).
     */
    private const ACCOUNT_GROUP = 3;
    /** Vérifications de mot de passe simultanées pour les inconnus (Argon2id : 19 Mio chacune sur un mutualisé). */
    private const SLOTS = 2;
    /** Attente maximale d'une place de vérification (secondes) avant de répondre « busy ». */
    private const WAIT = 5.0;
    /** Fichier de secours FTP daté de plus d'une heure dans le futur (horloge faussée) : refusé, comme un fichier trop vieux. */
    private const RESET_SKEW = 3600;
    /** Mots de passe d'exemple des guides (7 langues) : recopiés tels quels, ils seraient connus de tous. */
    private const RESET_EXAMPLES = ['tonnouveaumotdepasse2026', 'yournewpassword2026', 'deinneuespasswort2026', 'tunuevaclave2026',
        'latuanuovapassword2026', 'suanovasenha2026'];

    private static ?array $user = null;
    private static bool $checked = false;

    public static function user(): ?array
    {
        if (self::$checked) {
            return self::$user;
        }
        self::$checked = true;
        if (empty($_COOKIE[Session::NAME]) || !Settings::installed()) {
            return null;
        }
        Session::start();
        $uid = $_SESSION['uid'] ?? '';
        if (!is_string($uid) || $uid === '') {
            return null;
        }
        $user = Users::find($uid);
        $now = time();
        $idle = max(15, (int) Settings::get('security.idle', 240)) * 60;
        if (!$user
            || (int) ($user['ver'] ?? 1) !== (int) ($_SESSION['ver'] ?? 0)
            || $now - (int) ($_SESSION['last'] ?? 0) > $idle
            || $now - (int) ($_SESSION['born'] ?? 0) > self::ABSOLUTE
            || !hash_equals((string) ($_SESSION['ua'] ?? ''), self::fingerprint())) {
            $_SESSION = [];
            return null;
        }
        if ($now - (int) $_SESSION['last'] > 30) {
            $_SESSION['last'] = $now;
        }
        I18n::setLang((string) ($user['lang'] ?? 'fr'));
        return self::$user = $user;
    }

    /** Requête traitée sans compte, quoi qu'envoie le navigateur : la session n'est ni lue, ni ouverte (aperçu partagé, voir Share). */
    public static function anonymous(): void
    {
        self::$checked = true;
        self::$user = null;
    }

    public static function can(string $area): bool
    {
        $user = self::user();
        return $user !== null && self::allows($user, $area);
    }

    /** Ce compte a-t-il ce droit ? Pour un compte qui n'est pas celui de la session (connecteur MCP : jeton, pas de cookie). */
    public static function allows(array $user, string $area): bool
    {
        return match ($user['role'] ?? '') {
            'admin' => true,
            'contributor' => in_array($area, self::CONTRIBUTOR_CAN, true),
            default => in_array($area, self::EDITOR_CAN, true) || $area === 'publish',
        };
    }

    /** Nom d'un rôle, dans la langue de l'administration. */
    public static function roleName(string $role): string
    {
        return match ($role) {
            'admin' => t('Administrateur'),
            'contributor' => t('Contributeur'),
            default => t('Rédacteur'),
        };
    }

    /**
     * Vérifie identifiant + mot de passe.
     * Renvoie « ok », « totp » (code requis), « invalid », « locked » ou « busy ».
     */
    public static function attempt(string $email, string $password): string
    {
        $email = mb_strtolower(trim($email));
        if ($email === '' || strlen($email) > 254 || strlen($password) > 1024) {
            return 'invalid';
        }
        $user = Users::findByEmail($email);
        $keys = self::limits($email, $user);
        foreach ($keys as $key => [$max, $window, $block]) {
            if (!RateLimit::attempt($key, $max, $window, $block, $fresh)) {
                if ($fresh) {
                    Log::security('login_locked', ['email' => $email]);
                }
                return 'locked';
            }
        }
        // Appareil de confiance : il a sa place réservée, un afflux d'inconnus ne peut pas bloquer son propriétaire.
        $slot = self::slot(str_starts_with((string) array_key_first($keys), 'login-dev:'));
        if ($slot === null) {
            foreach (array_keys($keys) as $key) {
                RateLimit::release($key);
            }
            return 'busy';
        }
        try {
            self::resetFromFile($email, $password);
            $user = Users::findByEmail($email);
            // Même coût de calcul que le compte existe ou non (pas d'énumération par le temps de réponse).
            $valid = password_verify($password, (string) ($user['pass'] ?? Keys::dummy())) && $user !== null;
            if ($valid) {
                $user = self::rehash($user, $password);
            }
        } finally {
            flock($slot, LOCK_UN);
            fclose($slot);
        }
        if (!$valid || !$user) {
            Log::security('login_failed', ['email' => $email]);
            return 'invalid';
        }
        if (!empty($user['totp']['on'])) {
            Session::regenerate();
            $_SESSION['pending'] = [
                'uid' => $user['id'],
                'fp' => hash('sha256', (string) $user['pass']),
                'ver' => (int) ($user['ver'] ?? 1),
                'keys' => array_keys($keys),
                't' => time(),
                'n' => 0,
            ];
            return 'totp';
        }
        if (!self::login($user)) {
            return 'invalid';
        }
        foreach (array_keys($keys) as $key) {
            RateLimit::release($key);
        }
        return 'ok';
    }

    /** Deuxième étape : code TOTP ou code de secours, vérifié et consommé sous verrou (usage strictement unique). */
    public static function attemptTotp(string $code): string
    {
        if (!Session::resume()) {
            return 'expired';
        }
        $pending = $_SESSION['pending'] ?? null;
        if (!is_array($pending) || time() - (int) ($pending['t'] ?? 0) > 300) {
            unset($_SESSION['pending']);
            return 'expired';
        }
        $key = 'totp:' . $pending['uid'];
        if (!RateLimit::attempt($key, 10, 900, 900, $fresh)) {
            unset($_SESSION['pending']);
            if ($fresh) {
                self::alertTotp((string) $pending['uid']);
            }
            return 'locked';
        }
        $used = '';
        $user = Users::update((string) $pending['uid'], function (array $u) use ($pending, $code, &$used): ?array {
            if (!hash_equals((string) $pending['fp'], hash('sha256', (string) $u['pass']))
                || (int) ($u['ver'] ?? 1) !== (int) $pending['ver'] || empty($u['totp']['on'])) {
                $used = 'changed';
                return null;
            }
            $step = Totp::verify((string) $u['totp']['secret'], $code, (int) ($u['totp']['last'] ?? 0));
            if ($step !== null) {
                $u['totp']['last'] = $step;
                $used = 'totp';
                return $u;
            }
            $index = array_search(Totp::hashRecovery($code), (array) ($u['totp']['recovery'] ?? []), true);
            if ($index === false) {
                return null;
            }
            array_splice($u['totp']['recovery'], (int) $index, 1);
            $used = 'recovery';
            return $u;
        });
        if (!$user || $used === 'changed') {
            unset($_SESSION['pending']);
            return 'expired';
        }
        if ($used === '') {
            $_SESSION['pending']['n'] = (int) ($pending['n'] ?? 0) + 1;
            Log::security('totp_failed', ['email' => $user['email']]);
            if ($_SESSION['pending']['n'] >= 5) {
                unset($_SESSION['pending']);
                return 'expired';
            }
            return 'invalid';
        }
        if ($used === 'recovery') {
            Log::security('recovery_code_used', ['email' => $user['email']]);
        }
        unset($_SESSION['pending']);
        if (!self::login($user)) {
            return 'expired';
        }
        RateLimit::release($key);
        foreach ((array) ($pending['keys'] ?? []) as $k) {
            RateLimit::release((string) $k);
        }
        return 'ok';
    }

    /**
     * Ouvre la session, juste après une vérification du mot de passe (connexion, changement de mot de passe,
     * installation) : c'est elle qui date la session (born) et la confirmation du mot de passe (sudo).
     * Refuse si le compte a changé depuis la vérification (mot de passe, déconnexion générale, rôle, suppression,
     * double authentification activée) : une connexion lente ne peut rien annuler.
     * $password à false : connexion par clé d'accès (Passkeys). Même session, mais aucun mot de passe n'a été saisi :
     * la confirmation (sudo) n'est pas donnée, les actions sensibles le demanderont.
     */
    public static function login(array $user, bool $password = true): bool
    {
        $now = time();
        $ip = Req::ip();
        $ok = false;
        // Navigateur de confiance pour le compte tel qu'il était (changement de mot de passe) : il le reste.
        $device = self::$user !== null && (string) self::$user['id'] === (string) $user['id'] ? self::device(self::$user) : '';
        $saved = Users::update((string) $user['id'], function (array $u) use ($user, $now, $ip, &$ok): ?array {
            if (!hash_equals((string) $u['pass'], (string) $user['pass'])
                || (int) ($u['ver'] ?? 1) !== (int) ($user['ver'] ?? 1)
                || $u['role'] !== $user['role']
                || !empty($u['totp']['on']) !== !empty($user['totp']['on'])) {
                return null;
            }
            $u['last_login'] = $now;
            $u['last_ip'] = $ip;
            $ok = true;
            return $u;
        });
        if (!$ok || !$saved) {
            return false;
        }
        Session::regenerate();
        $_SESSION['uid'] = $saved['id'];
        $_SESSION['ver'] = (int) ($saved['ver'] ?? 1);
        $_SESSION['born'] = $now;
        $_SESSION['last'] = $now;
        $_SESSION['sudo'] = $password ? $now : 0;
        $_SESSION['ua'] = self::fingerprint();
        unset($_SESSION['csrf']);
        self::$user = $saved;
        self::$checked = true;
        Log::security($password ? 'login' : 'passkey_login', ['email' => $saved['email']]);
        self::trustDevice($saved, $device);
        // Simple indicateur (ni secret, ni adresse de l'administration) pour le bouton « Modifier » du site.
        setcookie('eclair_edit', '1', [
            'expires' => 0,
            'path' => Req::base() . '/',
            'secure' => Req::isHttps(),
            'httponly' => false,
            'samesite' => 'Strict',
        ]);
        return true;
    }

    /**
     * Garde la session en cours après « Déconnecter mes autres appareils » ou « Déconnecter tout le monde » : nouvel
     * identifiant et nouvelle version, mais ni l'âge de la session (born) ni l'heure du dernier mot de passe (sudo) ne
     * changent, car aucun mot de passe n'a été vérifié ici. Refuse si le compte a changé entre-temps (autre
     * déconnexion générale, nouveau mot de passe) : une session ne survit pas ainsi à un changement fait en même temps.
     */
    public static function rebind(array $saved): bool
    {
        if (!Session::resume() || (string) ($_SESSION['uid'] ?? '') !== (string) $saved['id']
            || (int) ($saved['ver'] ?? 1) !== (int) ($_SESSION['ver'] ?? 0) + 1) {
            return false;
        }
        $device = self::$user !== null && (string) self::$user['id'] === (string) $saved['id'] ? self::device(self::$user) : '';
        Session::regenerate();
        $_SESSION['ver'] = (int) ($saved['ver'] ?? 1);
        unset($_SESSION['csrf']);
        self::$user = $saved;
        self::$checked = true;
        // Ce navigateur reste un appareil de confiance s'il l'était ; ceux des autres sessions sont oubliés.
        if ($device !== '') {
            self::trustDevice($saved, $device);
        }
        return true;
    }

    public static function logout(): void
    {
        $user = self::user();
        if ($user) {
            Log::security('logout', ['email' => $user['email']]);
        }
        Session::end();
        setcookie('eclair_edit', '', ['expires' => time() - 3600, 'path' => Req::base() . '/']);
        self::$user = null;
    }

    /**
     * Met l'empreinte du mot de passe aux paramètres actuels, seulement si elle n'a pas changé entre-temps.
     * Renvoie le compte à jour, ou null si un changement concurrent l'a modifié.
     */
    private static function rehash(array $user, string $password): ?array
    {
        if (!Security::needsRehash((string) $user['pass'])) {
            return $user;
        }
        $old = (string) $user['pass'];
        $new = Security::hashPassword($password);
        $ok = false;
        $saved = Users::update((string) $user['id'], function (array $u) use ($old, $new, &$ok): ?array {
            if (!hash_equals((string) $u['pass'], $old)) {
                return null;
            }
            $ok = true;
            return ['pass' => $new] + $u;
        });
        return $ok ? $saved : null;
    }

    /** Déconnecte tous les appareils d'un compte (incrémente sa version de session). */
    public static function revokeAll(string $id): ?array
    {
        $saved = Users::update($id, fn (array $u): array => ['ver' => (int) ($u['ver'] ?? 1) + 1] + $u);
        if ($saved !== null) {
            self::revokeAccess($id);
        }
        return $saved;
    }

    /**
     * Accès d'un compte retirés (déconnexion générale ou des autres appareils, nouveau mot de passe, réinitialisation par un
     * administrateur ou par FTP, compte supprimé) : ses connexions MCP et ses autres sessions sont effacées, pas seulement
     * refusées par la version du compte. Une sauvegarde restaurée remet data/users.php avec l'ancienne version, mais jamais
     * data/ai/ ni data/sessions/ : elle ne peut donc plus les réveiller.
     * Les clés d'accès (Passkeys) ne sont pas touchées ici : elles restent après un nouveau mot de passe ou une déconnexion
     * générale, et ne sont effacées que par une réinitialisation (administrateur, FTP) ou avec le compte.
     */
    public static function revokeAccess(string $id): void
    {
        Mcp::revokeUser($id);
        Session::revokeUser($id);
    }

    /**
     * Actions sensibles (sauvegarde, gestion des comptes, adresse de l'administration…) :
     * mot de passe saisi il y a moins de 15 minutes, ou fourni avec la demande (champ « confirm_password »).
     */
    public static function confirmed(array $user): bool
    {
        if (self::fresh()) {
            return true;
        }
        if (self::checkPassword($user, Req::input('confirm_password')) !== 'ok') {
            return false;
        }
        $_SESSION['sudo'] = time();
        return true;
    }

    /**
     * Mot de passe d'une personne connectée (confirmation d'une action sensible, profil) : au plus 10 essais faux par
     * 15 minutes et par compte, et vérifié dans une place de vérification comme une connexion (mémoire bornée).
     * Renvoie « ok », « invalid », « locked » ou « busy ».
     */
    public static function checkPassword(array $user, string $password): string
    {
        if ($password === '' || strlen($password) > 1024) {
            return 'invalid';
        }
        $key = 'sudo:' . $user['id'];
        if (!RateLimit::attempt($key, 10, 900, 900)) {
            return 'locked';
        }
        $slot = self::slot(true);
        if ($slot === null) {
            RateLimit::release($key);
            return 'busy';
        }
        try {
            $ok = password_verify($password, (string) $user['pass']);
        } finally {
            flock($slot, LOCK_UN);
            fclose($slot);
        }
        if (!$ok) {
            Log::security('sudo_failed');
            return 'invalid';
        }
        RateLimit::release($key);
        return 'ok';
    }

    /** Le mot de passe a-t-il été saisi récemment ? (sinon les formulaires sensibles le redemandent) */
    public static function fresh(): bool
    {
        return Session::resume() && time() - (int) ($_SESSION['sudo'] ?? 0) < self::SUDO;
    }

    /** Compteur du compte visé : le groupe signé de son e-mail (le même calcul qu'il existe ou non). */
    public static function accountKey(string $email): string
    {
        return 'login-acct:' . substr(Keys::sign('login-acct|' . mb_strtolower(trim($email))), 0, self::ACCOUNT_GROUP);
    }

    /**
     * Limites de tentatives. Un appareil où le compte s'est déjà connecté (cookie signé) a son propre
     * compteur : un attaquant ne peut pas bloquer le vrai propriétaire en ratant exprès. Ailleurs, la
     * limite porte sur le réseau (IPv4, ou /64 en IPv6) ET sur le compte visé.
     * Publique pour la connexion par clé d'accès (Passkeys), qui réserve les mêmes compteurs.
     */
    public static function limits(string $email, ?array $user): array
    {
        $device = self::device($user);
        if ($device !== '') {
            return ['login-dev:' . $device => [10, 900, 900]];
        }
        return [
            'login-ip:' . Req::ipPrefix() => [10, 900, 900],
            self::accountKey($email) => [30, 3600, 3600],
        ];
    }

    private static function device(?array $user): string
    {
        $raw = $_COOKIE[self::DEVICE] ?? '';
        if (!$user || !is_string($raw) || !preg_match('/^([a-f0-9]{32})\.([a-f0-9]{32})$/', $raw, $m)) {
            return '';
        }
        return hash_equals(self::deviceSig($user, $m[1]), $m[2]) ? $m[1] : '';
    }

    /** Cookie d'appareil de confiance ; $id : l'identifiant que ce navigateur gardait déjà (sinon le sien, ou un nouveau). */
    private static function trustDevice(array $user, string $id = ''): void
    {
        $id = $id !== '' ? $id : (self::device($user) ?: bin2hex(random_bytes(16)));
        // Aussi sur la page d'autorisation du connecteur MCP, qui a sa propre connexion.
        foreach (['/' . Settings::get('admin_path'), '/_eclair/oauth'] as $path) {
            setcookie(self::DEVICE, $id . '.' . self::deviceSig($user, $id), [
                'expires' => time() + 31536000,
                'path' => Req::base() . $path,
                'secure' => Req::isHttps(),
                'httponly' => true,
                'samesite' => 'Strict',
            ]);
        }
    }

    /**
     * Signature liée à la version de session du compte et à son mot de passe : un nouveau mot de passe, « Déconnecter
     * mes autres appareils », « Déconnecter tout le monde » ou une réinitialisation font oublier tous les appareils,
     * comme les sessions (un ancien cookie ne vaut plus rien : l'appareil n'est simplement plus reconnu).
     */
    private static function deviceSig(array $user, string $id): string
    {
        return substr(Keys::sign('device|' . $user['id'] . '|' . (int) ($user['ver'] ?? 1) . '|' . hash('sha256', (string) $user['pass']) . '|' . $id), 0, 32);
    }

    /**
     * Places de vérification du mot de passe (data/.login-N.lock) : au plus deux simultanées pour les inconnus, pour
     * qu'un afflux de tentatives ne puisse pas épuiser la mémoire d'un hébergement mutualisé. Une place de plus est
     * réservée aux appareils de confiance et aux personnes connectées : un afflux ne bloque pas le propriétaire.
     * Un fichier de verrou inutilisable (ni ouvert, ni recréé) ne donne jamais de place. Attente maximale : 5 s.
     *
     * @return resource|null
     */
    private static function slot(bool $trusted, float $wait = self::WAIT): mixed
    {
        Store::ensureDir(ECLAIR_DATA);
        $ids = $trusted ? [self::SLOTS, ...range(0, self::SLOTS - 1)] : range(0, self::SLOTS - 1);
        $until = microtime(true) + $wait;
        do {
            $usable = false;
            foreach ($ids as $i) {
                $h = Store::lockFile(ECLAIR_DATA . '/.login-' . $i . '.lock');
                if ($h === false) {
                    continue;
                }
                if (flock($h, LOCK_EX | LOCK_NB)) {
                    return $h;
                }
                fclose($h);
                $usable = true;
            }
            if (!$usable) {
                Log::alert('login-slots', 'Connexions refusées : aucune place de vérification du mot de passe ne peut être ouverte (data/.login-N.lock).');
                return null;
            }
            usleep(50000);
        } while (microtime(true) < $until);
        return null;
    }

    /**
     * Secours par FTP : un fichier data/reset.php (ligne de protection, e-mail, nouveau mot de passe)
     * déposé il y a moins de 24 h (et pas daté dans le futur). Il ne s'applique qu'à la connexion faite avec
     * CET e-mail et CE mot de passe : personne d'autre ne peut le déclencher ni savoir qu'il existe. La double
     * authentification du compte est désactivée, ses clés d'accès sont effacées et les autres sessions sont fermées.
     * Un mot de passe faible ou recopié de l'exemple des guides est refusé.
     */
    private static function resetFromFile(string $email, string $password): void
    {
        $file = ECLAIR_DATA . '/reset.php';
        if (!is_file($file)) {
            return;
        }
        $raw = (string) @file_get_contents($file, false, null, 0, 4096);
        $age = time() - (int) filemtime($file);
        if (!preg_match('/^(?:\xEF\xBB\xBF)?<\?php\s+(?:exit|die)\s*(?:\(\s*\))?\s*;?\s*\?>[ \t]*\r?\n(.*)$/s', $raw, $m)
            || $age > 86400 || $age < -self::RESET_SKEW) {
            @unlink($file);
            Log::security('ftp_reset_refused');
            return;
        }
        $lines = array_values(array_filter(array_map('trim', preg_split('/\R/', $m[1]) ?: []), 'strlen'));
        if (count($lines) < 2 || mb_strtolower($lines[0]) !== $email || !hash_equals($lines[1], $password)) {
            return;
        }
        @unlink($file);
        $user = Users::findByEmail($email);
        if (!$user || Security::passwordIssues($password)
            || in_array(strtolower((string) preg_replace('/[^a-z0-9]/i', '', $password)), self::RESET_EXAMPLES, true)) {
            Log::security('ftp_reset_refused', ['email' => $email]);
            return;
        }
        $hash = Security::hashPassword($password);
        $saved = Users::update($user['id'], fn (array $u): array => [
            'pass' => $hash,
            'ver' => (int) ($u['ver'] ?? 1) + 1,
            'must_change' => false,
            'totp' => ['on' => false, 'secret' => '', 'last' => 0, 'recovery' => []],
        ] + array_diff_key($u, ['passkeys' => true]));
        if ($saved !== null) {
            self::revokeAccess((string) $user['id']);
        }
        Log::security('ftp_reset', ['email' => $email]);
    }

    /** Trop de codes faux avec le bon mot de passe : le titulaire est prévenu (son mot de passe est connu). */
    private static function alertTotp(string $uid): void
    {
        $user = Users::find($uid);
        if (!$user) {
            return;
        }
        Log::security('totp_locked', ['email' => $user['email']]);
        Mail::send(
            (string) $user['email'],
            t('Alerte de sécurité : tentative de connexion bloquée'),
            t("Bonjour {name},\n\nQuelqu'un a saisi le bon mot de passe de ton compte, puis s'est trompé de code de double authentification à plusieurs reprises. La connexion est bloquée pour 15 minutes.\n\nSi ce n'était pas toi, change ton mot de passe dès maintenant et déconnecte tous tes appareils depuis ton profil.\n\nAdresse IP : {ip}", [
                'name' => (string) $user['name'],
                'ip' => Req::ip(),
            ]) . "\n"
        );
    }

    private static function fingerprint(): string
    {
        return substr(hash('sha256', Req::userAgent()), 0, 32);
    }
}
