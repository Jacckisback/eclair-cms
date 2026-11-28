<?php
// SPDX-License-Identifier: AGPL-3.0-only
// Copyright (c) 2026 Thierry Gustin
/**
 * Événements du noyau (manifeste « events » des fonctions) et fonction livrée « Webhooks » : adresses refusées (SSRF),
 * envoi signé après la réponse, familles d'événements, contenus programmés, journal, clé hors sauvegarde.
 * Inclus par tests/run.php.
 */
declare(strict_types=1);

use Eclair\Extensions;
use Eclair\Net;
use Eclair\Store;

section('Événements des fonctions et adresses sortantes (unitaire)');
check('adresse sortante : https et hôte public seulement', Net::pin('http://example.org/hook') === null && Net::pin('https://127.0.0.1/hook') === null
    && Net::pin('https://10.0.0.8/hook') === null && Net::pin('https://169.254.169.254/latest') === null && Net::pin('https://100.64.0.1/x') === null
    && Net::pin('https://user:pass@example.org/') === null && Net::pin('https://[::1]/x') === null && Net::pin('ftp://example.org/x') === null && Net::pin('https://exa%6dple.org/') === null);
check('adresse sortante : IP publique imposée à cURL', (Net::pin('https://93.184.216.34/hook')[CURLOPT_RESOLVE] ?? []) === ['93.184.216.34:443:93.184.216.34']
    && (Net::pin('https://93.184.216.34:8443/hook')[CURLOPT_RESOLVE] ?? []) === ['93.184.216.34:8443:93.184.216.34']);
check('hôte de confiance (tests, passerelle) : accepté tel quel, lui seul', Net::pin('http://127.0.0.1:9/x', ['http://127.0.0.1:9']) === [] && Net::pin('http://127.0.0.2:9/x', ['http://127.0.0.1:9']) === null);
$bundled = Extensions::bundled();
check('fonction « Webhooks » livrée et conforme au contrat', isset($bundled['webhooks']) && Extensions::validate($bundled['webhooks']['dir']) === []
    && in_array('message.received', array_column($bundled['webhooks']['events'], 'on'), true), implode(' | ', isset($bundled['webhooks']) ? Extensions::validate($bundled['webhooks']['dir']) : ['absente']));
$evTmp = sys_get_temp_dir() . '/eclair-ev-' . getmypid();
$evMake = static function (array $patch) use ($evTmp): string {
    $dir = $evTmp . '/' . bin2hex(random_bytes(3));
    mkdir($dir, 0755, true);
    exec('cp -r ' . escapeshellarg(dirname(__DIR__) . '/examples/extensions/bonjour') . '/. ' . escapeshellarg($dir));
    file_put_contents($dir . '/extension.json', json_encode(array_replace(json_decode((string) file_get_contents($dir . '/extension.json'), true), $patch)));
    return $dir;
};
check('manifeste : événement inconnu refusé', Extensions::validate($evMake(['events' => [['on' => 'user.login', 'handler' => 'daily']]])) !== []
    && Extensions::validate($evMake(['events' => [['on' => 'content.published', 'handler' => 'bad handler']]])) !== []
    && Extensions::validate($evMake(['events' => [['on' => 'content.published', 'handler' => 'daily']]])) === []);
exec('rm -rf ' . escapeshellarg($evTmp));
check('découverte : événements du noyau annoncés', Extensions::describe()['events'] === Extensions::EVENTS);

/* ─────────────────────────── Parcours HTTP ─────────────────────────── */
if (in_array('--unit', $argv, true)) {
    return;
}
section('Webhooks : envoi signé à chaque événement, jamais vers une adresse interne (HTTP)');
[$copy, $port, $server] = serve('webhooks');
$hookDir = sys_get_temp_dir() . '/eclair-fake-hook-' . getmypid();
@mkdir($hookDir);
[$hookPort, $hook] = start_server([__DIR__ . '/fake-hook.php'], ['FAKE_HOOK_DIR' => $hookDir, 'PHP_CLI_SERVER_WORKERS' => '2'], 40001, 50000);
$hookBase = 'http://127.0.0.1:' . $hookPort;
file_put_contents($copy . '/eclair-config.php', "<?php\ndefined('ECLAIR') || exit;\ndefine('ECLAIR_WEBHOOK_HOSTS', ['$hookBase']);\n");
usleep(300000);
$received = static function () use ($hookDir): array {
    return array_values(array_filter(array_map(static fn (string $l): ?array => json_decode($l, true), file($hookDir . '/log', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [])));
};
$stored = static fn (string $name): mixed => json_decode(substr((string) @file_get_contents($copy . '/data/' . $name . '.php'), strlen(Store::GUARD)), true);
try {
    $c = client($port);
    $form = $c->req('GET', '/');
    $c->req('POST', '/', $c->token($form['body']) + ['ui' => 'fr', 'site_name' => 'Atelier Test', 'site_tagline' => 'Céramique', 'site_lang' => 'fr', 'site_type' => 'business',
        'user_name' => 'Camille Test', 'user_email' => 'camille@example.com', 'user_pass' => 'Un-mot-de-passe-solide', 'index' => '1', 'ai' => 'open', 'admin_path' => 'gestion'], ['Accept: application/json']);
    $c->login('camille@example.com', 'Un-mot-de-passe-solide');
    preg_match('/"csrf":"([a-f0-9]+)"/', $c->req('GET', '/gestion')['body'], $m);
    $csrf = $m[1] ?? '';
    $api = static function (string $path, array $data) use ($c, $csrf): array {
        $res = $c->req('POST', '/gestion/' . $path, (string) json_encode($data), ['Accept: application/json', 'Content-Type: application/json', 'X-CSRF-Token: ' . $csrf]);
        return $res + ['json' => json_decode($res['body'], true)];
    };
    $post = static fn (array $over = []): array => $over + ['type' => 'post', 'title' => 'Ouverture de l’atelier', 'status' => 'published', 'summary' => 'L’atelier ouvre ses portes samedi.',
        'blocks' => [['type' => 'paragraph', 'text' => 'Venez nombreux.']]];
    $before = $api('api/save', $post(['title' => 'Avant la fonction']));
    check('sans la fonction : rien n’est envoyé, rien n’est chargé', $before['status'] === 200 && !is_file($hookDir . '/log'));
    $c->req('POST', '/gestion/extensions', $c->token($c->req('GET', '/gestion/extensions')['body']) + ['action' => 'add', 'id' => 'webhooks']);
    $page = $c->req('GET', '/gestion/x/webhooks');
    preg_match('/data-copy="([a-f0-9]{64})"/', $page['body'], $k);
    $secret = $k[1] ?? '';
    check('page de la fonction : clé de signature créée, aucune adresse réglée', $page['status'] === 200 && $secret !== '' && str_contains($page['body'], 'Aucune adresse réglée') && str_contains($page['body'], 'disabled'));
    check('clé de signature rangée avec les secrets (hors sauvegardes)', ($stored('ext/webhooks/secrets')['key'] ?? '') === $secret);
    $api('api/save', $post(['title' => 'Fonction active, sans adresse']));
    check('fonction active sans adresse : rien n’est envoyé', !is_file($hookDir . '/log'));
    $set = static function (array $fields) use ($c): void {
        $c->req('POST', '/gestion/x/webhooks/settings', $c->token($c->req('GET', '/gestion/x/webhooks/settings')['body']) + $fields);
    };

    // Adresses refusées : jamais ce serveur, un réseau privé ni du http.
    foreach (['http://example.org/hook', 'https://10.0.0.8/hook', 'https://192.168.1.10/hook'] as $bad) {
        $set(['url' => $bad, 'content' => '1']);
        $api('api/save', $post(['title' => 'Vers ' . $bad]));
    }
    usleep(300000); // l'envoi (ici son refus) a lieu après la réponse
    $log = $stored('ext/webhooks/log') ?: [];
    check('adresse interne ou en http : refusée, échec noté, aucun envoi', !is_file($hookDir . '/log') && count($log) === 3 && !array_filter(array_column($log, 'ok'))
        && str_contains((string) $log[0]['error'], 'https://'), json_encode($log));
    check('page : adresse refusée signalée', str_contains($c->req('GET', '/gestion/x/webhooks')['body'], 'Adresse refusée'));

    // Envoi signé à chaque événement de contenu.
    $set(['url' => $hookBase . '/hook', 'content' => '1']);
    $new = $api('api/save', $post());
    $id = (string) ($new['json']['id'] ?? $new['json']['item']['id'] ?? '');
    usleep(300000);
    $got = $received();
    $first = $got[0] ?? [];
    $body = (array) json_decode((string) ($first['body'] ?? ''), true);
    check('contenu publié : un envoi POST en JSON', count($got) === 1 && $first['method'] === 'POST' && $first['event'] === 'content.published' && str_starts_with((string) $first['type'], 'application/json')
        && ($body['event'] ?? '') === 'content.published' && ($body['data']['title'] ?? '') === 'Ouverture de l’atelier' && str_ends_with((string) ($body['data']['url'] ?? ''), '/blog/ouverture-de-l-atelier')
        && ($body['data']['summary'] ?? '') === 'L’atelier ouvre ses portes samedi.', json_encode($got));
    check('signature : HMAC-SHA256 du corps avec la clé de la fonction', hash_equals('sha256=' . hash_hmac('sha256', (string) ($first['body'] ?? ''), $secret), (string) ($first['signature'] ?? '')));
    check('envoi : ni identifiant de compte, ni e-mail de l’auteur, ni texte privé', !str_contains((string) ($first['body'] ?? ''), 'camille') && !str_contains((string) ($first['body'] ?? ''), 'Venez nombreux'));
    $saved = $stored('content/' . $id) ?: [];
    $api('api/save', ['id' => $id, 'title' => 'Ouverture de l’atelier samedi'] + $saved);
    $api('api/save', ['id' => $id, 'status' => 'draft'] + $saved);
    $api('api/save', ['id' => $id, 'status' => 'draft', 'title' => 'Brouillon retouché'] + $saved);
    $api('api/save', ['id' => $id, 'status' => 'published'] + $saved);
    $api('api/delete', ['id' => $id]);
    usleep(300000);
    check('modifié, retiré, republié, supprimé : un envoi chacun ; un brouillon modifié n’en fait aucun', array_column($received(), 'event')
        === ['content.published', 'content.updated', 'content.unpublished', 'content.published', 'content.deleted'], implode(' ', array_column($received(), 'event')));
    $draft = $api('api/save', $post(['title' => 'Jamais en ligne', 'status' => 'draft']));
    $api('api/delete', ['id' => (string) ($draft['json']['id'] ?? $draft['json']['item']['id'] ?? '')]);
    usleep(200000);
    check('brouillon créé puis supprimé : aucun envoi', count($received()) === 5);

    // Contenu programmé : annoncé à son heure seulement.
    $later = $api('api/save', $post(['title' => 'Portes ouvertes de printemps', 'date' => date('Y-m-d\TH:i', time() + 86400)]));
    $lid = (string) ($later['json']['id'] ?? $later['json']['item']['id'] ?? '');
    usleep(200000);
    $pending = $stored('ext/webhooks/pending') ?: [];
    check('contenu programmé : rien n’est envoyé, il attend son heure', count($received()) === 5 && isset($pending[$lid]) && $pending[$lid] > time(), json_encode($pending));
    $item = $stored('content/' . $lid);
    $item['date'] = time() - 60;
    file_put_contents($copy . '/data/content/' . $lid . '.php', Store::GUARD . json_encode($item));
    $index = $stored('index');
    $index[$lid]['date'] = time() - 60;
    file_put_contents($copy . '/data/index.php', Store::GUARD . json_encode($index));
    @unlink($copy . '/data/index-lite.php');
    file_put_contents($copy . '/data/ext/webhooks/pending.php', Store::GUARD . json_encode([$lid => time() - 60]));
    $c->req('GET', '/gestion/x/webhooks');
    usleep(300000);
    $due = $received();
    check('heure venue : annoncé comme publié, une seule fois', count($due) === 6 && $due[5]['event'] === 'content.published'
        && str_contains((string) $due[5]['body'], 'Portes ouvertes de printemps') && !is_file($copy . '/data/ext/webhooks/pending.php'), implode(' ', array_column($due, 'event')));

    // Messages du formulaire : seulement si la personne l'a coché.
    preg_match('/data-k="([a-f0-9]+)"/', $c->req('GET', '/contact')['body'], $ck);
    $v = client($port);
    $message = ['name' => 'Léa Martin', 'email' => 'lea@example.com', 'message' => 'Bonjour, proposez-vous des stages ?', 'k' => $ck[1] ?? ''];
    $sent = $v->req('POST', '/_eclair/contact', $message, ['Accept: application/json', 'Origin: http://127.0.0.1:' . $port]);
    usleep(200000);
    check('message reçu, famille non cochée : rien n’est envoyé', str_contains($sent['body'], '"ok":true') && count($received()) === 6, $sent['body']);
    $set(['url' => $hookBase . '/hook', 'content' => '1', 'messages' => '1']);
    $v->req('POST', '/_eclair/contact', $message, ['Accept: application/json', 'Origin: http://127.0.0.1:' . $port]);
    $v->req('POST', '/_eclair/contact', ['message' => 'Achetez https://a.example https://b.example https://c.example https://d.example'] + $message, ['Accept: application/json', 'Origin: http://127.0.0.1:' . $port]);
    usleep(300000);
    $msgs = $received();
    $mb = (array) json_decode((string) ($msgs[6]['body'] ?? ''), true);
    check('famille « messages » cochée : nom, e-mail et texte envoyés, jamais l’adresse IP ; message suspect écarté', count($msgs) === 7 && ($msgs[6]['event'] ?? '') === 'message.received'
        && ($mb['data']['email'] ?? '') === 'lea@example.com' && !isset($mb['data']['ip']) && !isset($mb['data']['suspect']), json_encode(array_column($msgs, 'event')));

    // Essai, échec du destinataire, redirection jamais suivie, nouvelle clé.
    $test = $c->req('POST', '/gestion/x/webhooks/test', $c->token($c->req('GET', '/gestion/x/webhooks')['body']));
    usleep(200000);
    check('envoi d’essai : événement « ping » reçu', ($received()[7]['event'] ?? '') === 'ping' && $test['status'] === 302);
    check('envoi d’essai sans jeton CSRF : refusé', $c->req('POST', '/gestion/x/webhooks/test', [])['status'] !== 302 || count($received()) === 8);
    $set(['url' => $hookBase . '/fail', 'content' => '1']);
    $api('api/save', $post(['title' => 'Destinataire en panne']));
    $set(['url' => $hookBase . '/redirect', 'content' => '1']);
    $api('api/save', $post(['title' => 'Destinataire qui redirige']));
    usleep(300000);
    $log = $stored('ext/webhooks/log') ?: [];
    $paths = array_column($received(), 'path');
    check('destinataire en erreur : un seul essai, échec noté avec son code', count(array_keys($paths, '/fail', true)) === 1 && ($log[count($log) - 2]['status'] ?? 0) === 500 && ($log[count($log) - 2]['ok'] ?? true) === false);
    check('redirection du destinataire : jamais suivie', !in_array('/ailleurs', $paths, true) && ($log[count($log) - 1]['status'] ?? 0) === 302 && ($log[count($log) - 1]['ok'] ?? true) === false);
    $pageNow = $c->req('GET', '/gestion/x/webhooks');
    check('page : derniers envois listés, réussis et échoués', str_contains($pageNow['body'], 'Derniers envois') && str_contains($pageNow['body'], 'Destinataire en panne') && str_contains($pageNow['body'], 'Portes ouvertes de printemps'));
    $c->req('POST', '/gestion/x/webhooks/secret', $c->token($pageNow['body']));
    check('nouvelle clé : l’ancienne ne vaut plus', preg_match('/^[a-f0-9]{64}$/', (string) ($stored('ext/webhooks/secrets')['key'] ?? '')) === 1 && ($stored('ext/webhooks/secrets')['key'] ?? '') !== $secret);
    check('journal borné à 30 envois, sans corps ni clé', count($log) <= 30 && !str_contains((string) json_encode($log), $secret) && !str_contains((string) json_encode($log), 'lea@example.com'));
    $editor = client($port);
    check('page des webhooks : réservée aux personnes connectées', $editor->req('GET', '/gestion/x/webhooks')['status'] === 302);
    $c->req('POST', '/gestion/extensions', $c->token($c->req('GET', '/gestion/extensions')['body']) + ['action' => 'deactivate', 'id' => 'webhooks', 'confirm' => '1']);
    $count = count($received());
    $api('api/save', $post(['title' => 'Fonction désactivée']));
    usleep(200000);
    check('fonction désactivée : plus aucun envoi', count($received()) === $count);
} finally {
    proc_terminate($server);
    proc_terminate($hook);
    exec('rm -rf ' . escapeshellarg($copy) . ' ' . escapeshellarg($hookDir));
}
