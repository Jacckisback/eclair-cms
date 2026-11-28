<?php
// SPDX-License-Identifier: AGPL-3.0-only
// Copyright (c) 2026 Thierry Gustin
/**
 * Clés d'accès (WebAuthn), inclus par tests/run.php : décodeur CBOR, clés COSE, adresse du site, puis un authentificateur
 * simulé en PHP (clé P-256 d'openssl, authenticatorData, objet d'attestation « none », clientDataJSON, signature) qui
 * déroule par HTTP l'ajout d'une clé puis la connexion, et tous les refus.
 */
declare(strict_types=1);

use Eclair\Passkeys;
use Eclair\Security;
use Eclair\Settings;
use Eclair\Store;

// Portée propre : run.php et les autres fichiers de tests partagent leurs variables globales.
(static function (array $argv): void {
    $b64 = static fn (string $bin): string => rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    $unb64 = static fn (string $text): string => (string) base64_decode(strtr($text, '-_', '+/'));

    /* ───────────── CBOR canonique, côté test : ce qu'un authentificateur écrit ───────────── */
    $head = static fn (int $major, int $n): string => match (true) {
        $n < 24 => chr($major << 5 | $n),
        $n < 0x100 => chr($major << 5 | 24) . chr($n),
        $n < 0x10000 => chr($major << 5 | 25) . pack('n', $n),
        default => chr($major << 5 | 26) . pack('N', $n),
    };
    $int = static fn (int $n): string => $n >= 0 ? $head(0, $n) : $head(1, -1 - $n);
    $bstr = static fn (string $s): string => $head(2, strlen($s)) . $s;
    $tstr = static fn (string $s): string => $head(3, strlen($s)) . $s;
    /** Table : liste de paires [clé encodée, valeur encodée]. */
    $map = static fn (array $pairs): string => $head(5, count($pairs)) . implode('', array_map(static fn (array $p): string => $p[0] . $p[1], $pairs));

    /* ───────────── Authentificateur simulé ───────────── */
    /** Un appareil : sa clé privée, l'identifiant de sa clé d'accès, sa clé publique COSE et son compteur de signatures. */
    $device = static function (string $alg = 'ES256') use ($int, $bstr, $map): array {
        $dev = ['alg' => $alg, 'id' => random_bytes(32), 'count' => 0];
        if ($alg === 'EdDSA') {
            $pair = sodium_crypto_sign_keypair();
            $dev['priv'] = sodium_crypto_sign_secretkey($pair);
            $dev['cose'] = $map([[$int(1), $int(1)], [$int(3), $int(-8)], [$int(-1), $int(6)], [$int(-2), $bstr(sodium_crypto_sign_publickey($pair))]]);
            return $dev;
        }
        $dev['priv'] = $alg === 'RS256' ? openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048])
            : openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => $alg === 'ES256' ? 'prime256v1' : 'secp384r1']);
        $d = openssl_pkey_get_details($dev['priv']);
        if ($alg === 'RS256') {
            $dev['cose'] = $map([[$int(1), $int(3)], [$int(3), $int(-257)], [$int(-1), $bstr($d['rsa']['n'])], [$int(-2), $bstr($d['rsa']['e'])]]);
            return $dev;
        }
        $size = $alg === 'ES256' ? 32 : 48;
        $dev['x'] = str_pad($d['ec']['x'], $size, "\0", STR_PAD_LEFT);
        $dev['y'] = str_pad($d['ec']['y'], $size, "\0", STR_PAD_LEFT);
        // ES384 (-35, courbe P-384 = 2) : un algorithme que le site ne propose pas.
        $dev['cose'] = $map([[$int(1), $int(2)], [$int(3), $int($alg === 'ES256' ? -7 : -35)], [$int(-1), $int($alg === 'ES256' ? 1 : 2)],
            [$int(-2), $bstr($dev['x'])], [$int(-3), $bstr($dev['y'])]]);
        return $dev;
    };
    $sign = static function (array $dev, string $data): string {
        if ($dev['alg'] === 'EdDSA') {
            return sodium_crypto_sign_detached($data, $dev['priv']);
        }
        openssl_sign($data, $sig, $dev['priv'], OPENSSL_ALGO_SHA256);
        return (string) $sig;
    };
    /** authenticatorData : empreinte du site, drapeaux, compteur, puis ce qui suit (clé créée, extensions). */
    $authData = static fn (string $rp, int $flags, int $count, string $rest = ''): string => hash('sha256', $rp, true) . chr($flags) . pack('N', $count) . $rest;
    /** Clé créée jointe à l'inscription : AAGUID nul, identifiant, clé publique COSE. */
    $created = static fn (array $dev): string => str_repeat("\0", 16) . pack('n', strlen($dev['id'])) . $dev['id'] . $dev['cose'];
    $attestation = static fn (string $auth, string $fmt = 'none', string $stmt = "\xa0"): string => $map([[$tstr('fmt'), $tstr($fmt)], [$tstr('attStmt'), $stmt], [$tstr('authData'), $bstr($auth)]]);
    $clientData = static fn (string $type, string $challenge, string $origin, array $more = []): string => (string) json_encode(
        $more + ['type' => $type, 'challenge' => $challenge, 'origin' => $origin, 'crossOrigin' => false], JSON_UNESCAPED_SLASHES);

    /* ─────────────────────── Décodeur CBOR (unitaire) ─────────────────────── */
    section('Clés d’accès : décodeur CBOR strict');
    $cborMethod = new ReflectionMethod(Passkeys::class, 'cbor');
    /** Décode une valeur entière : la valeur, ou « refus » (erreur, ou octets en trop). */
    $cbor = static function (string $bin) use ($cborMethod): mixed {
        $at = 0;
        try {
            $value = $cborMethod->invokeArgs(null, [$bin, &$at]);
        } catch (UnexpectedValueException) {
            return 'refus';
        }
        return $at === strlen($bin) ? $value : 'refus';
    };
    check('entiers positifs et négatifs', $cbor("\x00") === 0 && $cbor("\x17") === 23 && $cbor("\x18\x18") === 24 && $cbor("\x19\x01\x00") === 256
        && $cbor("\x1a\x00\x01\x00\x00") === 65536 && $cbor("\x1b\x00\x00\x00\x01\x00\x00\x00\x00") === 4294967296 && $cbor("\x20") === -1
        && $cbor("\x26") === -7 && $cbor("\x39\x01\x00") === -257);
    check('chaînes d’octets, textes, booléens', $cbor("\x40") === '' && $cbor("\x43abc") === 'abc' && $cbor("\x64none") === 'none' && $cbor("\xf5") === true && $cbor("\xf4") === false);
    check('tables à clés entières ou textuelles', $cbor("\xa0") === [] && $cbor($map([[$int(1), $int(2)], [$int(-1), $bstr('x')], [$tstr('fmt'), $tstr('none')]])) === [1 => 2, -1 => 'x', 'fmt' => 'none']);
    check('tables imbriquées : 4 niveaux au plus', $cbor("\xa1\x01\xa1\x01\xa1\x01\x01") === [1 => [1 => [1 => 1]]] && $cbor("\xa1\x01\xa1\x01\xa1\x01\xa1\x01\x01") === 'refus');
    $refused = [
        'vide' => '', 'tableau' => "\x80", 'tableau non vide' => "\x81\x01", 'étiquette' => "\xc0\x00", 'null' => "\xf6", 'indéfini' => "\xf7",
        'flottant 16 bits' => "\xf9\x00\x00", 'flottant 64 bits' => "\xfb" . str_repeat("\0", 8), 'valeur simple' => "\xe0", 'arrêt seul' => "\xff",
        'chaîne de longueur indéfinie' => "\x5f\x41a\xff", 'texte de longueur indéfinie' => "\x7f\x61a\xff", 'table de longueur indéfinie' => "\xbf\xff",
        'entier non minimal (1 octet)' => "\x18\x17", 'entier non minimal (2 octets)' => "\x19\x00\xff", 'entier non minimal (4 octets)' => "\x1a\x00\x00\xff\xff",
        'entier non minimal (8 octets)' => "\x1b\x00\x00\x00\x00\xff\xff\xff\xff", 'entier au-delà de 63 bits' => "\x1b\x80\x00\x00\x00\x00\x00\x00\x00",
        'longueur non minimale' => "\x58\x03abc", 'argument réservé' => "\x1c", 'entier tronqué' => "\x19\x01",
        'chaîne tronquée' => "\x43ab", 'chaîne plus longue que les données' => "\x5a\xff\xff\xff\xffab", 'octet en trop' => "\x00\x00",
        'texte qui n’est pas de l’UTF-8' => "\x62\xc3\x28", 'table tronquée' => "\xa2\x01\x02", 'clé en double' => "\xa2\x01\x02\x01\x03",
        'clé en chaîne d’octets' => "\xa1\x41a\x01", 'clé booléenne' => "\xa1\xf5\x01", 'clé table' => "\xa1\xa0\x01", 'clé texte « 3 » (confondue avec 3)' => "\xa1\x613\x01",
        'clé texte « -1 »' => "\xa1\x62-1\x01", 'table de 9 entrées' => "\xa9" . implode('', array_map(static fn (int $i): string => chr($i) . "\x00", range(1, 9))),
    ];
    foreach ($refused as $label => $bin) {
        check('CBOR refusé : ' . $label, $cbor($bin) === 'refus', bin2hex($bin));
    }
    check('table de 8 entrées acceptée', is_array($cbor("\xa8" . implode('', array_map(static fn (int $i): string => chr($i) . "\x00", range(1, 8))))));

    /* ─────────────────────── Clés COSE, signatures, base64url (unitaire) ─────────────────────── */
    section('Clés d’accès : clés publiques COSE et signatures');
    $coseMethod = new ReflectionMethod(Passkeys::class, 'cose');
    $verifyMethod = new ReflectionMethod(Passkeys::class, 'verify');
    $cose = static fn (string $bin): ?array => is_array($decoded = $cbor($bin)) ? $coseMethod->invoke(null, $decoded) : null;
    $verify = static fn (?array $key, string $data, string $sig): bool => $key !== null && $verifyMethod->invoke(null, $key, $data, $sig);
    check('algorithmes proposés : ES256, EdDSA (sodium), RS256', Passkeys::algorithms() === [-7, -8, -257], json_encode(Passkeys::algorithms()));
    $message = random_bytes(69);
    foreach (['ES256', 'EdDSA', 'RS256'] as $alg) {
        $dev = $device($alg);
        $key = $cose($dev['cose']);
        $sig = $sign($dev, $message);
        check("$alg : clé acceptée, signature vérifiée", $key !== null && $verify($key, $message, $sig));
        check("$alg : message modifié, signature modifiée, tronquée ou vide refusés", !$verify($key, $message . 'x', $sig)
            && !$verify($key, $message, substr($sig, 0, -1) . chr(ord(substr($sig, -1)) ^ 1)) && !$verify($key, $message, substr($sig, 0, 20)) && !$verify($key, $message, ''));
        check("$alg : signature d’une autre clé refusée", !$verify($key, $message, $sign($device($alg), $message)));
        // « alg » changé dans la clé enregistrée : jamais vérifiée avec un autre algorithme que le sien.
        check("$alg : clé jamais vérifiée sous un autre algorithme", !$verify(['alg' => $alg === 'EdDSA' ? -7 : -8] + (array) $key, $message, $sig) && !$verify(['alg' => 0] + (array) $key, $message, $sig));
    }
    $es = $device('ES256');
    $ec2 = static fn (array $pairs): string => $map(array_map(static fn (array $p): array => [$int($p[0]), is_int($p[1]) ? $int($p[1]) : $bstr($p[1])], $pairs));
    check('ES256 : paramètres exacts acceptés', $cose($ec2([[1, 2], [3, -7], [-1, 1], [-2, $es['x']], [-3, $es['y']]])) !== null);
    $badKeys = [
        'courbe P-384 annoncée' => $ec2([[1, 2], [3, -7], [-1, 2], [-2, $es['x']], [-3, $es['y']]]),
        'type OKP au lieu de EC2' => $ec2([[1, 1], [3, -7], [-1, 1], [-2, $es['x']], [-3, $es['y']]]),
        'y absent' => $ec2([[1, 2], [3, -7], [-1, 1], [-2, $es['x']]]),
        'x de 31 octets' => $ec2([[1, 2], [3, -7], [-1, 1], [-2, substr($es['x'], 1)], [-3, $es['y']]]),
        'paramètre en trop' => $ec2([[1, 2], [3, -7], [-1, 1], [-2, $es['x']], [-3, $es['y']], [-4, 'd']]),
        'point hors de la courbe' => $ec2([[1, 2], [3, -7], [-1, 1], [-2, $es['x']], [-3, strrev($es['y'])]]),
        'algorithme absent' => $ec2([[1, 2], [-1, 1], [-2, $es['x']], [-3, $es['y']]]),
        'ES384 (non proposé)' => $device('ES384')['cose'],
        'ES256K (-47, non proposé)' => $ec2([[1, 2], [3, -47], [-1, 8], [-2, $es['x']], [-3, $es['y']]]),
        'EdDSA : clé de 31 octets' => $ec2([[1, 1], [3, -8], [-1, 6], [-2, random_bytes(31)]]),
        'EdDSA : courbe X25519' => $ec2([[1, 1], [3, -8], [-1, 4], [-2, random_bytes(32)]]),
        'RSA de 1024 bits' => (static function () use ($ec2): string {
            $d = openssl_pkey_get_details(openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 1024]));
            return $ec2([[1, 3], [3, -257], [-1, $d['rsa']['n']], [-2, $d['rsa']['e']]]);
        })(),
        'RSA : exposant 3' => (static function () use ($ec2): string {
            $d = openssl_pkey_get_details(openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]));
            return $ec2([[1, 3], [3, -257], [-1, $d['rsa']['n']], [-2, "\x03"]]);
        })(),
        'RSA : module nul' => $ec2([[1, 3], [3, -257], [-1, str_repeat("\0", 256)], [-2, "\x01\x00\x01"]]),
    ];
    foreach ($badKeys as $label => $bin) {
        check('clé COSE refusée : ' . $label, $cose($bin) === null);
    }
    $rsa = openssl_pkey_get_details(openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]));
    check('RSA : module précédé d’un zéro accepté (même clé)', $cose($ec2([[1, 3], [3, -257], [-1, "\0" . $rsa['rsa']['n']], [-2, "\x00\x01\x00\x01"]])) === $cose($ec2([[1, 3], [3, -257], [-1, $rsa['rsa']['n']], [-2, "\x01\x00\x01"]]))
        && $cose($ec2([[1, 3], [3, -257], [-1, $rsa['rsa']['n']], [-2, "\x01\x00\x01"]])) !== null);
    /** Dans un PHP où des fonctions de signature manquent (extension absente) : algorithmes proposés, raison du masquage, clé EdDSA acceptée ? */
    $without = static function (string $functions): array {
        $code = 'define("ECLAIR", true); require ' . var_export(ECLAIR_ROOT . '/app/lib/Passkeys.php', true) . ';'
            . '$cose = new ReflectionMethod(Eclair\Passkeys::class, "cose");'
            . 'echo json_encode([Eclair\Passkeys::algorithms(), Eclair\Passkeys::algorithms() ? "" : Eclair\Passkeys::site()[2],'
            . ' $cose->invoke(null, [1 => 1, 3 => -8, -1 => 6, -2 => str_repeat("a", 32)]) !== null]);';
        return json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' -d disable_functions=' . $functions . ' -r ' . escapeshellarg($code) . ' 2>&1'), true) ?: [];
    };
    check('sans sodium : ES256 et RS256 seulement, une clé EdDSA est refusée', $without('sodium_crypto_sign_verify_detached') === [[-7, -257], '', false]);
    check('sans openssl : EdDSA seulement', $without('openssl_verify') === [[-8], '', true]);
    check('ni openssl ni sodium : aucun algorithme, la fonction n’est pas proposée', $without('openssl_verify,sodium_crypto_sign_verify_detached') === [[], 'crypto', false]);
    $dummy = (new ReflectionClassConstant(Passkeys::class, 'DUMMY'))->getValue();
    check('clé factice (clé inconnue) : une vraie clé P-256, qui ne vérifie rien', is_array(openssl_pkey_get_details(openssl_pkey_get_public(
        "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($unb64($dummy['pub'])), 64, "\n") . "-----END PUBLIC KEY-----\n")))
        && !$verify($dummy, $message, $sign($es, $message)));
    $bin = new ReflectionMethod(Passkeys::class, 'bin');
    check('base64url strict : alphabet, forme canonique, taille', $bin->invoke(null, 'YWJj', 3) === 'abc' && $bin->invoke(null, 'YQ', 8) === 'a'
        && $bin->invoke(null, 'YR', 8) === '' && $bin->invoke(null, 'YQ==', 8) === '' && $bin->invoke(null, 'Y+/j', 8) === '' && $bin->invoke(null, 'YWJj', 2) === ''
        && $bin->invoke(null, '', 8) === '' && $bin->invoke(null, "YWJj\n", 8) === '' && $bin->invoke(null, 'Y', 8) === '');

    /* ─────────────────────── Adresse du site : origine et identifiant (unitaire) ─────────────────────── */
    section('Clés d’accès : origine exacte du site, proxy, contexte sécurisé');
    Settings::installed() || Settings::save(['lang' => 'fr']);
    $before = [(string) Settings::get('url'), (string) Settings::get('security.verified')];
    $server = $_SERVER;
    /** Passkeys::site() pour une requête : adresse des réglages (vérifiée ou non), hôte demandé, en-têtes reçus par PHP. */
    $site = static function (string $url, bool $verified, string $host, array $env = []) use ($server): array {
        Settings::save(['url' => $url, 'security' => ['verified' => $verified ? $url : '']]);
        $_SERVER = ['HTTP_HOST' => $host] + $env + array_diff_key($server, ['HTTPS' => 1, 'SERVER_PORT' => 1, 'HTTP_X_FORWARDED_PROTO' => 1, 'HTTP_X_FORWARDED_SSL' => 1, 'HTTP_HOST' => 1]);
        return Passkeys::site();
    };
    $tls = ['HTTPS' => 'on'];
    $proxy = ['HTTP_X_FORWARDED_PROTO' => 'https'];
    check('adresse non vérifiée, http : masquée (contexte non sécurisé)', $site('http://exemple.fr', false, 'exemple.fr') === ['', '', 'https']);
    check('adresse non vérifiée, https : origine lue dans la requête', $site('', false, 'exemple.fr', $tls) === ['https://exemple.fr', 'exemple.fr', '']);
    check('adresse non vérifiée, derrière un proxy (X-Forwarded-Proto), port conservé', $site('', false, 'exemple.fr:8443', $proxy) === ['https://exemple.fr:8443', 'exemple.fr', '']);
    check('port par défaut retiré, comme dans l’origine d’un navigateur', $site('', false, 'exemple.fr:443', $tls) === ['https://exemple.fr', 'exemple.fr', '']
        && $site('', false, 'localhost:80') === ['http://localhost', 'localhost', ''] && $site('', false, 'exemple.fr:80', $tls) === ['https://exemple.fr:80', 'exemple.fr', '']);
    check('http sur localhost : contexte sécurisé', $site('', false, 'localhost:8000') === ['http://localhost:8000', 'localhost', '']
        && $site('', false, 'atelier.localhost') === ['http://atelier.localhost', 'atelier.localhost', '']);
    check('adresse IP : jamais (pas un identifiant de site valide), même en https', $site('', false, '203.0.113.9', $tls)[2] === 'https' && $site('', false, '127.0.0.1:8000')[2] === 'https'
        && $site('', false, '[::1]:8443', $tls)[2] === 'https' && $site('', false, 'notlocalhost', [])[2] === 'https');
    check('adresse vérifiée : elle fait foi, même si le proxy ne transmet pas le schéma', $site('https://www.exemple.fr', true, 'www.exemple.fr') === ['https://www.exemple.fr', 'www.exemple.fr', '']
        && $site('https://www.exemple.fr/site', true, 'www.exemple.fr') === ['https://www.exemple.fr', 'www.exemple.fr', '']
        && $site('https://www.exemple.fr:8443', true, 'www.exemple.fr:8443') === ['https://www.exemple.fr:8443', 'www.exemple.fr', '']
        && $site('https://WWW.Exemple.fr', true, 'www.exemple.fr:443') === ['https://www.exemple.fr', 'www.exemple.fr', '']);
    check('adresse vérifiée : un autre hôte ou un autre port ne sert pas les clés', $site('https://www.exemple.fr', true, 'exemple.fr', $tls) === ['', '', 'host']
        && $site('https://www.exemple.fr', true, 'www.exemple.fr:8443', $tls) === ['', '', 'host'] && $site('https://www.exemple.fr', true, 'www.exemple.fr.evil.example', $tls) === ['', '', 'host']);
    check('adresse vérifiée en http : un en-tête « https » ne la rend pas sûre', $site('http://exemple.fr', true, 'exemple.fr', $proxy) === ['', '', 'https']
        && $site('http://localhost:8000', true, 'localhost:8000', $proxy) === ['http://localhost:8000', 'localhost', '']);
    check('explications : HTTPS, adresse officielle, extension PHP', str_contains(Passkeys::unavailable('https'), 'https://') && str_contains(Passkeys::unavailable('host'), 'http://localhost:8000')
        && str_contains(Passkeys::unavailable('crypto'), 'openssl'));
    $_SERVER = $server;
    Settings::save(['url' => $before[0], 'security' => ['verified' => $before[1]]]);

    if (in_array('--unit', $argv, true)) {
        return;
    }

    /* ─────────────────────────── Intégration HTTP ─────────────────────────── */
    section('Clés d’accès : ajout dans « Mon profil » (HTTP, authentificateur simulé)');
    [$copy, $port, $server] = serve('passkeys');
    try {
        // Le site est installé et consulté sur http://localhost:<port> : un contexte sécurisé, et son adresse vérifiée.
        $host = 'localhost:' . $port;
        $origin = 'http://' . $host;
        $pass = 'Un-mot-de-passe-solide';
        $req = static fn (object $cl, string $method, string $path, array $data = [], array $headers = []): array => $cl->req($method, $path, $data, array_merge(['Host: ' . $host], $headers));
        $json = static fn (array $res): array => json_decode($res['body'], true) ?: [];
        $c = client($port);
        $form = $req($c, 'GET', '/');
        $req($c, 'POST', '/', $c->token($form['body']) + [
            'ui' => 'fr', 'site_name' => 'Atelier Clés', 'site_tagline' => 'Tests', 'site_lang' => 'fr', 'site_type' => 'business',
            'user_name' => 'Alice Test', 'user_email' => 'alice@example.com', 'user_pass' => $pass, 'index' => '1', 'ai' => 'open', 'admin_path' => 'gestion',
        ], ['Accept: application/json']);
        // Adresse officielle : celle de l'installation, tenue pour vérifiée (sans dépendre de l'appel du serveur à lui-même).
        settings($copy, ['url' => $origin, 'security' => ['verified' => $origin]]);
        check('site installé sur http://localhost', is_file($copy . '/data/users.php') && $req($c, 'GET', '/gestion')['status'] === 200);

        $jarValue = static fn (object $cl, string $name): string => preg_match('/\t' . $name . '\t(\S+)/', (string) file_get_contents($cl->jar), $m) ? $m[1] : '';
        $sessionFile = static fn (object $cl): string => $copy . '/data/sessions/' . hash('sha256', $jarValue($cl, 'eclair_sid')) . '.php';
        $sessionRaw = static fn (object $cl): string => (string) @file_get_contents($sessionFile($cl));
        /** Le temps passe : la date d'un champ de la session recule (défi, confirmation du mot de passe). */
        $age = static function (object $cl, string $pattern, int $seconds) use ($sessionFile): void {
            file_put_contents($sessionFile($cl), (string) preg_replace_callback($pattern, static fn (array $m): string => $m[1] . ((int) $m[2] - $seconds) . ';', (string) file_get_contents($sessionFile($cl))));
        };
        $challengeAge = '/(s:1:"t";i:)(\d+);/';
        /** Session modifiée à la main : un texte remplacé par un autre (le défi d'une opération ou d'un compte présenté pour un autre). */
        $swap = static fn (string $from, string $to): Closure => static function (object $cl) use ($sessionFile, $from, $to): void {
            $raw = (string) file_get_contents($sessionFile($cl));
            file_put_contents($sessionFile($cl), str_replace($from, $to, $raw, $count));
            $count === 1 || throw new RuntimeException('Session de test : « ' . $from . ' » introuvable.');
        };
        $sudoAge = '/(sudo\|i:)(\d+);/';
        $users = static fn (): array => json_decode(Store::strip((string) file_get_contents($copy . '/data/users.php')), true) ?: [];
        $account = static function (string $email) use ($users): array {
            foreach ($users() as $u) {
                if ($u['email'] === $email) {
                    return $u;
                }
            }
            return [];
        };
        $patchUser = static function (string $email, callable $change) use ($users, $copy): void {
            $all = $users();
            foreach ($all as $id => $u) {
                if ($u['email'] === $email) {
                    $all[$id] = $change($u);
                }
            }
            file_put_contents($copy . '/data/users.php', Store::GUARD . json_encode($all));
        };
        $log = static fn (string $name = 'security'): string => (string) @file_get_contents($copy . '/data/logs/' . $name . '.php');
        /** Compteurs de tentatives remis à zéro (tous les essais viennent de 127.0.0.1). */
        $forgive = static function () use ($copy): void {
            array_map('unlink', glob($copy . '/data/limits/*.php') ?: []);
        };
        $limits = static fn (): int => count(glob($copy . '/data/limits/*.php') ?: []);
        $signIn = static function (object $cl, string $email, string $password) use ($req): array {
            $page = $req($cl, 'GET', '/gestion/login');
            return $req($cl, 'POST', '/gestion/login', $cl->token($page['body']) + ['email' => $email, 'password' => $password]);
        };
        $csrf = static fn (object $cl): array => $cl->token($req($cl, 'GET', '/gestion/profile')['body']);

        /**
         * Ajout d'une clé : demande les options, fabrique la réponse de l'authentificateur (modifiable par $tweak), l'envoie.
         * Renvoie [réponse aux options, réponse à l'ajout (ou null), options, champs envoyés].
         */
        $add = static function (object $cl, array $dev, array $tweak = [], array $fields = []) use ($req, $json, $csrf, $origin, $b64, $authData, $created, $attestation, $clientData): array {
            $token = $csrf($cl);
            $first = $req($cl, 'POST', '/gestion/api/passkey', $token + $fields, ['Accept: application/json']);
            $pk = $json($first)['publicKey'] ?? null;
            if (!is_array($pk)) {
                return [$first, null, [], []];
            }
            if (isset($tweak['before'])) {
                $tweak['before']($cl);
            }
            $auth = $tweak['auth'] ?? $authData($tweak['rp'] ?? $pk['rp']['id'], $tweak['flags'] ?? 0x45, $dev['count'], $created($dev) . ($tweak['tail'] ?? ''));
            $object = $tweak['object'] ?? $attestation($auth, $tweak['fmt'] ?? 'none', $tweak['stmt'] ?? "\xa0");
            $client = $clientData($tweak['type'] ?? 'webauthn.create', $tweak['challenge'] ?? $pk['challenge'], $tweak['origin'] ?? $origin, $tweak['client'] ?? []);
            $sent = ['label' => $fields['label'] ?? '', 'attestation' => $b64(($tweak['mangle'] ?? static fn (string $o): string => $o)($object)), 'client' => $b64($client)];
            return [$first, $req($tweak['as'] ?? $cl, 'POST', '/gestion/api/passkey', ($tweak['token'] ?? $token) + $sent, ['Accept: application/json']), $pk, $sent];
        };
        /** Première étape seule : la réponse à la demande d'options (défi). */
        $ask = static fn (object $cl, array $fields = []): array => $req($cl, 'POST', '/gestion/api/passkey', $csrf($cl) + $fields, ['Accept: application/json']);
        $ok = static fn (?array $res): bool => $res !== null && $res['status'] === 200 && ($json($res)['ok'] ?? false) === true;
        $refusedAdd = static fn (?array $res): bool => $res !== null && $res['status'] === 400 && ($json($res)['ok'] ?? null) === false && str_contains($res['body'], 'refus');

        // Tant qu'aucun compte n'a de clé : la page de connexion est celle d'avant.
        $nobody = client($port);
        $loginPage = $req($nobody, 'GET', '/gestion/login');
        check('aucune clé sur le site : ni bouton ni script sur la page de connexion', $loginPage['status'] === 200 && !str_contains($loginPage['body'], 'passkey') && !str_contains($loginPage['body'], 'clé d’accès'));
        $unused = $req($nobody, 'POST', '/gestion/login/passkey', $nobody->token($loginPage['body']), ['Accept: application/json']);
        check('aucune clé sur le site : aucun défi de connexion, aucune session, aucun compteur', $unused['status'] === 302 && !isset($json($unused)['publicKey']) && !is_file($sessionFile($nobody)) && $limits() === 0);
        $profile = $req($c, 'GET', '/gestion/profile');
        $csp = $profile['headers']['content-security-policy'] ?? '';
        check('Mon profil : section « Clés d’accès », formulaire d’ajout, script du site', str_contains($profile['body'], 'id="cles"') && str_contains($profile['body'], 'data-passkey="/gestion/api/passkey"')
            && (bool) preg_match('~<script src="/assets/admin/passkey\.js\?v=[a-f0-9]+" defer></script>~', $profile['body']) && str_contains($profile['body'], '0 / 5'));
        check('politique de sécurité inchangée, aucun script ni style écrit dans la page', 'Content-Security-Policy: ' . $csp === Security::headers('admin')[4] && str_contains($csp, "script-src 'self';")
            && preg_match_all('~<script(?![^>]*\bsrc=)(?![^>]*type="application/json")~', $profile['body']) === 0 && !preg_match('~\sstyle="|\son[a-z]+="~', $profile['body']));
        check('script servi par le site', $req($c, 'GET', '/assets/admin/passkey.js')['status'] === 200);

        // Jeton anti-CSRF, puis mot de passe confirmé comme pour les autres actions sensibles.
        $noToken = $req($c, 'POST', '/gestion/api/passkey', ['label' => 'x'], ['Accept: application/json']);
        check('ajout sans jeton CSRF : refusé', $noToken['status'] === 419 && !isset($json($noToken)['publicKey']));
        $otherSite = $req($c, 'POST', '/gestion/api/passkey', $csrf($c), ['Accept: application/json', 'Origin: https://evil.example', 'Sec-Fetch-Site: cross-site']);
        check('ajout demandé depuis un autre site : refusé', $otherSite['status'] === 419);
        $alice = $device();
        $first = $ask($c);
        $options = $json($first)['publicKey'] ?? [];
        check('mot de passe saisi il y a moins de 15 minutes : options données', $ok($first) && !str_contains($req($c, 'GET', '/gestion/profile')['body'], 'name="confirm_password"'));
        $age($c, $sudoAge, 1000);
        $first = $ask($c);
        check('ajout sans mot de passe confirmé : refusé', $first['status'] === 403 && !isset($json($first)['publicKey']) && str_contains($first['body'], 'Mot de passe incorrect'));
        $first = $ask($c, ['confirm_password' => 'pas-le-bon-mot-de-passe']);
        check('ajout avec un mot de passe faux : refusé', $first['status'] === 403 && !isset($json($first)['publicKey']));
        check('page du profil : le mot de passe est redemandé', str_contains($req($c, 'GET', '/gestion/profile')['body'], 'name="confirm_password"'));
        $first = $ask($c, ['confirm_password' => $pass]);
        $again = $json($first)['publicKey'] ?? [];
        check('ajout avec le bon mot de passe : options données', $ok($first));

        // Options de navigator.credentials.create().
        $handle = (string) ($options['user']['id'] ?? '');
        $me = $account('alice@example.com');
        check('défi : 32 octets aléatoires, nouveau à chaque demande', strlen($unb64((string) $options['challenge'])) === 32 && strlen($unb64((string) $again['challenge'])) === 32 && $options['challenge'] !== $again['challenge']);
        check('identifiant WebAuthn du compte : 32 octets aléatoires, stables, ni l’e-mail ni l’identifiant interne', strlen($unb64($handle)) === 32 && $handle === $again['user']['id']
            && $handle === ($me['passkeys']['handle'] ?? '') && !str_contains($unb64($handle), 'alice') && !str_contains($handle . $unb64($handle) . bin2hex($unb64($handle)), (string) $me['id']));
        check('options : site, compte, algorithmes, attestation « none », clé découvrable préférée, vérification exigée', $options['rp'] === ['id' => 'localhost', 'name' => 'Atelier Clés']
            && $options['user']['name'] === 'alice@example.com' && $options['user']['displayName'] === 'Alice Test'
            && $options['pubKeyCredParams'] === [['type' => 'public-key', 'alg' => -7], ['type' => 'public-key', 'alg' => -8], ['type' => 'public-key', 'alg' => -257]]
            && $options['attestation'] === 'none' && $options['authenticatorSelection'] === ['residentKey' => 'required', 'requireResidentKey' => true, 'userVerification' => 'required']
            && $options['excludeCredentials'] === [] && $options['timeout'] === 300000);

        // Tous les refus de l'inscription : rien n'est enregistré.
        $wrong = [
            'mauvais défi' => ['challenge' => $b64(random_bytes(32))],
            'défi d’une demande précédente' => ['challenge' => $options['challenge']],
            'défi vide' => ['challenge' => ''],
            'mauvaise origine (autre port)' => ['origin' => 'http://localhost:' . ($port + 1)],
            'mauvaise origine (https)' => ['origin' => 'https://' . $host],
            'mauvaise origine (autre site)' => ['origin' => 'https://evil.example'],
            'mauvaise origine (sans port)' => ['origin' => 'http://localhost'],
            'origine suivie d’un chemin' => ['origin' => $origin . '/'],
            'mauvais rpIdHash' => ['rp' => 'evil.example'],
            'rpIdHash de l’origine entière' => ['rp' => $origin],
            'vérification de l’utilisateur absente (UV)' => ['flags' => 0x41],
            'présence de l’utilisateur absente (UP)' => ['flags' => 0x44],
            'clé créée non annoncée (AT)' => ['flags' => 0x05],
            'extensions annoncées (ED) mais absentes' => ['flags' => 0xc5],
            'type clientData inversé (webauthn.get)' => ['type' => 'webauthn.get'],
            'demande venue du cadre d’un autre site (crossOrigin)' => ['client' => ['crossOrigin' => true]],
            'CBOR tronqué' => ['mangle' => static fn (string $o): string => substr($o, 0, -1)],
            'CBOR tronqué au milieu' => ['mangle' => static fn (string $o): string => substr($o, 0, 60)],
            'octet en trop après l’objet d’attestation' => ['mangle' => static fn (string $o): string => $o . "\x00"],
            'octets en trop après la clé publique' => ['tail' => "\x00"],
            'format d’attestation « packed »' => ['fmt' => 'packed'],
            'déclaration d’attestation non vide' => ['stmt' => $map([[$tstr('x5c'), $bstr('certificat')]])],
            'objet d’attestation avec une entrée en trop' => ['object' => $map([[$tstr('fmt'), $tstr('none')], [$tstr('attStmt'), "\xa0"], [$tstr('authData'), $bstr($authData('localhost', 0x45, 0, $created($alice)))], [$tstr('x'), $int(1)]])],
            'objet d’attestation sans authData' => ['object' => $map([[$tstr('fmt'), $tstr('none')], [$tstr('attStmt'), "\xa0"]])],
            'authData trop court' => ['auth' => substr($authData('localhost', 0x45, 0), 0, 36)],
            'identifiant de clé vide' => ['auth' => $authData('localhost', 0x45, 0, str_repeat("\0", 16) . pack('n', 0) . $alice['cose'])],
            'identifiant de clé plus long que les données' => ['auth' => $authData('localhost', 0x45, 0, str_repeat("\0", 16) . pack('n', 900) . $alice['id'] . $alice['cose'])],
            'identifiant de clé de 1 024 octets' => ['auth' => $authData('localhost', 0x45, 0, str_repeat("\0", 16) . pack('n', 1024) . random_bytes(1024) . $alice['cose'])],
            'réponse vide' => ['object' => "\xa0"],
        ];
        foreach ($wrong as $label => $tweak) {
            [, $res] = $add($c, $alice, $tweak);
            check('inscription refusée : ' . $label, $refusedAdd($res), ($res['status'] ?? '') . ' ' . ($res['body'] ?? ''));
        }
        [, $res] = $add($c, $device('ES384'));
        check('inscription refusée : algorithme non proposé (ES384)', $refusedAdd($res));
        [, $res] = $add($c, $alice, ['before' => static fn (object $cl) => $age($cl, $challengeAge, 301)]);
        check('inscription refusée : défi expiré (plus de 5 minutes)', $refusedAdd($res), (string) ($res['body'] ?? ''));
        [, $res] = $add($c, $alice, ['before' => $swap('s:2:"op";s:6:"create";', 's:2:"op";s:3:"get";')]);
        check('inscription refusée : défi donné pour une connexion', $refusedAdd($res));
        [, $res] = $add($c, $alice, ['before' => $swap('s:3:"uid";s:10:"' . $me['id'] . '";', 's:3:"uid";s:10:"0123456789";')]);
        check('inscription refusée : défi donné à un autre compte', $refusedAdd($res));
        [, $res] = $add($c, $alice, ['before' => static fn (object $cl) => $age($cl, $challengeAge, 290)]);
        $kept = $account('alice@example.com')['passkeys']['keys'] ?? [];
        check('défi de 4 min 50 : accepté, clé enregistrée avec le compte', $ok($res) && count($kept) === 1 && $kept[0]['id'] === $b64($alice['id']) && $kept[0]['alg'] === -7
            && $kept[0]['count'] === 0 && $kept[0]['used'] === 0 && $kept[0]['name'] === 'Clé d’accès' && abs($kept[0]['created'] - time()) < 60, json_encode($kept));
        check('fichier des comptes : toujours privé (0600) et protégé', (fileperms($copy . '/data/users.php') & 0777) === 0600 && str_starts_with((string) file_get_contents($copy . '/data/users.php'), Store::GUARD));
        check('aucune clé enregistrée par les réponses refusées', count($kept) === 1);
        // Défi à usage unique, lié à la session et au compte.
        $second = $device();
        [, $res, , $sent] = $add($c, $second, [], ['label' => '<b>Clé USB</b> du   bureau ' . str_repeat('x', 60)]);
        $replay = $req($c, 'POST', '/gestion/api/passkey', $csrf($c) + $sent, ['Accept: application/json']);
        check('réponse rejouée (même défi) : refusée', $ok($res) && $refusedAdd($replay));
        check('nom de la clé : texte brut, 40 caractères au plus', ($account('alice@example.com')['passkeys']['keys'][1]['name'] ?? '') === mb_substr('Clé USB du bureau ' . str_repeat('x', 60), 0, 40));
        // Une réponse refusée, puis une réponse valable pour le même défi.
        $third = $device();
        [, $res, $pk] = $add($c, $third, ['type' => 'webauthn.get']);
        $retry = $req($c, 'POST', '/gestion/api/passkey', $csrf($c) + ['attestation' => $b64($attestation($authData('localhost', 0x45, 0, $created($third)))),
            'client' => $b64($clientData('webauthn.create', (string) $pk['challenge'], $origin))], ['Accept: application/json']);
        check('défi consommé même quand la réponse est refusée', $refusedAdd($res) && $refusedAdd($retry) && !str_contains($sessionRaw($c), 'passkey|'));
        $c2 = client($port);
        $signIn($c2, 'alice@example.com', $pass);
        [, $res] = $add($c, $device(), ['as' => $c2, 'token' => $csrf($c2)]);
        check('défi d’une autre session du même compte : refusé', $refusedAdd($res));
        $noOptions = $req($c2, 'POST', '/gestion/api/passkey', $csrf($c2) + ['attestation' => $b64($attestation($authData('localhost', 0x45, 0, $created($device())))), 'client' => $b64($clientData('webauthn.create', '', $origin))], ['Accept: application/json']);
        check('réponse sans défi demandé : refusée', $refusedAdd($noOptions));
        [, $res] = $add($c, $alice);
        check('clé déjà enregistrée (même identifiant) : refusée', $refusedAdd($res) && count($account('alice@example.com')['passkeys']['keys']) === 2);
        check('excludeCredentials : les clés déjà enregistrées', ($json($ask($c))['publicKey']['excludeCredentials'] ?? null) === [['type' => 'public-key', 'id' => $b64($alice['id'])], ['type' => 'public-key', 'id' => $b64($second['id'])]]);
        check('journal de sécurité : clé ajoutée', substr_count($log(), '"event":"passkey_added"') === 2 && str_contains($log(), '"user":"alice@example.com"'));
        $profile = $req($c, 'GET', '/gestion/profile')['body'];
        check('Mon profil : clés listées (nom, date d’ajout, dernière utilisation), suppression proposée', str_contains($profile, '2 / 5') && str_contains($profile, '<b>' . mb_substr('Clé USB du bureau ' . str_repeat('x', 60), 0, 40) . '</b>')
            && str_contains($profile, 'Ajoutée le ' . e(fmt_date(time(), 'fr'))) && substr_count($profile, 'Jamais utilisée') === 2 && substr_count($profile, 'value="passkey-delete"') === 2 && str_contains($profile, 'name="key" value="' . $b64($second['id']) . '"'));

        // Autres algorithmes, extensions de l'authentificateur, limite de 5 clés.
        $ed = $device('EdDSA');
        [, $res] = $add($c, $ed, [], ['label' => 'EdDSA']);
        check('clé EdDSA (sodium) : enregistrée', $ok($res) && ($account('alice@example.com')['passkeys']['keys'][2]['alg'] ?? 0) === -8);
        $rs = $device('RS256');
        [, $res] = $add($c, $rs, ['flags' => 0xc5, 'tail' => $map([[$tstr('credProtect'), $int(2)]])], ['label' => 'RS256']);
        check('clé RS256, avec une extension de l’authentificateur (ED) : enregistrée', $ok($res) && ($account('alice@example.com')['passkeys']['keys'][3]['alg'] ?? 0) === -257);
        // Deux sessions reçoivent chacune un défi quand il reste une place : la seconde réponse arrive quand le compte est plein.
        $late = $device();
        $token2 = $csrf($c2);
        $pk2 = $json($req($c2, 'POST', '/gestion/api/passkey', $token2, ['Accept: application/json']))['publicKey'] ?? [];
        $fifth = $device();
        [, $res] = $add($c, $fifth, [], ['label' => 'Cinquième']);
        check('cinquième clé : enregistrée', $ok($res) && count($account('alice@example.com')['passkeys']['keys']) === 5);
        $lateRes = $req($c2, 'POST', '/gestion/api/passkey', $token2 + ['attestation' => $b64($attestation($authData('localhost', 0x45, 0, $created($late)))),
            'client' => $b64($clientData('webauthn.create', (string) ($pk2['challenge'] ?? ''), $origin))], ['Accept: application/json']);
        check('plus de 5 clés : refusé à l’enregistrement, sous verrou', $lateRes['status'] === 400 && str_contains($lateRes['body'], '5 clés') && count($account('alice@example.com')['passkeys']['keys']) === 5, $lateRes['body']);
        $first = $ask($c);
        check('plus de 5 clés : aucun défi donné', $first['status'] === 400 && !isset($json($first)['publicKey']) && str_contains($first['body'], '5 clés'));
        $profile = $req($c, 'GET', '/gestion/profile')['body'];
        check('Mon profil : limite expliquée, plus de formulaire d’ajout', str_contains($profile, '5 / 5') && !str_contains($profile, 'data-passkey=') && !str_contains($profile, 'passkey.js') && str_contains($profile, 'Tu as déjà 5 clés'));

        // Suppression (jeton CSRF), d'une clé du compte seulement.
        $del = $req($c, 'POST', '/gestion/profile', ['action' => 'passkey-delete', 'key' => $b64($fifth['id'])]);
        check('suppression sans jeton CSRF : refusée', count($account('alice@example.com')['passkeys']['keys']) === 5 && $del['status'] === 302);
        $del = $req($c, 'POST', '/gestion/profile', $csrf($c) + ['action' => 'passkey-delete', 'key' => $b64($fifth['id'])]);
        $after = $account('alice@example.com')['passkeys'];
        check('suppression d’une clé : retirée du compte, journal, identifiant WebAuthn conservé', $del['status'] === 302 && str_ends_with($del['headers']['location'] ?? '', '/gestion/profile#cles')
            && count($after['keys']) === 4 && !in_array($b64($fifth['id']), array_column($after['keys'], 'id'), true) && $after['handle'] === $handle && str_contains($log(), '"event":"passkey_removed"'));
        $req($c, 'POST', '/gestion/profile', $csrf($c) + ['action' => 'passkey-delete', 'key' => 'inconnue']);
        check('suppression d’une clé inconnue : rien ne change', count($account('alice@example.com')['passkeys']['keys']) === 4 && substr_count($log(), '"event":"passkey_removed"') === 1);

        // Second compte, créé par l'administratrice : mot de passe provisoire à remplacer d'abord.
        $req($c, 'POST', '/gestion/users', $csrf($c) + ['name' => 'Bob Test', 'email' => 'bob@example.com', 'role' => 'editor', 'confirm_password' => $pass]);
        preg_match('~: ((?:[A-Za-z0-9]{4}-){3}[A-Za-z0-9]{4})~', $req($c, 'GET', '/gestion/users')['body'], $m);
        $b = client($port);
        $signIn($b, 'bob@example.com', $m[1] ?? '');
        $bobDevice = $device();
        $must = $ask($b);
        check('mot de passe provisoire : aucune clé d’accès avant de l’avoir remplacé', $must['status'] === 403 && !isset($json($must)['publicKey'])
            && !str_contains($req($b, 'GET', '/gestion/profile')['body'], 'data-passkey='));
        $bobPass = 'Le-mot-de-passe-de-Bob';
        $req($b, 'POST', '/gestion/profile', $csrf($b) + ['action' => 'password', 'current' => $m[1] ?? '', 'password' => $bobPass]);
        [, $res, $bobOptions] = $add($b, $bobDevice, [], ['label' => 'Téléphone de Bob']);
        $bobHandle = (string) ($bobOptions['user']['id'] ?? '');
        check('second compte : sa clé, son propre identifiant WebAuthn', $ok($res) && strlen($unb64($bobHandle)) === 32 && $bobHandle !== $handle && count($account('bob@example.com')['passkeys']['keys'] ?? []) === 1);
        [, $res] = $add($b, $alice);
        check('clé d’un autre compte (même identifiant) : refusée', $refusedAdd($res) && count($account('bob@example.com')['passkeys']['keys']) === 1);
        $req($b, 'POST', '/gestion/profile', $csrf($b) + ['action' => 'passkey-delete', 'key' => $b64($alice['id'])]);
        check('supprimer la clé d’un autre compte : impossible', count($account('alice@example.com')['passkeys']['keys']) === 4);

        /* ─────────────────────────── Connexion ─────────────────────────── */
        section('Clés d’accès : connexion sans mot de passe (HTTP, authentificateur simulé)');
        $forgive();
        /**
         * Connexion : demande un défi, signe avec l'appareil (réponse modifiable par $tweak), envoie avec l'identifiant
         * WebAuthn du compte. Renvoie [réponse au défi, réponse à la connexion (ou null), champs envoyés, options].
         */
        $enter = static function (object $cl, array &$dev, string $userHandle, array $tweak = []) use ($req, $json, $origin, $b64, $authData, $clientData, $sign): array {
            $token = $cl->token($req($cl, 'GET', '/gestion/login')['body']);
            $first = $req($cl, 'POST', '/gestion/login/passkey', $token, ['Accept: application/json']);
            $pk = $json($first)['publicKey'] ?? null;
            if (!is_array($pk)) {
                return [$first, null, [], []];
            }
            if (isset($tweak['before'])) {
                $tweak['before']($cl);
            }
            $count = $tweak['count'] ?? ($dev['count'] === 0 && !empty($dev['synced']) ? 0 : ++$dev['count']);
            $auth = $tweak['auth'] ?? $authData($tweak['rp'] ?? $pk['rpId'], $tweak['flags'] ?? 0x05, $count, $tweak['tail'] ?? '');
            $client = $clientData($tweak['type'] ?? 'webauthn.get', $tweak['challenge'] ?? $pk['challenge'], $tweak['origin'] ?? $origin, $tweak['client'] ?? []);
            $sig = ($tweak['forge'] ?? static fn (string $s): string => $s)($sign($tweak['signer'] ?? $dev, $auth . hash('sha256', $client, true)));
            $sent = ['id' => $tweak['id'] ?? $b64($dev['id']), 'auth' => $b64($auth), 'client' => $b64($client), 'sig' => $b64($sig), 'user' => $tweak['user'] ?? $userHandle, 'next' => $tweak['next'] ?? ''];
            return [$first, $req($cl, 'POST', '/gestion/login/passkey', ($tweak['token'] ?? $token) + $sent, ['Accept: application/json']), $sent, $pk];
        };
        /** Champs d'une réponse valable d'un appareil pour un défi. */
        $answer = static function (array $dev, string $challenge, int $count, string $userHandle) use ($origin, $b64, $authData, $clientData, $sign): array {
            $auth = $authData('localhost', 0x05, $count);
            $client = $clientData('webauthn.get', $challenge, $origin);
            return ['id' => $b64($dev['id']), 'auth' => $b64($auth), 'client' => $b64($client), 'sig' => $b64($sign($dev, $auth . hash('sha256', $client, true))), 'user' => $userHandle];
        };
        $in = static fn (object $cl): bool => $req($cl, 'GET', '/gestion')['status'] === 200;
        $refusal = '{"ok":false,"error":"Connexion par clé d’accès refusée. Réessaie, ou utilise ton mot de passe."}';
        $denied = static fn (?array $res): bool => $res !== null && $res['status'] === 401 && $res['body'] === $refusal;

        $loginPage = $req(client($port), 'GET', '/gestion/login');
        check('un compte a une clé : bouton et script sur la page de connexion, formulaire du mot de passe intact', str_contains($loginPage['body'], 'data-passkey="/gestion/login/passkey"')
            && str_contains($loginPage['body'], 'Se connecter avec une clé d’accès') && (bool) preg_match('~<script src="/assets/admin/passkey\.js\?v=[a-f0-9]+" defer></script>~', $loginPage['body'])
            && str_contains($loginPage['body'], 'name="password"') && 'Content-Security-Policy: ' . ($loginPage['headers']['content-security-policy'] ?? '') === Security::headers('admin')[4]
            && preg_match_all('~<script(?![^>]*\bsrc=)(?![^>]*type="application/json")~', $loginPage['body']) === 0);

        // Défi : jeton du formulaire exigé, rien sur les comptes, une session anonyme par tentative réservée.
        $v = client($port);
        $before = sessions($copy);
        $page = $req($v, 'GET', '/gestion/login');
        $noToken = $req($v, 'POST', '/gestion/login/passkey', [], ['Accept: application/json']);
        check('défi sans jeton du formulaire : refusé, aucune session créée', $noToken['status'] === 419 && !isset($json($noToken)['publicKey']) && sessions($copy) === $before);
        $crossSite = $req($v, 'POST', '/gestion/login/passkey', $v->token($page['body']), ['Accept: application/json', 'Origin: https://evil.example']);
        check('défi demandé depuis un autre site : refusé', $crossSite['status'] === 419 && sessions($copy) === $before);
        $get = $req($v, 'GET', '/gestion/login/passkey');
        check('adresse de connexion par clé : POST seulement', $get['status'] === 302 && str_ends_with($get['headers']['location'] ?? '', '/gestion/login'));
        $first = $req($v, 'POST', '/gestion/login/passkey', $v->token($page['body']), ['Accept: application/json']);
        $pk = $json($first)['publicKey'] ?? [];
        check('options de connexion : défi de 32 octets, site, vérification exigée, aucune liste de clés', $first['status'] === 200 && array_keys($pk) === ['challenge', 'rpId', 'allowCredentials', 'userVerification', 'timeout']
            && strlen($unb64((string) $pk['challenge'])) === 32 && $pk['rpId'] === 'localhost' && $pk['allowCredentials'] === [] && $pk['userVerification'] === 'required' && $pk['timeout'] === 300000);
        check('réponse au défi : rien d’aucun compte', !preg_match('~alice|bob|example\.com~', $first['body']) && !str_contains($first['body'], $handle) && !str_contains($first['body'], $b64($alice['id'])));
        check('défi lié à une session anonyme, tentative réservée sur le réseau', sessions($copy) === $before + 1 && str_contains($sessionRaw($v), 'passkey|') && str_contains($sessionRaw($v), (string) $pk['challenge'])
            && !str_contains($sessionRaw($v), 'uid|') && $limits() === 1);

        // Connexion réussie : même session qu'après un mot de passe, sans la confirmation « mot de passe saisi ».
        $forgive();
        $v = client($port);
        $failuresBefore = substr_count($log('login-failures'), "\n");
        $anonymous = '';
        [, $res, $sent] = $enter($v, $alice, $handle, ['before' => static function (object $cl) use (&$anonymous, $jarValue): void {
            $anonymous = $jarValue($cl, 'eclair_sid');
        }]);
        $me = $account('alice@example.com');
        check('connexion par clé : acceptée', $res !== null && $res['status'] === 200 && $json($res) === ['ok' => true, 'next' => '/gestion'] && $in($v), (string) ($res['body'] ?? ''));
        $raw = $sessionRaw($v);
        check('session : nouvel identifiant (celle du défi est effacée), compte, version du compte, aucun défi restant', $anonymous !== '' && !in_array($jarValue($v, 'eclair_sid'), ['', $anonymous], true)
            && !is_file($copy . '/data/sessions/' . hash('sha256', $anonymous) . '.php') && is_file($sessionFile($v))
            && str_contains($raw, 'uid|s:' . strlen((string) $me['id']) . ':"' . $me['id'] . '";') && str_contains($raw, 'ver|i:' . (int) $me['ver'] . ';') && !str_contains($raw, 'passkey|'));
        check('session : pas de confirmation du mot de passe (les actions sensibles le demanderont)', str_contains($raw, 'sudo|i:0;') && (bool) preg_match('/born\|i:\d{10};/', $raw));
        $sensitive = $ask($v);
        check('connecté par clé : ajouter une clé redemande le mot de passe', $sensitive['status'] === 403 && !isset($json($sensitive)['publicKey']));
        check('clé : compteur de signatures et dernière utilisation enregistrés', ($me['passkeys']['keys'][0]['count'] ?? 0) === 1 && abs(($me['passkeys']['keys'][0]['used'] ?? 0) - time()) < 60 && (int) $me['last_login'] > 0);
        check('journal de sécurité : connexion par clé d’accès', str_contains($log(), '"event":"passkey_login"') && substr_count($log('login-failures'), "\n") === $failuresBefore);
        check('connexion réussie : tentatives rendues, appareil reconnu', $limits() === 0 && $jarValue($v, 'eclair_dev') !== '');
        check('Mon profil : dernière utilisation affichée', str_contains($req($v, 'GET', '/gestion/profile')['body'], e("Dernière utilisation : à l'instant")));
        // La réponse d'une connexion réussie, rejouée telle quelle.
        $w = client($port);
        $token = $w->token($req($w, 'GET', '/gestion/login')['body']);
        $req($w, 'POST', '/gestion/login/passkey', $token, ['Accept: application/json']);
        $replay = $req($w, 'POST', '/gestion/login/passkey', $token + $sent, ['Accept: application/json']);
        check('réponse rejouée dans une autre session (autre défi) : refusée', $denied($replay) && !$in($w));
        $late = $req($w, 'POST', '/gestion/login/passkey', $token + $sent, ['Accept: application/json']);
        check('seconde réponse pour le même défi : refusée (défi consommé par le premier refus)', $late['status'] === 401 && str_contains($late['body'], 'Délai dépassé') && !$in($w));
        check('session anonyme d’un refus : effacée', !is_file($sessionFile($w)));

        // Tous les refus de la connexion : même réponse, aucune session ouverte.
        $other = $device();
        $wrong = [
            'mauvais défi' => ['challenge' => $b64(random_bytes(32))],
            'défi vide' => ['challenge' => ''],
            'mauvaise origine (autre port)' => ['origin' => 'http://localhost:' . ($port + 1)],
            'mauvaise origine (https)' => ['origin' => 'https://' . $host],
            'mauvaise origine (autre site)' => ['origin' => 'https://evil.example'],
            'mauvais rpIdHash' => ['rp' => 'evil.example'],
            'vérification de l’utilisateur absente (UV)' => ['flags' => 0x01],
            'présence de l’utilisateur absente (UP)' => ['flags' => 0x04],
            'clé créée annoncée (AT) dans une connexion' => ['flags' => 0x45],
            'extensions annoncées (ED) mais absentes' => ['flags' => 0x85],
            'octet en trop après les données de l’authentificateur' => ['tail' => "\x00"],
            'données de l’authentificateur tronquées' => ['auth' => substr($authData('localhost', 0x05, 99), 0, 36)],
            'type clientData inversé (webauthn.create)' => ['type' => 'webauthn.create'],
            'demande venue du cadre d’un autre site (crossOrigin)' => ['client' => ['crossOrigin' => true]],
            'signature fausse (un bit changé)' => ['forge' => static fn (string $s): string => substr($s, 0, -1) . chr(ord(substr($s, -1)) ^ 1)],
            'signature vide' => ['forge' => static fn (string $s): string => ''],
            'signature d’une autre clé' => ['signer' => $other],
            'clé d’un autre compte (identifiant d’Alice, signature de Bob)' => ['signer' => $bobDevice],
            'clé d’un autre compte (identifiant WebAuthn de Bob)' => ['user' => $bobHandle],
            'identifiant WebAuthn absent' => ['user' => ''],
            'clé inconnue' => ['id' => $b64($other['id']), 'signer' => $other],
            'clé supprimée' => ['id' => $b64($fifth['id']), 'signer' => $fifth],
            'identifiant de clé qui n’est pas du base64url' => ['id' => '../../users'],
        ];
        $bodies = [];
        foreach ($wrong as $label => $tweak) {
            $forgive();
            $x = client($port);
            [, $res] = $enter($x, $alice, $handle, $tweak + ['count' => 50]);
            check('connexion refusée : ' . $label, $denied($res) && !$in($x) && !is_file($sessionFile($x)), ($res['status'] ?? '') . ' ' . ($res['body'] ?? ''));
            $bodies[] = ($res['status'] ?? '') . ($res['body'] ?? '') . json_encode(array_diff_key($res['headers'] ?? [], ['date' => 1, 'set-cookie' => 1]));
        }
        check('même réponse (état, corps, en-têtes) pour une clé inconnue, supprimée, d’un autre compte ou mal signée', count(array_unique($bodies)) === 1, implode(' | ', array_unique($bodies)));
        check('aucun compteur de la clé n’a bougé pendant les refus', ($account('alice@example.com')['passkeys']['keys'][0]['count'] ?? 0) === 1);
        check('journal des échecs : refus notés, avec le compte visé quand la clé est connue', substr_count($log('login-failures'), '"via":"passkey"') >= count($wrong)
            && str_contains($log('login-failures'), '"event":"login_failed","ip":"127.0.0.1","user":"alice@example.com"') && str_contains($log('login-failures'), '"event":"login_failed","ip":"127.0.0.1","user":""'));
        $forgive();
        $x = client($port);
        [, $res] = $enter($x, $alice, $handle, ['before' => static fn (object $cl) => $age($cl, $challengeAge, 301)]);
        check('connexion refusée : défi expiré (plus de 5 minutes)', $res !== null && $res['status'] === 401 && str_contains($res['body'], 'Délai dépassé') && !$in($x));
        foreach (['défi donné pour un ajout' => $swap('s:2:"op";s:3:"get";', 's:2:"op";s:6:"create";'), 'défi lié à un compte' => $swap('s:3:"uid";s:0:"";', 's:3:"uid";s:10:"' . $me['id'] . '";')] as $label => $before) {
            $forgive();
            $x = client($port);
            [, $res] = $enter($x, $alice, $handle, ['before' => $before, 'count' => 50]);
            check('connexion refusée : ' . $label, $res !== null && $res['status'] === 401 && str_contains($res['body'], 'Délai dépassé') && !$in($x));
        }
        $x = client($port);
        [, $res] = $enter($x, $alice, $handle, ['token' => []]);
        check('connexion sans jeton du formulaire : refusée', $res !== null && $res['status'] === 419 && !$in($x));
        // Une réponse refusée, puis une réponse valable pour le même défi.
        $forgive();
        $x = client($port);
        [, $res, , $pk] = $enter($x, $alice, $handle, ['type' => 'webauthn.create', 'count' => 50]);
        $retry = $req($x, 'POST', '/gestion/login/passkey', $x->token($req($x, 'GET', '/gestion/login')['body']) + $answer($alice, (string) $pk['challenge'], 50, $handle), ['Accept: application/json']);
        check('défi consommé même quand la réponse est refusée', $denied($res) && $retry['status'] === 401 && str_contains($retry['body'], 'Délai dépassé') && !$in($x));

        // Compteur de signatures : il doit avancer ; une clé synchronisée (compteur toujours nul) reste acceptée.
        $forgive();
        $x = client($port);
        [, $res] = $enter($x, $alice, $handle, ['count' => 7]);
        check('compteur qui avance (1 → 7) : accepté', $res !== null && $res['status'] === 200 && ($account('alice@example.com')['passkeys']['keys'][0]['count'] ?? 0) === 7);
        $alice['count'] = 7;
        foreach ([7 => 'identique', 3 => 'qui recule', 0 => 'retombé à zéro'] as $count => $label) {
            $forgive();
            $x = client($port);
            $events = substr_count($log(), '"event":"passkey_counter"');
            [, $res] = $enter($x, $alice, $handle, ['count' => $count]);
            check("compteur $label : refusé, noté au journal de sécurité", $denied($res) && !$in($x) && substr_count($log(), '"event":"passkey_counter"') === $events + 1
                && ($account('alice@example.com')['passkeys']['keys'][0]['count'] ?? 0) === 7);
        }
        check('journal : compteur en recul, avec le compte', str_contains($log(), '"event":"passkey_counter","ip":"127.0.0.1","user":"alice@example.com"'));
        $forgive();
        $second['synced'] = true;
        $x = client($port);
        [, $res] = $enter($x, $second, $handle);
        check('clé sans compteur (synchronisée) : acceptée', $res !== null && $res['status'] === 200 && ($account('alice@example.com')['passkeys']['keys'][1]['count'] ?? -1) === 0);
        $x = client($port);
        [, $res] = $enter($x, $second, $handle);
        check('clé sans compteur : acceptée de nouveau, avec un nouveau défi', $res !== null && $res['status'] === 200);
        // Deux demandes simultanées avec la même réponse : la seconde a lu la session avant que la première n'en retire le défi
        // (session remise dans l'état que la seconde avait lu). Une seule passe, et ce n'est pas pris pour une clé copiée.
        foreach (['sans compteur' => [$second, 0], 'avec compteur' => [$alice, 8]] as $label => [$dev, $count]) {
            $forgive();
            $x = client($port);
            $token = $x->token($req($x, 'GET', '/gestion/login')['body']);
            $pk = $json($req($x, 'POST', '/gestion/login/passkey', $token, ['Accept: application/json']))['publicKey'];
            $file = $sessionFile($x);
            $snapshot = (string) file_get_contents($file);
            $sent = $answer($dev, (string) $pk['challenge'], $count, $handle);
            $jar = (string) file_get_contents($x->jar);
            $events = substr_count($log(), '"event":"passkey_counter"');
            $one = $req($x, 'POST', '/gestion/login/passkey', $token + $sent, ['Accept: application/json']);
            $twin = client($port);
            file_put_contents($twin->jar, $jar);
            file_put_contents($file, $snapshot);
            $two = $req($twin, 'POST', '/gestion/login/passkey', $token + $sent, ['Accept: application/json']);
            check("même réponse, même défi, deux demandes (clé $label) : une seule ouvre une session", $one['status'] === 200 && $denied($two) && !$in($twin)
                && substr_count($log(), '"event":"passkey_counter"') === $events, $one['body'] . ' / ' . $two['body']);
        }
        $alice['count'] = 8;

        // Page demandée avant la connexion, double authentification, mot de passe toujours disponible.
        $forgive();
        $x = client($port);
        [, $res] = $enter($x, $alice, $handle, ['next' => '/content']);
        check('page demandée : suivie après la connexion', $json($res) === ['ok' => true, 'next' => '/gestion/content']);
        foreach (['//evil.example', 'https://evil.example', '/../x', '/content?x=1'] as $next) {
            $x = client($port);
            [, $res] = $enter($x, $alice, $handle, ['next' => $next]);
            check('page demandée douteuse (' . $next . ') : ignorée', $json($res) === ['ok' => true, 'next' => '/gestion']);
        }
        $patchUser('alice@example.com', static fn (array $u): array => ['totp' => ['on' => true, 'secret' => 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', 'last' => 0, 'recovery' => []]] + $u);
        $x = client($port);
        [, $res] = $enter($x, $alice, $handle);
        check('double authentification active : la clé vaut les deux facteurs, aucun code demandé', $res !== null && $res['status'] === 200 && $in($x));
        $x = client($port);
        $twoStep = $signIn($x, 'alice@example.com', $pass);
        check('mot de passe : toujours disponible, et le code reste demandé', $twoStep['status'] === 302 && str_ends_with($twoStep['headers']['location'] ?? '', '/gestion/login/2fa') && !$in($x));
        [, $res] = $enter($x, $alice, $handle);
        check('clé utilisée pendant l’attente du code : connexion ouverte, plus rien en attente', $res !== null && $res['status'] === 200 && $in($x) && !str_contains($sessionRaw($x), 'pending|'));
        $patchUser('alice@example.com', static fn (array $u): array => ['totp' => ['on' => false, 'secret' => '', 'last' => 0, 'recovery' => []]] + $u);
        // Page de connexion restée ouverte dans un onglet, alors que la session est déjà ouverte dans un autre.
        $stale = $req($x, 'POST', '/gestion/login/passkey', ['_ft' => $jarValue($x, 'eclair_ft')], ['Accept: application/json']);
        check('déjà connecté : aucun défi, la page de connexion est renvoyée vers l’administration', $stale['status'] === 200 && $json($stale) === ['ok' => true, 'next' => '/gestion']);

        /* ─────────────────────────── Limites de tentatives ─────────────────────────── */
        section('Clés d’accès : limites de tentatives, comptes modifiés, adresses sans WebAuthn');
        $forgive();
        $states = [];
        for ($i = 0; $i < 10; $i++) {
            $x = client($port);
            [, $res] = $enter($x, $alice, $handle, ['signer' => $other, 'count' => 60]);
            $states[] = $res['status'] ?? 0;
        }
        $x = client($port);
        $before = sessions($copy);
        $lockedLog = substr_count($log('login-failures'), '"event":"login_locked"');
        [$first, $res] = $enter($x, $alice, $handle, ['count' => 60]);
        check('limite de tentatives : 10 refus, puis plus aucun défi depuis ce réseau', $states === array_fill(0, 10, 401) && $first['status'] === 429 && $res === null
            && str_contains($first['body'], 'Trop de tentatives') && !isset($json($first)['publicKey']), implode(',', $states) . ' ' . $first['status']);
        check('réseau bloqué : aucune session créée, blocage noté une fois', sessions($copy) === $before && substr_count($log('login-failures'), '"event":"login_locked"') === $lockedLog + 1);
        $blockedPassword = $signIn(client($port), 'alice@example.com', $pass);
        check('même compteur que le mot de passe : le réseau est bloqué pour les deux', $blockedPassword['status'] === 401 && str_contains($blockedPassword['body'], 'Trop de tentatives'));
        // L'appareil où le compte s'est déjà connecté garde son propre compteur, comme pour le mot de passe.
        $req($v, 'POST', '/gestion/logout', $csrf($v));
        [$first, $res] = $enter($v, $alice, $handle, ['count' => 70]);
        check('appareil reconnu, réseau bloqué : son propriétaire se connecte quand même par clé', !isset($json($first)['next']) && $first['status'] === 200 && $res !== null && $res['status'] === 200 && $in($v),
            $first['status'] . ' ' . ($res['body'] ?? ''));
        // Compteur du compte (30 par heure, partagé avec le mot de passe) : calculé comme Auth::accountKey, avec la clé du site.
        $forgive();
        $secret = json_decode(Store::strip((string) file_get_contents($copy . '/data/keys.php')), true)['secret'];
        $acct = 'login-acct:' . substr(hash_hmac('sha256', 'login-acct|alice@example.com', $secret), 0, 3);
        file_put_contents($copy . '/data/limits/' . substr(hash('sha256', $acct), 0, 40) . '.php', Store::GUARD . json_encode(['k' => $acct, 'n' => 30, 't' => time(), 'b' => 0]));
        $x = client($port);
        [, $res] = $enter($x, $alice, $handle, ['count' => 80]);
        check('compte visé déjà à sa limite (30 essais par heure) : connexion par clé bloquée aussi', $res !== null && $res['status'] === 429 && str_contains($res['body'], 'Trop de tentatives') && !$in($x)
            && !is_file($sessionFile($x)));
        $forgive();

        // Mot de passe changé, autres appareils déconnectés : les clés restent. Accès retiré ou compte supprimé : elles partent.
        $newPass = 'Un-autre-mot-de-passe-solide';
        $signIn($c, 'alice@example.com', $pass);
        $req($c, 'POST', '/gestion/profile', $csrf($c) + ['action' => 'password', 'current' => $pass, 'password' => $newPass]);
        $x = client($port);
        [, $res] = $enter($x, $alice, $handle, ['count' => 90]);
        check('mot de passe changé : les clés restent, la connexion par clé aussi', count($account('alice@example.com')['passkeys']['keys']) === 4 && $res !== null && $res['status'] === 200 && $in($x)
            && !$in($v));
        $req($c, 'POST', '/gestion/profile', $csrf($c) + ['action' => 'revoke']);
        $y = client($port);
        [, $res] = $enter($y, $alice, $handle, ['count' => 91]);
        check('« Déconnecter mes autres appareils » : session par clé fermée, clés conservées', !$in($x) && count($account('alice@example.com')['passkeys']['keys']) === 4 && $res !== null && $res['status'] === 200 && $in($y));
        $patchUser('bob@example.com', static fn (array $u): array => ['must_change' => true] + $u);
        $x = client($port);
        [, $res] = $enter($x, $bobDevice, $bobHandle);
        check('compte au mot de passe provisoire : connexion par clé refusée', $denied($res) && !$in($x) && ($account('bob@example.com')['passkeys']['keys'][0]['count'] ?? -1) === 0);
        $patchUser('bob@example.com', static fn (array $u): array => ['must_change' => false] + $u);
        $forgive();
        $x = client($port);
        [, $res] = $enter($x, $bobDevice, $bobHandle);
        check('second compte : connexion par sa clé', $res !== null && $res['status'] === 200 && $in($x) && str_contains($sessionRaw($x), '"' . $account('bob@example.com')['id'] . '"'));
        $bobId = (string) $account('bob@example.com')['id'];
        $req($c, 'POST', '/gestion/users/' . $bobId, $csrf($c) + ['action' => 'reset', 'confirm_password' => $newPass]);
        $forgive();
        $y = client($port);
        [, $res] = $enter($y, $bobDevice, $bobHandle);
        check('mot de passe réinitialisé par un administrateur : clés du compte effacées, session fermée, clé refusée', !isset($account('bob@example.com')['passkeys']) && !$in($x) && $denied($res) && !$in($y));
        // Compte supprimé : ses clés partent avec lui.
        $patchUser('bob@example.com', static fn (array $u): array => ['must_change' => false, 'passkeys' => ['handle' => $bobHandle, 'keys' => [['id' => $b64($bobDevice['id']), 'alg' => -7,
            'pub' => $cose($bobDevice['cose'])['pub'], 'count' => 0, 'name' => 'Bob', 'created' => time(), 'used' => 0, 'last' => '']]]] + $u);
        $forgive();
        $x = client($port);
        [, $res] = $enter($x, $bobDevice, $bobHandle);
        check('clé remise au compte : acceptée (contrôle)', $res !== null && $res['status'] === 200);
        $req($c, 'POST', '/gestion/users/' . $bobId, $csrf($c) + ['action' => 'delete', 'confirm_password' => $newPass]);
        $forgive();
        $y = client($port);
        [, $res] = $enter($y, $bobDevice, $bobHandle);
        check('compte supprimé : plus aucune clé, connexion refusée', $account('bob@example.com') === [] && !str_contains((string) file_get_contents($copy . '/data/users.php'), $b64($bobDevice['id'])) && $denied($res) && !$in($y) && !$in($x));
        // Secours par FTP : mot de passe remplacé, double authentification et clés d'accès effacées.
        $ftpPass = 'Mot-de-passe-de-secours-9';
        file_put_contents($copy . '/data/reset.php', "<?php exit; ?>\nalice@example.com\n" . $ftpPass . "\n");
        $forgive();
        $x = client($port);
        $ftp = $signIn($x, 'alice@example.com', $ftpPass);
        check('réinitialisation par FTP : clés du compte effacées', $ftp['status'] === 302 && $in($x) && !isset($account('alice@example.com')['passkeys']));
        $nobody = client($port);
        $loginPage = $req($nobody, 'GET', '/gestion/login');
        check('plus aucune clé sur le site : la page de connexion redevient celle d’avant, plus aucun défi', !str_contains($loginPage['body'], 'passkey')
            && $req($nobody, 'POST', '/gestion/login/passkey', $nobody->token($loginPage['body']), ['Accept: application/json'])['status'] === 302);
        $renewed = $device();
        [, $res] = $add($x, $renewed, [], ['label' => 'Retour']);
        $old = $handle;
        $handle = (string) ($account('alice@example.com')['passkeys']['handle'] ?? '');
        check('nouvelle clé après le secours : nouvel identifiant WebAuthn', $ok($res) && strlen($unb64($handle)) === 32 && $handle !== $old);
        $forgive();
        $y = client($port);
        [, $res] = $enter($y, $alice, $old, ['count' => 95]);
        $y2 = client($port);
        [, $res2] = $enter($y2, $alice, $handle, ['count' => 96]);
        check('clé effacée par le secours : refusée, avec l’ancien identifiant WebAuthn comme avec le nouveau', $denied($res) && !$in($y) && $denied($res2) && !$in($y2));

        // Adresses où WebAuthn ne peut pas servir : fonction masquée, avec l'explication ; rien n'est accepté.
        // Par un autre hôte (127.0.0.1 au lieu de localhost), les cookies ne sont pas les mêmes non plus : autre session.
        $alt = client($port);
        $alt->login('alice@example.com', $ftpPass);
        $profile = $alt->req('GET', '/gestion/profile');
        check('autre hôte que l’adresse officielle (127.0.0.1) : explication, clés listées, pas de formulaire ni de script', $profile['status'] === 200 && str_contains($profile['body'], 'adresse officielle du site : ' . $origin)
            && str_contains($profile['body'], 'Retour') && str_contains($profile['body'], 'value="passkey-delete"') && !str_contains($profile['body'], 'data-passkey=') && !str_contains($profile['body'], 'passkey.js'));
        $refusedHost = $alt->req('POST', '/gestion/api/passkey', $alt->token($profile['body']), ['Accept: application/json']);
        check('autre hôte : aucun défi d’ajout', $refusedHost['status'] === 400 && !isset($json($refusedHost)['publicKey']) && str_contains($refusedHost['body'], 'adresse officielle'));
        $z = client($port);
        $page = $z->req('GET', '/gestion/login');
        $anon = $z->req('POST', '/gestion/login/passkey', $z->token($page['body']), ['Accept: application/json']);
        check('autre hôte : ni bouton, ni défi de connexion', $page['status'] === 200 && !str_contains($page['body'], 'passkey') && $anon['status'] === 302 && !isset($json($anon)['publicKey']));
        check('adresse officielle : bouton présent (contrôle)', str_contains($req(client($port), 'GET', '/gestion/login')['body'], 'data-passkey='));
        // Site en http hors localhost (adresse non vérifiée, lue dans la requête) : contexte non sécurisé.
        settings($copy, ['url' => 'http://atelier.example', 'security' => ['verified' => '']]);
        $plain = static fn (object $cl, string $method, string $path, array $data = []): array => $cl->req($method, $path, $data, ['Host: atelier.example', 'Accept: application/json']);
        $far = client($port);
        $page = $plain($far, 'GET', '/gestion/login');
        $plain($far, 'POST', '/gestion/login', $far->token($page['body']) + ['email' => 'alice@example.com', 'password' => $ftpPass]);
        $profile = $plain($far, 'GET', '/gestion/profile');
        check('site en http : fonction masquée, avec l’explication', $profile['status'] === 200 && str_contains($profile['body'], 'exigent une connexion sécurisée') && str_contains($profile['body'], 'Retour')
            && !str_contains($profile['body'], 'data-passkey=') && !str_contains($profile['body'], 'passkey.js'));
        $refusedHttp = $plain($far, 'POST', '/gestion/api/passkey', $far->token($profile['body']));
        $z = client($port);
        check('site en http : aucun défi (ajout, connexion), aucun bouton', $refusedHttp['status'] === 400 && !isset($json($refusedHttp)['publicKey']) && str_contains($refusedHttp['body'], 'connexion sécurisée')
            && !str_contains($page['body'], 'passkey') && $plain($z, 'POST', '/gestion/login/passkey', $z->token($plain($z, 'GET', '/gestion/login')['body']))['status'] === 302);
        // Même site derrière un proxy qui annonce le HTTPS (X-Forwarded-Proto) : l'origine attendue est en https://.
        $proxied = client($port)->req('GET', '/gestion/login', [], ['Host: atelier.example', 'X-Forwarded-Proto: https']);
        check('site derrière un proxy HTTPS : fonction proposée', str_contains($proxied['body'], 'data-passkey='));
        settings($copy, ['url' => $origin, 'security' => ['verified' => $origin]]);
        $forgive();
        $x2 = client($port);
        [, $res] = $enter($x2, $renewed, $handle);
        check('adresse officielle rétablie : la clé sert de nouveau', $res !== null && $res['status'] === 200 && $in($x2));
    } finally {
        proc_terminate($server);
        exec('rm -rf ' . escapeshellarg($copy));
    }
})($argv);
