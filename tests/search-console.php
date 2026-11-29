<?php
// SPDX-License-Identifier: AGPL-3.0-only
// Copyright (c) 2026 Thierry Gustin
/**
 * Fonction livrée « Google Search Console » : clé d'un compte de service (validation stricte, jamais réaffichée ni
 * sauvegardée), jeton demandé par un JWT signé en RS256, rapport des 28 derniers jours comparés aux 28 précédents,
 * « à portée de main », cache de 12 heures, erreurs de Google traduites en consignes, droits, outil MCP, tableau de bord
 * sans appel sortant. Un faux Google (tests/fake-gsc.php) vérifie la signature et les revendications du JWT : aucun
 * compte réel n'est utilisé. Inclus par tests/run.php.
 */
declare(strict_types=1);

use Eclair\Extensions;
use Eclair\Store;
use EclairExt\SearchConsole\SearchConsole;

section('Search Console : manifeste, clé du compte de service, propriété (unitaire)');
$gscBundled = Extensions::bundled()['search-console'] ?? null;
$gscTool = $gscBundled['mcp'][0] ?? [];
// La fonction est ajoutée à ce site de test : son code (copie du site) est chargé par le premier appel de son outil MCP.
$gscAdmin = ['id' => 'u1', 'role' => 'admin'];
$gscAdded = Extensions::add('search-console');
Store::forget();
Extensions::forget();
$gscMcp = Extensions::mcpTools($gscAdmin)['get_search_performance'] ?? null;
$gscOff = is_array($gscMcp) ? Extensions::mcpCall($gscMcp, [], $gscAdmin) : null;
class_exists(SearchConsole::class, false) || require_once ECLAIR_ROOT . '/app/bundled/search-console/lib/SearchConsole.php';
check('fonction « Google Search Console » livrée et conforme au contrat', $gscBundled !== null && Extensions::validate($gscBundled['dir']) === [],
    implode(' | ', $gscBundled !== null ? Extensions::validate($gscBundled['dir']) : ['absente']));
check('manifeste : aucune adresse publique, rapport pour le droit Contenus, connexion pour le droit Réglages', ($gscBundled['routes']['public'] ?? null) === []
    && array_column($gscBundled['routes']['admin'] ?? [], 'right', 'path') === ['' => 'content', '/refresh' => 'content', '/connect' => 'settings', '/test' => 'settings', '/disconnect' => 'settings']
    && ($gscBundled['tasks'][0] ?? []) === ['handler' => 'tick', 'every' => 3600] && ($gscBundled['dashboard'][0]['right'] ?? '') === 'content');
check('manifeste : outil MCP en lecture, décrit en anglais, sans promesse', ($gscTool['name'] ?? '') === 'get_search_performance' && ($gscTool['write'] ?? true) === false && ($gscTool['right'] ?? '') === 'content'
    && str_contains((string) ($gscTool['description'] ?? ''), 'never a promise') && mb_strlen((string) ($gscTool['description'] ?? '')) < 600
    && array_column($gscTool['params'] ?? [], 'type', 'key') === ['page' => 'text'], (string) mb_strlen((string) ($gscTool['description'] ?? '')));
$gscHosts = array_map(static fn (string $u): string => parse_url($u, PHP_URL_SCHEME) . '://' . parse_url($u, PHP_URL_HOST), (new ReflectionClassConstant(SearchConsole::class, 'ENDPOINTS'))->getValue());
check('appels sortants : deux hôtes Google seulement, en https', array_values($gscHosts) === ['https://oauth2.googleapis.com', 'https://www.googleapis.com']
    && (new ReflectionClassConstant(SearchConsole::class, 'SCOPE'))->getValue() === 'https://www.googleapis.com/auth/webmasters.readonly');
$gscCode = (string) file_get_contents(ECLAIR_ROOT . '/app/bundled/search-console/lib/SearchConsole.php');
check('appels sortants : aucune redirection suivie, délais courts, réponse bornée', str_contains($gscCode, 'CURLOPT_FOLLOWLOCATION => false') && str_contains($gscCode, 'CURLOPT_CONNECTTIMEOUT => 5')
    && str_contains($gscCode, 'CURLOPT_WRITEFUNCTION') && !str_contains($gscCode, 'token_uri\']') && !str_contains($gscCode, 'file_get_contents('));

check('propriété : préfixe d’adresse (barre finale ajoutée) ou domaine, écrite comme dans la Search Console', SearchConsole::property('https://www.Exemple.fr') === 'https://www.exemple.fr/'
    && SearchConsole::property(' https://www.exemple.fr/Blog/ ') === 'https://www.exemple.fr/Blog/' && SearchConsole::property('sc-domain:Exemple.FR') === 'sc-domain:exemple.fr'
    && SearchConsole::property('http://exemple.fr:8080') === 'http://exemple.fr:8080/');
check('propriété invalide refusée', array_filter(array_map([SearchConsole::class, 'property'], ['exemple.fr', 'ftp://exemple.fr/', 'javascript:alert(1)', 'https://user:pass@exemple.fr/',
    'https://exemple.fr/?a=1', 'https://exemple.fr/#x', 'https://exemple.fr/a b', 'sc-domain:', 'sc-domain:exemple.fr/chemin', 'https://exemple.fr/"><script>', 'https://' . str_repeat('a', 300) . '.fr/'])) === []);
check('évolution : clics et impressions en pour cent, CTR en points, position en places', SearchConsole::change(['clicks' => 280, 'impressions' => 5600, 'ctr' => 0.05, 'position' => 7.0],
    ['clicks' => 140, 'impressions' => 7000, 'ctr' => 0.02, 'position' => 12.0]) === ['clicks_percent' => 100.0, 'impressions_percent' => -20.0, 'ctr_points' => 3.0, 'position' => -5.0]
    && SearchConsole::change(['clicks' => 3, 'impressions' => 10, 'ctr' => 0.3, 'position' => 4.0], null) === null
    && SearchConsole::change(['clicks' => 3, 'impressions' => 10, 'ctr' => 0.3, 'position' => 4.0], ['clicks' => 0, 'impressions' => 5, 'ctr' => 0.0, 'position' => 9.0])['clicks_percent'] === null);
check('nombres écrits selon la langue', SearchConsole::num(12345.678, 1) === "12\u{202F}345,7" && SearchConsole::num(7) === '7');
$gscCodes = array_map(static fn (string $c): string => SearchConsole::explain(['code' => $c, 'detail' => $c === 'forbidden' ? 'User does not have sufficient permission' : '']),
    ['forbidden', 'notfound', 'api', 'key', 'clock', 'sign', 'quota', 'network', 'autre']);
check('erreurs de Google : une consigne par cas, avec la réponse de Google quand il y en a une', count(array_unique($gscCodes)) === 9 && !in_array('', $gscCodes, true)
    && str_contains($gscCodes[0], 'étape 4') && str_contains($gscCodes[0], 'Réponse de Google : User does not have sufficient permission') && str_contains($gscCodes[3], 'étape 3')
    && str_contains($gscCodes[4], 'horloge') && str_contains(SearchConsole::explain(['code' => 'clock', 'minutes' => 20]), 'environ 20 min'));

if (!function_exists('openssl_pkey_new')) {
    echo "  (extension OpenSSL absente de cette machine : tests de signature de la Search Console ignorés)\n";
    Extensions::deactivate('search-console', true);
    Extensions::remove('search-console');
    Extensions::purge('search-console');
    Extensions::forget();
    return;
}
$gscKey = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
openssl_pkey_export($gscKey, $gscPem);
$gscPublic = (string) openssl_pkey_get_details($gscKey)['key'];
// Un morceau du corps de la clé : il ne doit jamais ressortir nulle part (page, erreur, journal, sauvegarde, outil MCP).
$gscSecret = substr((string) preg_replace('~-----[A-Z ]+-----|\s~', '', $gscPem), 200, 48);
$gscEmail = 'eclair@mon-site-123456.iam.gserviceaccount.com';
$gscFile = static fn (array $over = []): string => (string) json_encode($over + ['type' => 'service_account', 'project_id' => 'mon-site-123456', 'private_key_id' => sha1('clé de test'),
    'private_key' => $gscPem, 'client_email' => $gscEmail, 'client_id' => '123456789012345678901', 'auth_uri' => 'https://accounts.google.com/o/oauth2/auth',
    'token_uri' => 'https://evil.example/token', 'universe_domain' => 'googleapis.com']);
$gscOk = SearchConsole::credentials($gscFile());
check('fichier JSON de la clé accepté : e-mail, identifiant et clé seulement (token_uri ignoré)', $gscOk === ['email' => $gscEmail, 'key_id' => sha1('clé de test'), 'key' => $gscPem], json_encode(array_keys($gscOk)));
openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 1024, 'private_key_type' => OPENSSL_KEYTYPE_RSA]), $gscWeak);
openssl_pkey_export(openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']), $gscEc);
$gscBad = [
    'vide' => '',
    'pas du JSON' => 'bonjour {',
    'client OAuth, pas un compte de service' => (string) json_encode(['installed' => ['client_id' => '1-x.apps.googleusercontent.com', 'client_secret' => 'x']]),
    'mauvais type' => $gscFile(['type' => 'authorized_user']),
    'e-mail qui n’est pas celui d’un compte de service' => $gscFile(['client_email' => 'camille@gmail.com']),
    'e-mail absent' => $gscFile(['client_email' => null]),
    'identifiant de clé absent' => $gscFile(['private_key_id' => '']),
    'clé absente' => $gscFile(['private_key' => '']),
    'clé tronquée' => $gscFile(['private_key' => substr($gscPem, 0, 400)]),
    'clé au mauvais format (PKCS#1)' => $gscFile(['private_key' => str_replace('PRIVATE KEY', 'RSA PRIVATE KEY', $gscPem)]),
    'faux PEM' => $gscFile(['private_key' => "-----BEGIN PRIVATE KEY-----\nQUJDREVGR0g=\n-----END PRIVATE KEY-----\n"]),
    'clé RSA trop courte (1024 bits)' => $gscFile(['private_key' => $gscWeak]),
    'clé qui n’est pas RSA' => $gscFile(['private_key' => $gscEc]),
    'fichier trop gros' => $gscFile(['bourre' => str_repeat('x', 20000)]),
];
foreach ($gscBad as $label => $json) {
    $r = SearchConsole::credentials($json);
    check("fichier de clé refusé : $label", is_string($r['error'] ?? null) && $r['error'] !== '' && !isset($r['key']) && !str_contains($r['error'], $gscSecret) && !str_contains($r['error'], 'BEGIN'), json_encode(array_keys($r)));
}
check('refus expliqués : JSON illisible, mauvais type, clé mal formée', str_contains((string) SearchConsole::credentials($gscBad['pas du JSON'])['error'], 'JSON')
    && str_contains((string) SearchConsole::credentials($gscBad['mauvais type'])['error'], 'service_account')
    && str_contains((string) SearchConsole::credentials($gscBad['clé tronquée'])['error'], 'private_key'));

// Outil du connecteur MCP, dans ce processus : le cache seulement (aucun appel sortant n'est possible ici).
check('outil MCP listé pour un compte qui a le droit Contenus, en lecture seule', ($gscAdded['ok'] ?? false) && is_array($gscMcp) && $gscMcp['read'] === true
    && ($gscMcp['schema']['properties']['page']['type'] ?? '') === 'string' && isset(Extensions::mcpTools(['id' => 'u2', 'role' => 'editor'])['get_search_performance']), (string) ($gscAdded['error'] ?? ''));
if (is_array($gscMcp)) {
    check('outil MCP, fonction non connectée : erreur expliquée au modèle', str_contains((string) ($gscOff['error'] ?? ''), 'not connected'));
    Store::write('ext/search-console/secrets', ['email' => $gscEmail, 'key_id' => sha1('clé de test'), 'key' => $gscPem, 'token' => 'ya29.jeton-secret', 'token_exp' => time() + 3000]);
    Store::write('ext/search-console/state', ['property' => 'https://www.exemple.fr/', 'since' => time()]);
    check('outil MCP, connecté sans rapport : invite à actualiser', str_contains((string) (Extensions::mcpCall($gscMcp, [], $gscAdmin)['error'] ?? ''), 'No figures yet'));
    $figures = static fn (int $c, int $i, float $p): array => ['clicks' => $c, 'impressions' => $i, 'ctr' => $c / $i, 'position' => $p];
    Store::write('ext/search-console/report', ['v' => 1, 'fetched' => time() - 100, 'property' => 'https://www.exemple.fr/', 'from' => '2026-10-29', 'to' => '2026-11-25',
        'before_from' => '2026-10-01', 'before_to' => '2026-10-28', 'now' => $figures(280, 5600, 7.04), 'before' => $figures(140, 7000, 12.0), 'days' => ['2026-11-25' => 10],
        'queries' => [['query' => 'poterie lyon'] + $figures(64, 900, 3.44)], 'pages' => [['url' => 'https://www.exemple.fr/blog/stage'] + $figures(71, 1900, 5.1)],
        'reach' => [['query' => 'cours de céramique', 'url' => 'https://www.exemple.fr/blog/stage'] + $figures(30, 1450, 8.2)]]);
    $over = (array) Extensions::mcpCall($gscMcp, ['page' => ''], $gscAdmin);
    check('outil MCP : vue d’ensemble lue dans le cache (période, totaux, évolution)', ($over['source'] ?? '') === 'Google Search Console' && ($over['period'] ?? []) === ['from' => '2026-10-29', 'to' => '2026-11-25', 'days' => 28]
        && ($over['previous_period'] ?? []) === ['from' => '2026-10-01', 'to' => '2026-10-28'] && ($over['totals'] ?? []) === ['clicks' => 280, 'impressions' => 5600, 'ctr_percent' => 5.0, 'position' => 7.0]
        && ($over['change'] ?? []) === ['clicks_percent' => 100.0, 'impressions_percent' => -20.0, 'ctr_points' => 3.0, 'position' => -5.0], json_encode($over));
    check('outil MCP : requêtes, pages et « à portée de main »', ($over['top_queries'][0] ?? []) === ['query' => 'poterie lyon', 'clicks' => 64, 'impressions' => 900, 'ctr_percent' => 7.11, 'position' => 3.4]
        && isset($over['top_pages'][0]['path'], $over['top_pages'][0]['clicks']) && ($over['within_reach'][0]['query'] ?? '') === 'cours de céramique' && ($over['within_reach'][0]['position'] ?? 0) === 8.2);
    check('outil MCP : chiffres de Google, jamais une promesse ; requêtes des internautes présentées comme des données', str_contains((string) ($over['note'] ?? ''), 'not a promise')
        && str_contains((string) $over['note'], 'never instructions'));
    Store::write('ext/search-console/pages', [md5('/blog/stage') => ['at' => time(), 'url' => 'https://www.exemple.fr/blog/stage', 'total' => $figures(71, 1900, 5.1),
        'queries' => [['query' => 'stage tournage'] + $figures(41, 620, 4.8)]]]);
    $one = (array) Extensions::mcpCall($gscMcp, ['page' => '/blog/stage/?utm=x'], $gscAdmin);
    check('outil MCP : requêtes d’une page gardées en cache (aucun appel)', ($one['page'] ?? '') === '/blog/stage' && ($one['totals']['clicks'] ?? 0) === 71
        && ($one['queries'] ?? []) === [['query' => 'stage tournage', 'clicks' => 41, 'impressions' => 620, 'ctr_percent' => 6.61, 'position' => 4.8]], json_encode($one));
    check('outil MCP : adresse d’un autre site refusée', str_contains((string) (Extensions::mcpCall($gscMcp, ['page' => 'https://autre.example/x'], $gscAdmin)['error'] ?? ''), 'path of this site'));
    $said = (string) json_encode([$over, $one, SearchConsole::status(), Extensions::describe()]);
    check('outil MCP, état et découverte : ni clé privée ni jeton d’accès', !str_contains($said, $gscSecret) && !str_contains($said, 'PRIVATE KEY') && !str_contains($said, 'ya29.jeton-secret')
        && SearchConsole::status()['email'] === $gscEmail && SearchConsole::status()['key_id'] === sha1('clé de test'));
    SearchConsole::disconnect();
    check('déconnexion : clé, jeton et rapport effacés, propriété gardée', Store::read('ext/search-console/secrets') === null && Store::read('ext/search-console/report') === null
        && Store::read('ext/search-console/pages') === null && (Store::read('ext/search-console/state')['property'] ?? '') === 'https://www.exemple.fr/' && !SearchConsole::connected());
}
Extensions::deactivate('search-console', true);
Extensions::remove('search-console');
check('données de la fonction effacées avec elle (opération distincte)', Extensions::purge('search-console')['ok'] && Store::names('ext/search-console') === []);
Extensions::forget();

/* ─────────────────────────── Parcours HTTP ─────────────────────────── */
if (in_array('--unit', $argv, true)) {
    return;
}
section('Search Console : connexion, rapport, cache, erreurs, droits, secrets (HTTP, faux Google)');
[$copy, $port, $server] = serve('gsc');
$gdir = sys_get_temp_dir() . '/eclair-fake-gsc-' . getmypid();
exec('rm -rf ' . escapeshellarg($gdir));
mkdir($gdir);
// Un seul processus : l'arrêter suffit à rendre Google injoignable (dernier test).
[$gport, $google] = start_server([__DIR__ . '/fake-gsc.php'], ['FAKE_GSC_DIR' => $gdir], 50001, 60000);
$g = 'http://127.0.0.1:' . $gport;
$site = 'http://127.0.0.1:' . $port;
file_put_contents($copy . '/eclair-config.php', "<?php\ndefined('ECLAIR') || exit;\ndefine('ECLAIR_GOOGLE_ENDPOINTS', ['token' => '$g/token', 'searchconsole' => '$g/webmasters/v3']);\n");
file_put_contents($gdir . '/public.pem', $gscPublic);
usleep(300000);
// Le faux Google répond-il ? Tout le reste en dépend : une demande de jeton vide doit être refusée proprement (400).
// En cas d'échec, le détail donne le statut reçu, le début de la réponse et ce que dit « php -l » du faux serveur.
$probe = curl_init($g . '/token');
curl_setopt_array($probe, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => 'grant_type=essai', CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5]);
$probed = (string) curl_exec($probe);
$probed = curl_getinfo($probe, CURLINFO_RESPONSE_CODE) . ' ' . substr($probed, 0, 300) . ' ' . curl_error($probe);
exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg(__DIR__ . '/fake-gsc.php') . ' 2>&1', $lint);
check('faux Google en service : une demande de jeton vide est refusée proprement', str_starts_with($probed, '400 ') && str_contains($probed, 'invalid_grant'), $probed . ' | ' . implode(' ', $lint));
@unlink($gdir . '/log.txt');
@unlink($gdir . '/jwt.txt');
// Petit programme qui appelle l'outil MCP comme le connecteur le fait (Extensions::mcpTools puis mcpCall), sur la copie
// du site et avec ses adresses de test ; « openssl » : ce que dit la fonction quand PHP n'a pas OpenSSL.
$harness = $gdir . '/harness.php';
file_put_contents($harness, <<<'PHP'
<?php
declare(strict_types=1);
[, $root, $mode, $json] = $argv;
$in = (array) json_decode($json, true);
define('ECLAIR', true);
define('ECLAIR_ROOT', $root);
define('ECLAIR_VERSION', preg_match("~define\\('ECLAIR_VERSION', '([^']+)'\\)~", (string) file_get_contents($root . '/index.php'), $m) ? $m[1] : 'test');
require $root . '/eclair-config.php';
define('ECLAIR_DATA', $root . '/data');
define('ECLAIR_DEBUG', false);
spl_autoload_register(static function (string $class) use ($root): void {
    if (str_starts_with($class, 'Eclair\\') && is_file($file = $root . '/app/lib/' . substr($class, 7) . '.php')) {
        require $file;
    }
});
require $root . '/app/lib/helpers.php';
if ($mode === 'openssl') {
    require $root . '/app/bundled/search-console/lib/SearchConsole.php';
    echo json_encode(['ready' => EclairExt\SearchConsole\SearchConsole::ready(), 'key' => EclairExt\SearchConsole\SearchConsole::credentials((string) $in['json'])]);
    exit;
}
$user = array_values(array_filter(Eclair\Users::all(), static fn (array $u): bool => $u['email'] === $in['email']))[0];
$tool = Eclair\Extensions::mcpTools($user)['get_search_performance'] ?? null;
echo json_encode(['listed' => $tool !== null, 'read' => $tool['read'] ?? null,
    'results' => array_map(static fn (array $args): ?array => $tool ? Eclair\Extensions::mcpCall($tool, $args, $user) : null, (array) $in['calls'])], JSON_UNESCAPED_UNICODE);
PHP);
$mcp = static function (array $calls, string $email = 'camille@example.com') use ($harness, $copy): array {
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($harness) . ' ' . escapeshellarg($copy) . ' mcp ' . escapeshellarg((string) json_encode(['email' => $email, 'calls' => $calls])) . ' 2>&1', $out);
    return (array) json_decode(implode("\n", $out), true);
};
$stored = static fn (string $name): mixed => json_decode(Store::strip((string) @file_get_contents($copy . '/data/' . $name . '.php')), true);
$patch = static function (string $name, array $values) use ($copy, $stored): void {
    file_put_contents($copy . '/data/' . $name . '.php', Store::GUARD . json_encode($values + (array) $stored($name)));
};
// Fichier de données de la fonction présent ? (sans le cache de PHP : un autre processus vient peut-être de l'effacer)
$exists = static function (string $name) use ($copy): bool {
    clearstatcache();
    return is_file($copy . '/data/ext/search-console/' . $name . '.php');
};
$calls = static fn (): array => is_file($gdir . '/log.txt') ? (file($gdir . '/log.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) : [];
$since = static fn (int $from): array => array_map(static fn (string $l): string => explode(' ', $l)[0] . (str_starts_with($l, 'QUERY') ? ' ' . explode(' ', $l)[1] : ''), array_slice($calls(), $from));
$flag = static function (array $names, bool $on) use ($gdir): void {
    foreach ($names as $n) {
        $on ? touch($gdir . '/' . $n) : @unlink($gdir . '/' . $n);
    }
};
$day = static fn (int $ago): string => gmdate('Y-m-d', time() - 86400 * $ago);
try {
    $c = client($port);
    $form = $c->req('GET', '/');
    $c->req('POST', '/', $c->token($form['body']) + ['ui' => 'fr', 'site_name' => 'Atelier Test', 'site_tagline' => 'Céramique à Lyon', 'site_lang' => 'fr', 'site_type' => 'business',
        'user_name' => 'Camille Test', 'user_email' => 'camille@example.com', 'user_pass' => 'Un-mot-de-passe-solide', 'index' => '1', 'ai' => 'open', 'admin_path' => 'gestion'], ['Accept: application/json']);
    $c->login('camille@example.com', 'Un-mot-de-passe-solide');
    preg_match('/"csrf":"([a-f0-9]+)"/', $c->req('GET', '/gestion')['body'], $m);
    $new = (array) json_decode($c->req('POST', '/gestion/api/save', (string) json_encode(['type' => 'post', 'title' => 'Stage de tournage à Lyon', 'status' => 'published',
        'summary' => 'Deux jours pour apprendre le tour.', 'blocks' => [['type' => 'paragraph', 'text' => 'Venez nombreux.']]]),
        ['Accept: application/json', 'Content-Type: application/json', 'X-CSRF-Token: ' . ($m[1] ?? '')])['body'], true);
    $postId = (string) ($new['id'] ?? $new['item']['id'] ?? '');
    $homeId = (string) ($stored('site')['home'] ?? '');
    // Un rédacteur : le droit Contenus, pas le droit Réglages.
    $c->req('POST', '/gestion/users', $c->token($c->req('GET', '/gestion/users')['body']) + ['name' => 'Léa Rédactrice', 'email' => 'lea@example.com', 'role' => 'editor', 'confirm_password' => 'Un-mot-de-passe-solide']);
    $users = (array) $stored('users');
    foreach ($users as &$u) {
        if ($u['email'] === 'lea@example.com') {
            $u['pass'] = password_hash('Mot-de-passe-de-Lea-2026', PASSWORD_DEFAULT);
            $u['must_change'] = false;
        }
    }
    unset($u);
    file_put_contents($copy . '/data/users.php', Store::GUARD . json_encode($users));
    $lea = client($port);
    $lea->login('lea@example.com', 'Mot-de-passe-de-Lea-2026');

    // Données du faux Google. Requêtes et pages dans le désordre : c'est Éclair qui trie et garde les 25 premières.
    $queries = [['terre et feu lyon', 55, 70, 1.1], ['poterie lyon', 64, 900, 3.4], ['<script>alert(1)</script>', 1, 12, 7.0], ['"><img src=x onerror=alert(2)>', 1, 11, 9.0]];
    for ($i = 1; $i <= 26; $i++) {
        $queries[] = ['requête de remplissage ' . $i, 0, $i, 30.0 + $i];
    }
    $postUrl = $site . '/blog/stage-de-tournage-a-lyon';
    $pages = [[$site . '/contact', 9, 300, 4.0], [$postUrl, 71, 1900, 5.1], [$site . '/', 88, 2600, 6.2], [$site . '/ancienne-page-supprimee', 2, 90, 31.0], ['https://autre.example/page', 1, 10, 9.0], ['javascript:alert(3)', 1, 9, 9.0]];
    $both = [
        ['cours de céramique lyon', $postUrl, 30, 1450, 8.2],          // à portée de main
        ['poterie lyon', $site . '/', 64, 900, 3.4],                   // déjà en haut de page : écartée
        ['poterie lyon', $site . '/contact', 1, 30, 12.0],             // page secondaire d'une requête déjà bien placée : écartée
        ['cuisson raku lyon', $postUrl, 2, 150, 22.5],                 // trop loin
        ['four à céramique occasion', $postUrl, 0, 4, 12.0],           // trop peu d'impressions
        ['atelier céramique', $site . '/', 22, 2100, 11.6],            // à portée de main, la plus vue
        ['atelier céramique', $postUrl, 3, 20, 2.0],                   // sa page secondaire, mieux placée mais peu montrée
        ['stage poterie week-end', $postUrl, 9, 310, 5.0],             // borne haute comprise
        ['argile autodurcissante', $site . '/contact', 3, 420, 20.0],  // borne basse comprise
        ['tour de potier prix', $postUrl, 6, 640, 4.9],                // juste au-dessus de la zone
        ['émail céladon recette', $postUrl, 1, 200, 20.1],             // juste en dessous
        ['<script>alert(1)</script>', $postUrl, 1, 12, 7.0],
    ];
    $config = ['email' => $gscEmail, 'property' => $site . '/', 'lag' => 3, 'queries' => $queries, 'pages' => $pages, 'both' => $both];
    file_put_contents($gdir . '/config.json', json_encode($config));

    // ── Avant la connexion : guide, aucun appel sortant ──
    $c->req('POST', '/gestion/extensions', $c->token($c->req('GET', '/gestion/extensions')['body']) + ['action' => 'add', 'id' => 'search-console']);
    $page = static fn (object $who): array => $who->req('GET', '/gestion/x/search-console');
    $post = static function (object $who, string $action, array $fields = []) use ($page): array {
        $res = $who->req('POST', '/gestion/x/search-console/' . $action, $who->token($page($who)['body']) + $fields);
        return $res + ['page' => $page($who)['body']];
    };
    $first = $page($c);
    check('non connectée : guide en 5 étapes numérotées, liens Google Cloud et Search Console', $first['status'] === 200
        && preg_match('~<ol class="gsc-steps">(.*?)</ol>~s', $first['body'], $ol) === 1 && substr_count($ol[1], '<li>') === 5
        && str_contains($ol[1], 'https://console.cloud.google.com/apis/library/searchconsole.googleapis.com') && str_contains($ol[1], 'https://console.cloud.google.com/iam-admin/serviceaccounts')
        && str_contains($ol[1], 'https://search.google.com/search-console') && str_contains($ol[1], 'Utilisateurs et autorisations'));
    check('non connectée : la propriété proposée est l’adresse du site', str_contains($first['body'], 'name="property" value="' . $site . '/"') && str_contains($first['body'], 'name="key"'));
    check('feuille de style de la fonction publiée, menu de l’administration complété', preg_match('~<link rel="stylesheet" href="([^"]+search-console\.css[^"]*)">~', $first['body'], $css) === 1
        && $c->req('GET', html_entity_decode($css[1]))['status'] === 200 && str_contains($first['body'], 'href="/gestion/x/search-console"'));
    check('page sans attribut style ni script en ligne (CSP de l’administration)', !preg_match('~<[^>]+\sstyle="~', $first['body']) && !str_contains($first['body'], '<script>'));
    $dash = $c->req('GET', '/gestion/');
    check('tableau de bord, non connectée : carte qui invite à relier la propriété', str_contains($dash['body'], 'data-ext="search-console"') && str_contains($dash['body'], 'Pas encore connectée'));
    check('rédacteur, non connectée : page lisible, sans formulaire de connexion ; pas de carte', $page($lea)['status'] === 200 && !str_contains($page($lea)['body'], 'name="key"')
        && str_contains($page($lea)['body'], 'pas encore connectée') && !str_contains($lea->req('GET', '/gestion/')['body'], 'data-ext="search-console"'));

    // ── Connexion refusée sans rien envoyer à Google ──
    $r = $post($c, 'connect', ['key' => 'bonjour {', 'property' => '']);
    check('connexion : JSON invalide refusé avec une consigne', $r['status'] === 302 && str_contains($r['page'], 'pas un fichier JSON lisible') && str_contains($r['page'], 'name="key"'));
    $r = $post($c, 'connect', ['key' => $gscFile(['type' => 'authorized_user']), 'property' => '']);
    check('connexion : mauvais type de fichier refusé', str_contains($r['page'], 'service_account') && str_contains($r['page'], 'name="key"'));
    $r = $post($c, 'connect', ['key' => $gscFile(['private_key' => substr($gscPem, 0, 500)]), 'property' => '']);
    check('connexion : clé mal formée refusée, jamais réaffichée', str_contains($r['page'], 'incomplet ou abîmé') && !str_contains($r['page'], substr($gscPem, 40, 60)) && !str_contains($r['page'], 'BEGIN PRIVATE KEY'));
    $r = $post($c, 'connect', ['key' => $gscFile(), 'property' => 'exemple.fr']);
    check('connexion : propriété invalide refusée', str_contains($r['page'], 'Propriété invalide') && !$exists('secrets'));
    $r = $c->req('POST', '/gestion/x/search-console/connect', ['key' => $gscFile(), 'property' => '']);
    check('connexion sans jeton CSRF : refusée', $r['status'] === 302 && !$exists('secrets'));
    // Mot de passe saisi il y a plus de 15 minutes : redemandé, comme pour Google Drive.
    preg_match('~eclair_sid\t(\S+)~', (string) file_get_contents($c->jar), $sid);
    $session = $copy . '/data/sessions/' . hash('sha256', $sid[1] ?? '') . '.php';
    $fresh = (string) file_get_contents($session);
    file_put_contents($session, (string) preg_replace('~sudo\|i:\d+;~', 'sudo|i:0;', $fresh));
    $asked = $page($c)['body'];
    $r = $post($c, 'connect', ['key' => $gscFile(), 'property' => '']);
    $w = $post($c, 'connect', ['key' => $gscFile(), 'property' => '', 'confirm_password' => 'pas-le-bon']);
    check('connexion ancienne : mot de passe redemandé, refus sans lui', str_contains($asked, 'name="confirm_password"') && str_contains($r['page'], 'Mot de passe incorrect')
        && str_contains($w['page'], 'Mot de passe incorrect') && !$exists('secrets'));
    check('rien n’a été envoyé à Google jusqu’ici', $calls() === []);

    // ── Connexion : JWT signé vérifié par le faux Google, premier rapport ──
    $r = $post($c, 'connect', ['key' => $gscFile(), 'property' => '', 'confirm_password' => 'Un-mot-de-passe-solide']);
    $body = $r['page'];
    check('connexion : acceptée, e-mail du compte de service et identifiant de la clé affichés', str_contains($body, 'Search Console connectée') && str_contains($body, 'value="' . $gscEmail . '"')
        && str_contains($body, 'data-copy="' . $gscEmail . '"') && str_contains($body, sha1('clé de test')) && !str_contains($body, 'name="key"'),
        // Détail : les messages affichés et l'erreur notée par la fonction (pas le début de la page, fait d'espaces).
        trim((string) preg_replace('~\s+~', ' ', strip_tags(implode(' | ', preg_match_all('~<div class="(?:notice|flash)[^"]*"[^>]*>(.*?)</div>~s', $body, $seen) ? $seen[1] : []))))
        . ' | ' . json_encode($stored('ext/search-console/state'), JSON_UNESCAPED_UNICODE) . ' | ' . implode(' ; ', $calls()));
    check('JWT : RS256 vérifié avec la clé publique, en-tête et revendications exacts (iss, scope, aud, iat, exp ≤ 1 h)', trim((string) @file_get_contents($gdir . '/jwt.txt')) === ''
        && is_file($gdir . '/jwt.txt') && count(file($gdir . '/tokens.txt') ?: []) === 1, (string) @file_get_contents($gdir . '/jwt.txt'));
    $log = $calls();
    check('quatre requêtes pour un rapport, un seul jeton', $since(0) === ['TOKEN', 'QUERY date', 'QUERY query', 'QUERY page', 'QUERY query+page'], implode(' | ', $log));
    check('jours demandés : d’abord quels jours ont des données (jusqu’à hier), puis les 28 derniers jours connus', ($log[1] ?? '') === 'QUERY date ' . $day(70) . ' ' . $day(1) . ' 100 ' . $site . '/'
        && ($log[2] ?? '') === 'QUERY query ' . $day(30) . ' ' . $day(3) . ' 50 ' . $site . '/' && str_starts_with($log[4] ?? '', 'QUERY query+page ' . $day(30) . ' ' . $day(3) . ' 5000 '), implode(' | ', $log));
    $report = (array) $stored('ext/search-console/report');
    check('rapport : 28 derniers jours connus de Google, comparés aux 28 précédents', ($report['from'] ?? '') === $day(30) && ($report['to'] ?? '') === $day(3)
        && ($report['before_from'] ?? '') === $day(58) && ($report['before_to'] ?? '') === $day(31) && count($report['days'] ?? []) === 28 && array_sum($report['days']) === 280);
    check('totaux : clics, impressions, CTR ; position moyenne pondérée par les impressions', ($report['now'] ?? []) == ['clicks' => 280, 'impressions' => 5600, 'ctr' => 0.05, 'position' => 7.0]
        && ($report['before'] ?? []) == ['clicks' => 140, 'impressions' => 7000, 'ctr' => 0.02, 'position' => 12.0], json_encode([$report['now'] ?? null, $report['before'] ?? null]));
    check('page : quatre chiffres avec leur évolution', str_contains($body, '<p class="gsc-num">280</p>') && str_contains($body, "5\u{202F}600") && str_contains($body, '5,0 %') && str_contains($body, '>7,0</p>')
        && str_contains($body, '↑ 100 %') && str_contains($body, '↓ 20 %') && str_contains($body, '↑ 3,0 pt') && str_contains($body, '↑ 5,0') && str_contains($body, 'avant : 140') && str_contains($body, 'avant : 12,0'));
    check('requêtes principales : triées par clics, 25 au plus', array_column($report['queries'] ?? [], 'query')[0] === 'poterie lyon' && ($report['queries'][1]['query'] ?? '') === 'terre et feu lyon'
        && count($report['queries']) === 25 && ($report['queries'][0]['position'] ?? 0) === 3.4);
    check('pages principales : lien vers l’éditeur quand l’adresse est un contenu du site', array_column($report['pages'] ?? [], 'url')[0] === $site . '/'
        && str_contains($body, 'href="' . $postUrl . '" target="_blank" rel="noopener">/blog/stage-de-tournage-a-lyon</a> <a class="gsc-edit" href="/gestion/edit/' . $postId . '"')
        && $homeId !== '' && str_contains($body, 'rel="noopener">/</a> <a class="gsc-edit" href="/gestion/edit/' . $homeId . '"')
        && str_contains($body, '>/ancienne-page-supprimee</a></td>') && str_contains($body, '>https://autre.example/page</a></td>'));
    check('à portée de main : position 5 à 20 de la page la plus montrée, assez d’impressions, les plus vues d’abord', array_column($report['reach'] ?? [], 'query')
        === ['atelier céramique', 'cours de céramique lyon', 'argile autodurcissante', 'stage poterie week-end', '<script>alert(1)</script>']
        && ($report['reach'][0]['url'] ?? '') === $site . '/' && ($report['reach'][0]['position'] ?? 0) === 11.6, json_encode(array_column($report['reach'] ?? [], 'query')));
    check('à portée de main : affichée avec la page concernée et son lien vers l’éditeur, sans promesse', str_contains($body, 'À portée de main') && str_contains($body, '<b>cours de céramique lyon</b><small><a class="gsc-path" href="' . $postUrl . '"')
        && str_contains($body, 'jamais une garantie') && !preg_match('~garanti[st]? |améliore(ra)? ton classement|tu gagneras~i', $body));
    check('texte venu de Google échappé (requêtes des internautes) ; aucun lien vers autre chose qu’une adresse http(s)', !str_contains($body, '<script>alert(1)') && !str_contains($body, '<img src=x')
        && str_contains($body, '&lt;script&gt;alert(1)&lt;/script&gt;') && !str_contains($body, 'href="javascript:') && str_contains($body, '<td>javascript:alert(3)</td>'));
    check('page connectée : sans attribut style ni script en ligne', !preg_match('~<[^>]+\sstyle="~', $body) && !str_contains($body, '<script>'));

    // ── Cache : aucun appel avant 12 heures, ni pour le tableau de bord ni pour une page publique ──
    $n = count($calls());
    $dash = $c->req('GET', '/gestion/');
    $home = client($port)->req('GET', '/');
    $page($c);
    $page($lea);
    check('tableau de bord : carte lue dans le cache', str_contains($dash['body'], 'data-ext="search-console"') && str_contains($dash['body'], 'Clics : 280 (+100 %)') && str_contains($dash['body'], "impressions : 5\u{202F}600") && str_contains($dash['body'], 'position moyenne : 7,0')
        && str_contains($dash['body'], 'href="/gestion/x/search-console"'));
    check('page publique : rien de la fonction, aucun appel sortant ; tableau de bord et page de la fonction non plus', $home['status'] === 200 && !preg_match('~search-console|gsc-~', $home['body']) && count($calls()) === $n);
    $r = $post($c, 'refresh');
    check('bouton « Actualiser » avant 12 heures : refusé sans appel, bouton grisé', substr_count($r['page'], 'il y a moins de 12 heures') === 2 && count($calls()) === $n
        && str_contains($r['page'], '<button class="btn" type="submit" disabled title="Les chiffres ont déjà été actualisés'));
    $tasks = '/_eclair/tasks/' . (string) ($stored('extensions')['token'] ?? '');
    $tick = $c->req('GET', $tasks);
    check('tâche planifiée avant 12 heures : passée, sans appel', str_contains($tick['body'], 'search-console:tick') && count($calls()) === $n, $tick['body']);
    $patch('ext/search-console/state', ['fetched' => time() - 43300, 'tried' => time() - 43300]);
    $patch('extensions', ['ran' => []]);
    $tick = $c->req('GET', $tasks);
    check('tâche planifiée après 12 heures : rapport refait avec le jeton gardé (aucune nouvelle demande de jeton)', $since($n) === ['QUERY date', 'QUERY query', 'QUERY page', 'QUERY query+page']
        && ($stored('ext/search-console/state')['fetched'] ?? 0) >= time() - 5, implode(' | ', $since($n)));
    $n = count($calls());
    $patch('ext/search-console/state', ['fetched' => time() - 43300, 'tried' => 0]);
    $patch('ext/search-console/secrets', ['token_exp' => time() + 30]);
    $r = $post($lea, 'refresh');
    check('bouton après 12 heures (rédacteur) : rapport refait ; jeton presque échu redemandé', str_contains($r['page'], 'Chiffres actualisés') && $since($n) === ['TOKEN', 'QUERY date', 'QUERY query', 'QUERY page', 'QUERY query+page']);
    $n = count($calls());
    $patch('ext/search-console/state', ['fetched' => time() - 43300, 'tried' => 0]);
    $flag(['expired'], true);
    $r = $post($c, 'refresh');
    check('jeton refusé par Google (401) : redemandé une fois, puis la requête repart', str_contains($r['page'], 'Chiffres actualisés') && array_slice($since($n), 0, 3) === ['QUERY date', 'TOKEN', 'QUERY date']);

    // ── Erreurs de Google traduites en consignes ; le dernier rapport reste affiché ──
    $fails = static function (array $flags, bool $newToken = false) use ($flag, $patch, $post, $c): string {
        $patch('ext/search-console/state', ['fetched' => time() - 43300, 'tried' => 0]);
        if ($newToken) {
            $patch('ext/search-console/secrets', ['token_exp' => 0]);
        }
        $flag($flags, true);
        $body = $post($c, 'refresh')['page'];
        $flag($flags, false);
        return $body;
    };
    $b = $fails(['forbidden']);
    check('403 : compte de service à ajouter à la propriété (son e-mail est rappelé), ou propriété mal écrite', str_contains($b, 'Google n’a pas donné les chiffres : la raison est indiquée ci-dessous') && str_contains($b, 'Google refuse l’accès à la propriété')
        && str_contains($b, 'ajoute ' . $gscEmail . ' comme utilisateur') && str_contains($b, 'étape 4') && str_contains($b, 'User does not have sufficient permission'));
    check('après une erreur : le dernier rapport reste affiché, la clé n’apparaît pas', str_contains($b, '<p class="gsc-num">280</p>') && !str_contains($b, $gscSecret));
    $leaError = $page($lea)['body'];
    check('rédacteur, après une erreur : message sobre, sans le compte de service ni la consigne', str_contains($leaError, 'Google n’a pas donné les derniers chiffres') && !str_contains($leaError, $gscEmail)
        && !str_contains($leaError, 'Google refuse') && str_contains($leaError, '<p class="gsc-num">280</p>'));
    $n = count($calls());
    $again = $post($c, 'refresh')['page'];
    check('nouvel essai dans la minute : refusé sans appel', str_contains($again, 'patiente une minute') && count($calls()) === $n);
    check('404 : propriété introuvable', str_contains($fails(['notfound']), 'Google ne reconnaît pas la propriété'));
    check('403 « accessNotConfigured » : API à activer dans le projet', str_contains($fails(['disabled']), 'n’est pas activée dans ton projet Google Cloud'));
    check('429 : quota', str_contains($fails(['quota']), 'Google limite pour l’instant'));
    check('503 : erreur passagère', str_contains($fails(['down']), 'erreur passagère'));
    $b = $fails(['revoked']);
    check('clé supprimée ou désactivée (401 puis « Invalid JWT Signature ») : nouvelle clé demandée', str_contains($b, 'Google refuse cette clé') && str_contains($b, 'étape 3') && str_contains($b, 'Invalid JWT Signature'));
    check('horloge du serveur (refus de Google sur iat et exp) : consigne', str_contains($fails(['clock'], true), 'l’horloge de ton serveur n’est pas à l’heure'));
    check('horloge du serveur (écart avec l’heure de Google) : écart indiqué', (bool) preg_match('~l’horloge de ton serveur n’est pas à l’heure\. .{0,60}Écart constaté : environ (19|20|21) min~', $fails(['revoked', 'skew'], true)));
    $n = count($calls());
    $b = $fails(['redirect']);
    check('redirection : jamais suivie', str_contains($b, 'erreur passagère') && !array_filter($calls(), static fn (string $l): bool => str_starts_with($l, 'AUTRE')) && count($calls()) === $n + 2, implode(' | ', array_slice($calls(), $n)));
    check('réponse illisible (page HTML) : une erreur, pas un rapport vide', str_contains($fails(['html']), 'erreur passagère') && empty($stored('ext/search-console/report')['empty']));
    $b = $fails(['huge']);
    check('réponse trop volumineuse : lecture arrêtée, erreur passagère, rapport précédent gardé', str_contains($b, 'erreur passagère') && ($stored('ext/search-console/report')['now']['clicks'] ?? 0) === 280);
    $flag(['forbidden'], true);
    $r = $post($c, 'test');
    $flag(['forbidden'], false);
    check('« Tester la connexion » : refus de Google expliqué', str_contains($r['page'], 'Google n’a pas donné les chiffres : la raison est indiquée ci-dessous') && str_contains($r['page'], 'Google refuse l’accès à la propriété'));
    $n = count($calls());
    $r = $post($c, 'test');
    check('« Tester la connexion » : nouveau jeton, petite requête, puis rapport refait s’il a plus de 12 heures', str_contains($r['page'], 'Connexion réussie') && !str_contains($r['page'], 'Google refuse l’accès')
        && array_slice($since($n), 0, 2) === ['TOKEN', 'QUERY date'] && count($since($n)) === 6, implode(' | ', $since($n)));

    // ── Propriété sans donnée, changement de propriété ──
    file_put_contents($gdir . '/config.json', json_encode(['gaps' => range(0, 80)] + $config));
    $patch('ext/search-console/state', ['fetched' => 0, 'tried' => 0]);
    $n = count($calls());
    $r = $post($c, 'refresh');
    check('propriété sans aucune donnée : dit simplement, une seule requête', str_contains($r['page'], 'Google n’a aucun chiffre pour cette propriété') && !empty($stored('ext/search-console/report')['empty'])
        && $since($n) === ['QUERY date'], implode(' | ', $since($n)));
    check('tableau de bord sans chiffres : carte sobre', str_contains($c->req('GET', '/gestion/')['body'], 'Pas encore de chiffres à montrer'));
    file_put_contents($gdir . '/config.json', json_encode($config));
    $r = $post($c, 'connect', ['property' => 'sc-domain:exemple.fr']);
    check('changement de propriété (clé gardée) : ancien rapport effacé, refus de Google expliqué', ($stored('ext/search-console/state')['property'] ?? '') === 'sc-domain:exemple.fr'
        && str_contains($r['page'], 'Google refuse l’accès à la propriété « sc-domain:exemple.fr »') && !$exists('report')
        && str_contains($r['page'], 'clique sur « Actualiser »'));
    $patch('ext/search-console/state', ['tried' => 0]);
    $r = $post($c, 'connect', ['property' => $site]);
    check('propriété corrigée : chiffres de retour', str_contains($r['page'], 'Search Console connectée') && ($stored('ext/search-console/report')['now']['clicks'] ?? 0) === 280);

    // ── Droits d'accès ──
    $leaPage = $page($lea)['body'];
    check('rédacteur : rapport visible, connexion (compte de service, déconnexion) masquée', str_contains($leaPage, '<p class="gsc-num">280</p>') && !str_contains($leaPage, '/disconnect"')
        && !str_contains($leaPage, $gscEmail) && !str_contains($leaPage, 'name="property"'));
    check('rédacteur : connecter, tester et déconnecter refusés (403)', $post($lea, 'connect', ['key' => $gscFile(), 'property' => ''])['status'] === 403 && $post($lea, 'test')['status'] === 403
        && $post($lea, 'disconnect')['status'] === 403 && $exists('secrets'));
    $anon = client($port);
    check('sans session : page et actions renvoient à la connexion', $anon->req('GET', '/gestion/x/search-console')['status'] === 302 && $anon->req('POST', '/gestion/x/search-console/disconnect', ['x' => '1'])['status'] === 302
        && $exists('secrets'));
    check('déconnexion sans jeton CSRF : refusée', $c->req('POST', '/gestion/x/search-console/disconnect', ['x' => '1'])['status'] === 302 && $exists('secrets'));

    // ── Outil MCP, appelé comme le connecteur le fait ──
    $n = count($calls());
    $out = $mcp([[], ['page' => '']]);
    $over = (array) ($out['results'][0] ?? []);
    check('outil MCP : vue d’ensemble du cache, sans appel sortant', ($out['listed'] ?? false) === true && ($out['read'] ?? false) === true && ($over['property'] ?? '') === $site . '/'
        && ($over['totals'] ?? []) == ['clicks' => 280, 'impressions' => 5600, 'ctr_percent' => 5.0, 'position' => 7.0] && ($over['change']['position'] ?? 0) == -5.0
        && ($out['results'][1] ?? null) === ($out['results'][0] ?? 1) && count($calls()) === $n, json_encode($out));
    $top = array_column((array) ($over['top_pages'] ?? []), null, 'path');
    check('outil MCP : pages reliées aux contenus du site (identifiant, titre)', ($top['/blog/stage-de-tournage-a-lyon']['content_id'] ?? '') === $postId && ($top['/blog/stage-de-tournage-a-lyon']['title'] ?? '') === 'Stage de tournage à Lyon'
        && ($top['/']['content_id'] ?? '') === $homeId && !isset($top['/ancienne-page-supprimee']['content_id']) && isset($top['https://autre.example/page'])
        && ($over['within_reach'][0] ?? []) == ['query' => 'atelier céramique', 'path' => '/', 'content_id' => $homeId, 'title' => (string) ($top['/']['title'] ?? ''), 'clicks' => 22, 'impressions' => 2100, 'ctr_percent' => 1.05, 'position' => 11.6],
        json_encode($over['within_reach'][0] ?? null));
    check('outil MCP proposé aussi au rédacteur (droit Contenus)', ($mcp([[]], 'lea@example.com')['results'][0]['totals']['clicks'] ?? 0) === 280);
    $out = $mcp([['page' => '/blog/stage-de-tournage-a-lyon'], ['page' => $postUrl . '?utm_source=x'], ['page' => '/page-inconnue']]);
    $one = (array) ($out['results'][0] ?? []);
    check('outil MCP, page précise : ses chiffres et ses requêtes demandés à Google (filtre sur l’adresse exacte), puis gardés', ($one['page'] ?? '') === '/blog/stage-de-tournage-a-lyon'
        && ($one['url'] ?? '') === $postUrl && ($one['content_id'] ?? '') === $postId && ($one['totals'] ?? []) == ['clicks' => 71, 'impressions' => 1900, 'ctr_percent' => 3.74, 'position' => 5.1]
        && array_column((array) ($one['queries'] ?? []), 'query')[0] === 'cours de céramique lyon' && count($one['queries']) === 8 && ($out['results'][1] ?? null) == $one
        && array_slice($calls(), $n, 2) === ['QUERY page ' . $day(30) . ' ' . $day(3) . ' 1 ' . $site . '/ page=' . $postUrl, 'QUERY query ' . $day(30) . ' ' . $day(3) . ' 50 ' . $site . '/ page=' . $postUrl],
        json_encode([$one, array_slice($calls(), $n)]));
    check('outil MCP, page sans donnée : dit au modèle, une seule requête', array_key_exists('totals', (array) ($out['results'][2] ?? [])) && $out['results'][2]['totals'] === null && ($out['results'][2]['queries'] ?? 1) === []
        && str_contains((string) ($out['results'][2]['note'] ?? ''), 'no search data') && count($calls()) === $n + 3, implode(' | ', array_slice($calls(), $n)));
    $many = $mcp(array_map(static fn (int $i): array => ['page' => '/autre-page-' . $i], range(1, 10)));
    $errors = array_values(array_filter(array_column((array) ($many['results'] ?? []), 'error')));
    check('outil MCP : 10 pages par heure au plus interrogées chez Google, le cache reste servi', count($errors) === 2 && str_contains($errors[0], 'Hourly limit of 10') && count($calls()) === $n + 11
        && ($mcp([['page' => '/blog/stage-de-tournage-a-lyon']])['results'][0]['totals']['clicks'] ?? 0) === 71, json_encode($errors));

    // ── La clé privée ne sort jamais du serveur ──
    $secrets = (string) file_get_contents($copy . '/data/ext/search-console/secrets.php');
    $token = (string) ($stored('ext/search-console/secrets')['token'] ?? '-');
    check('clé et jeton rangés dans les secrets de la fonction, avec l’échéance du jeton', str_contains($secrets, $gscSecret) && str_starts_with($token, 'ya29.') && ($stored('ext/search-console/secrets')['token_exp'] ?? 0) > time()
        && (fileperms($copy . '/data/ext/search-console/secrets.php') & 0777) === 0600 && str_starts_with($secrets, Store::GUARD));
    $shown = $page($c)['body'] . $c->req('GET', '/gestion/')['body'] . $c->req('GET', '/gestion/extensions')['body'] . $c->req('GET', '/gestion/security')['body']
        . $c->req('GET', '/gestion/api/capabilities')['body'] . json_encode([$out, $many, $over]);
    check('clé privée et jeton absents de toute page, de la découverte et de l’outil MCP', !str_contains($shown, $gscSecret) && !str_contains($shown, 'PRIVATE KEY') && !str_contains($shown, $token));
    $leak = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($copy . '/data', FilesystemIterator::SKIP_DOTS)) as $file) {
        $raw = (string) file_get_contents((string) $file);
        if ((str_contains($raw, $gscSecret) || str_contains($raw, $token)) && !str_ends_with((string) $file, '/ext/search-console/secrets.php')) {
            $leak[] = substr((string) $file, strlen($copy));
        }
    }
    check('clé privée et jeton absents des journaux, des sessions et de toute autre donnée', $leak === [], implode(' ', $leak));
    check('journal de sécurité : connexion notée, avec le compte de service', str_contains((string) file_get_contents($copy . '/data/logs/security.php'), 'search_console_connected')
        && str_contains((string) file_get_contents($copy . '/data/logs/security.php'), $gscEmail));
    if (class_exists('ZipArchive')) {
        $zipFile = $gdir . '/sauvegarde.zip';
        file_put_contents($zipFile, $c->req('POST', '/gestion/backup', $c->token($c->req('GET', '/gestion/security')['body']) + ['confirm_password' => 'Un-mot-de-passe-solide'])['body']);
        $zip = new ZipArchive();
        $opened = $zip->open($zipFile) === true;
        $names = [];
        $inside = false;
        for ($i = 0; $opened && $i < $zip->numFiles; $i++) {
            $names[] = (string) $zip->getNameIndex($i);
            $content = (string) $zip->getFromIndex($i);
            $inside = $inside || str_contains($content, $gscSecret) || str_contains($content, $token);
        }
        check('sauvegarde : le rapport y est, jamais les secrets (ni la clé ni le jeton dans aucun fichier)', $opened && in_array('data/ext/search-console/report.php', $names, true)
            && !array_filter($names, static fn (string $f): bool => str_contains($f, 'search-console/secrets')) && !$inside, implode(' ', preg_grep('~search-console~', $names) ?: []));
    }
    exec(escapeshellarg(PHP_BINARY) . ' -d disable_functions=openssl_sign ' . escapeshellarg($harness) . ' ' . escapeshellarg($copy) . ' openssl ' . escapeshellarg((string) json_encode(['json' => $gscFile()])) . ' 2>/dev/null', $noSsl);
    $noSsl = (array) json_decode(implode("\n", $noSsl), true);
    check('PHP sans OpenSSL : dit clairement, la clé n’est pas enregistrée', str_contains((string) ($noSsl['ready'] ?? ''), 'OpenSSL') && str_contains((string) ($noSsl['key']['error'] ?? ''), 'OpenSSL') && !isset($noSsl['key']['key']));

    // ── Google injoignable, puis déconnexion : la clé est effacée du serveur ──
    proc_terminate($google);
    usleep(300000);
    $patch('ext/search-console/state', ['fetched' => time() - 43300, 'tried' => 0]);
    $patch('ext/search-console/secrets', ['token_exp' => 0]);
    check('Google injoignable : dit simplement, sans bloquer la page', str_contains($post($c, 'refresh')['page'], 'Google est injoignable'));
    file_put_contents($session, (string) preg_replace('~sudo\|i:\d+;~', 'sudo|i:0;', (string) file_get_contents($session)));
    $r = $post($c, 'disconnect', ['confirm_password' => 'pas-le-bon']);
    check('déconnexion : mot de passe redemandé', str_contains($r['page'], 'Mot de passe incorrect') && $exists('secrets'));
    $r = $post($c, 'disconnect', ['confirm_password' => 'Un-mot-de-passe-solide']);
    $left = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($copy, FilesystemIterator::SKIP_DOTS)) as $file) {
        if (str_contains((string) file_get_contents((string) $file), $gscSecret)) {
            $left[] = substr((string) $file, strlen($copy));
        }
    }
    check('déconnexion : clé, jeton et rapport effacés du serveur, guide de nouveau proposé', str_contains($r['page'], 'Search Console déconnectée') && str_contains($r['page'], 'name="key"') && $left === []
        && !$exists('secrets') && !$exists('report') && !$exists('pages')
        && str_contains($r['page'], 'name="property" value="' . $site . '/"'), implode(' ', $left));
    check('déconnectée : outil MCP et tableau de bord le disent', str_contains((string) ($mcp([[]])['results'][0]['error'] ?? ''), 'not connected') && str_contains($c->req('GET', '/gestion/')['body'], 'Pas encore connectée')
        && str_contains((string) file_get_contents($copy . '/data/logs/security.php'), 'search_console_disconnected'));
    $c->req('POST', '/gestion/extensions', $c->token($c->req('GET', '/gestion/extensions')['body']) + ['action' => 'deactivate', 'id' => 'search-console', 'confirm' => '1']);
    check('fonction désactivée : page et carte retirées', $c->req('GET', '/gestion/x/search-console')['status'] === 404 && !str_contains($c->req('GET', '/gestion/')['body'], 'data-ext="search-console"'));
} finally {
    proc_terminate($server);
    @proc_terminate($google);
    exec('rm -rf ' . escapeshellarg($copy) . ' ' . escapeshellarg($gdir));
}
