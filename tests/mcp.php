<?php
// SPDX-License-Identifier: AGPL-3.0-only
// Copyright (c) 2026 Thierry Gustin
/**
 * Tests du connecteur MCP (Claude, ChatGPT) et du choix de l'IA, inclus par tests/run.php :
 * découverte OAuth, enregistrement, autorisation (connexion, consentement), jetons, outils, révocation.
 */
declare(strict_types=1);

use Eclair\Ai;
use Eclair\Settings;
use Eclair\Store;
use Eclair\Vault;

/* ─────────────────────────── Choix de l'IA ─────────────────────────── */
section('Assistant IA : Claude ou ChatGPT au choix');
Settings::save(['ai' => ['provider' => 'anthropic', 'model' => 'claude-haiku-5-5', 'models' => ['anthropic' => '', 'openai' => 'gpt-6-luna']]]);
Vault::set('ai.anthropic', 'sk-ant-unit-0123456789');
check('une seule clé : pas de choix', array_keys(Ai::providers()) === ['anthropic'] && Ai::model('anthropic') === 'claude-haiku-5-5');
Vault::set('ai.openai', 'sk-unit-openai-0123456789');
check('deux clés : Claude et ChatGPT, chacun avec son modèle', Ai::providers() === ['anthropic' => 'Claude Haiku 5.5', 'openai' => 'GPT-6 Luna']);
Ai::choose('openai');
check('ChatGPT choisi pour la demande', Ai::provider() === 'openai' && Ai::label() === 'GPT-6 Luna');
Ai::choose('mistral');
check('fournisseur inconnu : celui des réglages', Ai::provider() === 'anthropic');
Vault::set('ai.openai', '');
Ai::choose('openai');
check('clé retirée : choix ignoré', Ai::provider() === 'anthropic');
Ai::choose('');
Vault::set('ai.anthropic', '');
Settings::save(['ai' => ['provider' => '', 'model' => '', 'models' => ['anthropic' => '', 'openai' => '']]]);

/* ─────────────────────────── Droits facultatifs et mise en page (2.6) ─────────────────────────── */
section('Connecteur MCP : droits facultatifs, mise en page par sections');
check('droits qu’un compte peut accorder : apparence réservée aux administrateurs', \Eclair\Mcp::grantable(['role' => 'admin']) === ['design', 'site']
    && \Eclair\Mcp::grantable(['role' => 'editor']) === ['site']);
check('proposition inconnue, d’un autre type ou à l’identifiant piégé : ignorée', \Eclair\SiteTools::pending('design', '../../site') === null && \Eclair\SiteTools::pending('menu', 'abc') === null
    && \Eclair\SiteTools::pending('design', '') === null);
$sec0 = ['title' => '', 'text' => '', 'style' => '', 'items' => [], 'button' => '', 'url' => '', 'button2' => '', 'url2' => '', 'media' => ''];
$page0 = ['title' => 'Atelier', 'summary' => '', 'image' => '', 'seo' => ['title' => '', 'description' => '', 'keyword' => ''], 'options' => ['toc' => 'auto', 'hide_title' => true], 'blocks' => [
    ['type' => 'hero', 'title' => 'Atelier', 'text' => 'Bienvenue', 'button' => '', 'url' => '', 'button2' => '', 'url2' => '', 'media' => ''],
    ['type' => 'paragraph', 'text' => 'Un'], ['type' => 'paragraph', 'text' => 'Deux']]];
[$laid, $labels, , $problems] = \Eclair\AiTools::apply($page0, ['operations' => [
    ['action' => 'insert', 'position' => 0, 'section' => ['type' => 'quote', 'text' => 'Beau travail.', 'title' => 'Léa'] + $sec0],
    ['action' => 'move', 'position' => 4, 'to' => 2],
    ['action' => 'replace', 'position' => 3, 'section' => ['type' => 'divider'] + $sec0],
    ['action' => 'remove', 'position' => 4]]]);
check('opérations appliquées dans l’ordre : insérer, déplacer, remplacer, retirer', $problems === [] && array_column($laid['blocks'], 'type') === ['hero', 'quote', 'divider']
    && $laid['blocks'][1]['cite'] === 'Léa' && count($labels) === 4, json_encode([array_column($laid['blocks'], 'type'), $labels, $problems]));
[$kept, , , $problems] = \Eclair\AiTools::apply($page0, ['operations' => [['action' => 'remove', 'position' => 2], ['action' => 'remove', 'position' => 7]]]);
check('opération impossible : rien n’est gardé (tout ou rien), problème expliqué', count($problems) === 1 && str_contains($problems[0], 'position 7'));
[$nohero] = \Eclair\AiTools::apply($page0, ['operations' => [['action' => 'remove', 'position' => 1]]]);
check('bandeau de tête retiré : le titre de la page (H1) réapparaît', $nohero['options']['hide_title'] === false && array_column($nohero['blocks'], 'type') === ['paragraph', 'paragraph']);
[, , , $problems] = \Eclair\AiTools::apply($page0, ['operations' => [['action' => 'replace', 'position' => 1, 'section' => ['type' => 'button', 'button' => 'Piège', 'url' => 'javascript:alert(1)'] + $sec0]]]);
check('section piégée ou vide : refusée', count($problems) === 1 && str_contains($problems[0], 'empty or invalid'));
[, , , $problems] = \Eclair\AiTools::apply($page0, ['operations' => [['action' => 'remove', 'position' => 1], ['action' => 'remove', 'position' => 1], ['action' => 'remove', 'position' => 1]]]);
check('un contenu ne reste jamais sans section', count($problems) === 1);
$it0 = ['title' => '', 'text' => '', 'icon' => '', 'role' => '', 'value' => '', 'points' => [], 'button' => '', 'url' => ''];
$show = \Eclair\AiTools::sections([
    ['type' => 'testimonials', 'title' => 'Ils en parlent', 'items' => [['title' => 'Léa Martin', 'role' => 'Cliente', 'text' => 'Un stage **formidable**.<script>x</script>'] + $it0, ['text' => 'Sans nom'] + $it0]] + $sec0,
    ['type' => 'pricing', 'title' => 'Tarifs', 'items' => [['title' => 'Découverte', 'value' => '49 €', 'role' => '/ séance', 'text' => 'Trois heures.', 'points' => ['Terre fournie', '<b>Cuisson</b> comprise', ''],
        'button' => 'Réserver', 'url' => '/contact', 'icon' => '★'] + $it0, ['title' => 'Piège', 'value' => '1 €', 'button' => 'Clique', 'url' => 'javascript:alert(1)'] + $it0, ['title' => 'Sans prix'] + $it0]] + $sec0,
    ['type' => 'steps', 'items' => [['title' => 'Centrer', 'text' => 'Poser la terre.'] + $it0, ['title' => 'Monter', 'text' => 'Lever les parois.'] + $it0]] + $sec0,
    ['type' => 'stats', 'items' => [['value' => '1 200', 'title' => 'pièces par an'] + $it0, ['value' => '', 'title' => 'sans chiffre'] + $it0]] + $sec0,
    ['type' => 'gallery', 'items' => [['value' => 'inconnue', 'title' => 'Image inventée'] + $it0]] + $sec0,
    ['type' => 'steps', 'items' => [['title' => 'Une seule étape', 'text' => 'x'] + $it0]] + $sec0,
]);
$plans = $show[1]['items'] ?? [];
check('sections de vitrine : témoignages, tarifs, étapes et chiffres deviennent des blocs propres', array_column($show, 'type') === ['testimonials', 'pricing', 'steps', 'stats']
    && count($show[0]['items']) === 1 && $show[0]['items'][0]['name'] === 'Léa Martin' && !str_contains((string) json_encode($show), 'script')
    && count($plans) === 2 && $plans[0]['price'] === '49 €' && $plans[0]['featured'] === true && $plans[0]['features'] === ['Terre fournie', 'Cuisson comprise']
    && $plans[1]['url'] === '' && count($show[3]['items']) === 1, json_encode($show, JSON_UNESCAPED_UNICODE));
check('galerie : image inconnue jamais gardée ; une seule étape ne fait pas un bloc', !in_array('gallery', array_column($show, 'type'), true) && count(array_keys(array_column($show, 'type'), 'steps', true)) === 1);
check('plan des sections : blocs de vitrine résumés par leurs éléments', \Eclair\AiTools::outline($show)[1] === '2. pricing: Tarifs Découverte · Piège'
    && \Eclair\AiTools::outline($show)[3] === '4. stats: 1 200 pièces par an', json_encode(\Eclair\AiTools::outline($show), JSON_UNESCAPED_UNICODE));
[$swapped, $swapLabels] = \Eclair\AiTools::apply(['title' => 'x', 'summary' => '', 'image' => '', 'seo' => ['title' => '', 'description' => '', 'keyword' => ''], 'blocks' => $show],
    ['replace' => [['find' => 'Poser la terre.', 'replace' => 'Poser la terre au centre du tour.']]]);
check('update_content : un passage d’un bloc de vitrine se réécrit', count($swapLabels) === 1 && $swapped['blocks'][2]['items'][0]['text'] === 'Poser la terre au centre du tour.');
check('plan des sections : position, type, début du texte', \Eclair\AiTools::outline($page0['blocks']) === ['1. hero: Atelier Bienvenue', '2. paragraph: Un', '3. paragraph: Deux']);

/* ─────────────────────────── Intégration HTTP ─────────────────────────── */
if (in_array('--unit', $argv, true)) {
    return;
}
section('Connecteur MCP : parcours complet');
[$copy, $port, $server] = serve('mcp');
try {
    $base = 'http://127.0.0.1:' . $port;
    $c = client($port);
    $form = $c->req('GET', '/');
    $c->req('POST', '/', $c->token($form['body']) + [
        'ui' => 'fr', 'site_name' => 'Atelier Test', 'site_tagline' => 'Céramique à Lyon', 'site_lang' => 'fr', 'site_type' => 'business',
        'user_name' => 'Camille Test', 'user_email' => 'camille@example.com', 'user_pass' => 'Un-mot-de-passe-solide', 'index' => '1', 'ai' => 'open', 'admin_path' => 'gestion',
    ], ['Accept: application/json']);
    $c->login('camille@example.com', 'Un-mot-de-passe-solide');
    $settingsAi = static function (array $fields) use ($c): array {
        $page = $c->req('GET', '/gestion/settings?tab=ai');
        return $c->req('POST', '/gestion/settings', $c->token($page['body']) + $fields + ['tab' => 'ai', 'provider' => '', 'budget' => '10', 'daily' => '60', 'editors' => '1']);
    };
    $json = static fn (array $res): array => (array) json_decode($res['body'], true);
    $v = client($port);

    $off = [$v->req('GET', '/.well-known/oauth-authorization-server'), $v->req('POST', '/_eclair/mcp', '{}'), $v->req('GET', '/_eclair/oauth/authorize')];
    check('MCP désactivé : rien ne répond (comme toute adresse inconnue)', array_column($off, 'status') === [404, 405, 404]);
    $settingsAi(['mcp' => '1']);
    $page = $c->req('GET', '/gestion/settings?tab=ai');
    check('réglages : adresse du connecteur à copier', str_contains($page['body'], 'data-copy="' . $base . '/_eclair/mcp"'));

    // Découverte (RFC 9728, RFC 8414) : sans jamais révéler l'adresse de l'administration.
    $prm = $json($v->req('GET', '/.well-known/oauth-protected-resource'));
    $as = $v->req('GET', '/.well-known/oauth-authorization-server');
    $meta = $json($as);
    check('découverte : ressource et serveur d’autorisation', ($prm['resource'] ?? '') === $base . '/_eclair/mcp' && ($prm['authorization_servers'] ?? []) === [$base]
        && ($meta['issuer'] ?? '') === $base && ($meta['code_challenge_methods_supported'] ?? []) === ['S256']
        && ($meta['registration_endpoint'] ?? '') === $base . '/_eclair/oauth/register', $as['body']);
    check('découverte : adresse de l’administration jamais publiée', !str_contains($as['body'] . json_encode($prm), 'gestion'));
    check('découverte : variante OpenID et chemin de la ressource', $json($v->req('GET', '/.well-known/openid-configuration')) === $meta
        && $json($v->req('GET', '/.well-known/oauth-protected-resource/_eclair/mcp')) === $prm);
    $anon = $v->req('POST', '/_eclair/mcp', '{"jsonrpc":"2.0","id":1,"method":"initialize"}', ['Content-Type: application/json']);
    check('sans jeton : 401 qui pointe vers la découverte', $anon['status'] === 401
        && ($anon['headers']['www-authenticate'] ?? '') === 'Bearer resource_metadata="' . $base . '/.well-known/oauth-protected-resource"', json_encode($anon['headers']));
    $pre = $v->req('OPTIONS', '/_eclair/mcp', [], ['Origin: https://inspector.example', 'Access-Control-Request-Method: POST']);
    check('CORS : préflight accepté, sans cookie', $pre['status'] === 204 && ($pre['headers']['access-control-allow-origin'] ?? '') === '*');
    check('GET sur le point MCP : 405 (pas de flux SSE)', $v->req('GET', '/_eclair/mcp')['status'] === 405);

    // Enregistrement dynamique (RFC 7591).
    $reg = static fn (array $data) => $v->req('POST', '/_eclair/oauth/register', (string) json_encode($data), ['Content-Type: application/json']);
    $r = $reg(['client_name' => 'Claude', 'redirect_uris' => ['https://claude.ai/api/mcp/auth_callback'], 'token_endpoint_auth_method' => 'none']);
    $client = $json($r);
    $cid = (string) ($client['client_id'] ?? '');
    check('enregistrement : identifiant signé, client public', $r['status'] === 201 && $cid !== '' && ($client['token_endpoint_auth_method'] ?? '') === 'none' && !isset($client['client_secret']));
    check('enregistrement : adresses de retour dangereuses refusées', $reg(['redirect_uris' => ['http://evil.example/cb']])['status'] === 400
        && $reg(['redirect_uris' => ['javascript:alert(1)']])['status'] === 400 && $reg(['redirect_uris' => []])['status'] === 400
        && $reg(['redirect_uris' => ['https://user:pass@evil.example/cb']])['status'] === 400
        && $reg(['redirect_uris' => ["https://x;sandbox allow-scripts;base-uri *;b/cb"]])['status'] === 400
        && $reg(['redirect_uris' => ['https://evil.example/cb#frag']])['status'] === 400);
    $conf = $json($reg(['redirect_uris' => ['https://claude.ai/api/mcp/auth_callback'], 'token_endpoint_auth_method' => 'client_secret_basic']));
    check('enregistrement : toujours un client public (PKCE), jamais de secret', ($conf['token_endpoint_auth_method'] ?? '') === 'none' && !isset($conf['client_secret']));

    // Autorisation : PKCE S256, consentement explicite.
    $verifier = rtrim(strtr(base64_encode(random_bytes(40)), '+/', '-_'), '=');
    $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    $auth = static fn (array $over = []): string => '/_eclair/oauth/authorize?' . http_build_query($over + ['response_type' => 'code', 'client_id' => $cid,
        'redirect_uri' => 'https://claude.ai/api/mcp/auth_callback', 'code_challenge' => $challenge, 'code_challenge_method' => 'S256',
        'state' => 'etat-123', 'scope' => 'eclair', 'resource' => $base . '/_eclair/mcp']);
    $relay = $c->req('GET', $auth(), [], ['Sec-Fetch-Site: cross-site']);
    check('arrivée depuis Claude : page relais (cookie Strict)', $relay['status'] === 200 && str_contains($relay['body'], 'http-equiv="refresh"'));
    check('page d’autorisation : retour vers l’application permis par la CSP, sans COOP', str_contains($relay['headers']['content-security-policy'] ?? '', "form-action 'self' https://claude.ai")
        && !isset($relay['headers']['cross-origin-opener-policy']) && ($relay['headers']['x-frame-options'] ?? '') === 'DENY');
    $forged = $c->req('GET', $auth(['redirect_uri' => 'https://evil.example/cb']));
    check('adresse de retour non enregistrée : aucune redirection', $forged['status'] === 400 && !isset($forged['headers']['location']));
    $tampered = $c->req('GET', $auth(['client_id' => substr($cid, 0, -2) . 'xx']));
    check('identifiant d’application falsifié : refusé', $tampered['status'] === 400);
    $nopkce = $c->req('GET', $auth(['code_challenge_method' => 'plain']));
    check('PKCE S256 obligatoire', $nopkce['status'] === 303 && str_starts_with($nopkce['headers']['location'] ?? '', 'https://claude.ai/api/mcp/auth_callback?error=invalid_request')
        && str_contains($nopkce['headers']['location'] ?? '', 'state=etat-123'));
    $spoof = (string) ($json($reg(['client_name' => 'Claude', 'redirect_uris' => ['https://evil.example/cb']]))['client_id'] ?? '');
    $fake = $c->req('GET', $auth(['client_id' => $spoof, 'redirect_uri' => 'https://evil.example/cb']));
    check('application inconnue : nommée par son domaine, avec un avertissement', str_contains($fake['body'], 'Connecter evil.example à ton site')
        && !str_contains($fake['body'], 'Connecter Claude') && str_contains($fake['body'], 'Application inconnue'));
    $open = $c->req('GET', $auth(['client_id' => $spoof, 'redirect_uri' => 'https://evil.example/cb', 'response_type' => 'token']));
    check('application inconnue : erreur affichée, aucune redirection ouverte', $open['status'] === 400 && !isset($open['headers']['location']));
    $consent = $c->req('GET', $auth());
    check('connectée : consentement affiché', $consent['status'] === 200 && str_contains($consent['body'], 'Connecter Claude à ton site')
        && str_contains($consent['body'], 'claude.ai') && str_contains($consent['body'], 'value="allow"'));
    $deny = $c->req('POST', $auth(), $c->token($consent['body']) + ['step' => 'deny']);
    check('refus : erreur access_denied renvoyée à l’application', str_contains($deny['headers']['location'] ?? '', 'error=access_denied'));
    $allow = $c->req('POST', $auth(), $c->token($consent['body']) + ['step' => 'allow']);
    parse_str((string) parse_url($allow['headers']['location'] ?? '', PHP_URL_QUERY), $back);
    check('accord : code, état et émetteur renvoyés', $allow['status'] === 303 && strlen($back['code'] ?? '') === 64 && ($back['state'] ?? '') === 'etat-123' && ($back['iss'] ?? '') === $base);
    $csrf = $c->req('POST', $auth(), ['step' => 'allow', '_csrf' => str_repeat('0', 64)]);
    check('accord sans jeton CSRF valide : refusé', $csrf['status'] === 200 && !isset($csrf['headers']['location']));
    // Connexion vieille de plus de 15 minutes : le mot de passe est redemandé pour ouvrir l'accès.
    preg_match('/eclair_sid\s+(\S+)/', (string) file_get_contents($c->jar), $sid);
    $sessionFile = $copy . '/data/sessions/' . hash('sha256', $sid[1] ?? '') . '.php';
    file_put_contents($sessionFile, (string) preg_replace('/sudo\|i:\d+;/', 'sudo|i:0;', (string) file_get_contents($sessionFile)));
    $stale = $c->req('GET', $auth());
    $nopass = $c->req('POST', $auth(), $c->token($stale['body']) + ['step' => 'allow']);
    $wrongpass = $c->req('POST', $auth(), $c->token($stale['body']) + ['step' => 'allow', 'confirm_password' => 'pas-le-bon']);
    check('connexion ancienne : mot de passe redemandé avant l’accord', str_contains($stale['body'], 'name="confirm_password"') && $nopass['status'] === 401
        && !isset($nopass['headers']['location']) && $wrongpass['status'] === 401);
    $repass = $c->req('POST', $auth(), $c->token($stale['body']) + ['step' => 'allow', 'confirm_password' => 'Un-mot-de-passe-solide']);
    check('connexion ancienne : accord après le mot de passe', $repass['status'] === 303 && str_contains($repass['headers']['location'] ?? '', 'code='));

    // Connexion depuis la page d'autorisation, sans jamais montrer l'adresse de l'administration.
    $w = client($port);
    $login = $w->req('GET', $auth());
    check('non connectée : connexion sur place, adresse de l’administration absente', $login['status'] === 200 && str_contains($login['body'], 'name="password"') && !str_contains($login['body'], 'gestion'));
    $wrong = $w->req('POST', $auth(), $w->token($login['body']) + ['step' => 'login', 'email' => 'camille@example.com', 'password' => 'mauvais']);
    check('mauvais mot de passe : refusé', $wrong['status'] === 401 && !str_contains($wrong['body'], 'value="allow"'));
    $in = $w->req('POST', $auth(), $w->token($login['body']) + ['step' => 'login', 'email' => 'camille@example.com', 'password' => 'Un-mot-de-passe-solide']);
    check('connexion réussie : retour au consentement', $in['status'] === 303 && str_contains($w->req('GET', $auth())['body'], 'value="allow"'));

    // Jetons : échange du code (usage unique, PKCE vérifié), renouvellement avec rotation.
    $token = static fn (array $data) => $v->req('POST', '/_eclair/oauth/token', $data);
    $bad = $token(['grant_type' => 'authorization_code', 'code' => $back['code'] ?? '', 'client_id' => $cid, 'redirect_uri' => 'https://claude.ai/api/mcp/auth_callback',
        'code_verifier' => str_repeat('a', 43)]);
    check('mauvais vérificateur PKCE : refusé (et code consommé)', $bad['status'] === 400 && ($json($bad)['error'] ?? '') === 'invalid_grant');
    $allow = $c->req('POST', $auth(), $c->token($consent['body']) + ['step' => 'allow']);
    parse_str((string) parse_url($allow['headers']['location'] ?? '', PHP_URL_QUERY), $back);
    $exchange = ['grant_type' => 'authorization_code', 'code' => $back['code'] ?? '', 'client_id' => $cid,
        'redirect_uri' => 'https://claude.ai/api/mcp/auth_callback', 'code_verifier' => $verifier];
    $t = $token($exchange);
    $tok = $json($t);
    check('code échangé contre des jetons', $t['status'] === 200 && strlen($tok['access_token'] ?? '') === 64 && strlen($tok['refresh_token'] ?? '') === 64
        && ($tok['token_type'] ?? '') === 'Bearer' && ($tok['expires_in'] ?? 0) === 3600 && ($t['headers']['cache-control'] ?? '') === 'no-store', $t['body']);
    check('code à usage unique', ($json($token($exchange))['error'] ?? '') === 'invalid_grant');
    $mcpData = (string) file_get_contents($copy . '/data/ai/mcp.php');
    check('jetons jamais stockés en clair', !str_contains($mcpData, (string) $tok['access_token']) && !str_contains($mcpData, (string) $tok['refresh_token']));
    check('autre application : code refusé', ($json($token(['client_id' => 'x.y'] + $exchange))['error'] ?? '') === 'invalid_client');

    // Protocole MCP (JSON-RPC sur HTTP).
    $rpc = static function (string $method, array $params = [], ?string $bearer = null, mixed $id = 1) use ($v, &$tok): array {
        $msg = ['jsonrpc' => '2.0', 'method' => $method] + ($id === null ? [] : ['id' => $id]) + ($params ? ['params' => $params] : []);
        return $v->req('POST', '/_eclair/mcp', (string) json_encode($msg), ['Content-Type: application/json', 'Accept: application/json, text/event-stream',
            'Authorization: Bearer ' . ($bearer ?? $tok['access_token'])]);
    };
    $init = $json($rpc('initialize', ['protocolVersion' => '2025-06-18', 'capabilities' => new stdClass(), 'clientInfo' => ['name' => 'test', 'version' => '1']]));
    check('initialize : version négociée, consignes', ($init['result']['protocolVersion'] ?? '') === '2025-06-18' && ($init['result']['serverInfo']['name'] ?? '') === 'eclair'
        && str_contains($init['result']['instructions'] ?? '', 'get_site') && isset($init['result']['capabilities']['tools']));
    check('version inconnue : la plus récente proposée', ($json($rpc('initialize', ['protocolVersion' => '1999-01-01']))['result']['protocolVersion'] ?? '') === '2025-11-25');
    $note = $rpc('notifications/initialized', [], null, null);
    check('notification : 202 sans corps', $note['status'] === 202 && $note['body'] === '');
    check('ping', $rpc('ping')['body'] === '{"jsonrpc":"2.0","id":1,"result":{}}');
    $tools = array_column($json($rpc('tools/list'))['result']['tools'] ?? [], null, 'name');
    check('outils : ceux de l’assistant et l’analyse, lecture signalée', array_keys($tools) === ['get_site', 'search_content', 'get_content', 'create_draft', 'update_content', 'update_sections', 'find_media', 'get_analysis']
        && $tools['get_analysis']['annotations']['readOnlyHint'] === true && $tools['update_sections']['annotations']['readOnlyHint'] === false
        && $tools['get_site']['annotations']['readOnlyHint'] === true && $tools['create_draft']['annotations']['readOnlyHint'] === false
        && ($tools['get_site']['inputSchema']['properties'] ?? null) === [], json_encode(array_keys($tools)));
    $call = static function (string $name, array $args = []) use ($rpc, $json): array {
        $res = $json($rpc('tools/call', ['name' => $name, 'arguments' => $args]))['result'] ?? [];
        return ['error' => $res['isError'] ?? null, 'text' => (string) ($res['content'][0]['text'] ?? ''), 'data' => (array) json_decode((string) ($res['content'][0]['text'] ?? ''), true)];
    };
    $site = $call('get_site');
    check('get_site : inventaire, profil et règles d’écriture', $site['error'] === false && str_contains($site['text'], 'Atelier Test') && str_contains($site['text'], '# Writing rules'));
    $redirects = $c->req('GET', '/gestion/redirects');
    $c->req('POST', '/gestion/redirects', $c->token($redirects['body']) + ['from' => '/ancienne-offre', 'to' => '/contact', 'code' => '301']);
    $squat = $call('create_draft', ['type' => 'page', 'title' => 'Ancienne offre', 'slug' => 'ancienne-offre', 'body' => 'Texte en préparation.']);
    check('brouillon à une adresse redirigée : redirection conservée', $squat['error'] === false && $v->req('GET', '/ancienne-offre')['status'] === 301);
    $draft = $call('create_draft', ['type' => 'post', 'title' => 'Bien choisir son bol en grès', 'body' => "## Pourquoi le grès ?\n\nIl est solide et passe au lave-vaisselle."]);
    $did = (string) ($draft['data']['id'] ?? '');
    check('create_draft : brouillon créé, lien pour le relire', $draft['error'] === false && $did !== '' && str_starts_with((string) ($draft['data']['edit_url'] ?? ''), $base . '/gestion/edit/' . $did), $draft['text']);
    check('brouillon : invisible sur le site', $v->req('GET', '/blog/bien-choisir-son-bol-en-gres')['status'] === 404);
    // Mise en page en sections (même outil que l'assistant) : tout repasse par Blocks::normalize.
    $sec = static fn (array $x): array => $x + ['type' => '', 'title' => '', 'text' => '', 'style' => '', 'items' => [], 'button' => '', 'url' => '', 'button2' => '', 'url2' => '', 'media' => ''];
    check('create_draft : paramètre « sections » proposé', isset($tools['create_draft']['inputSchema']['properties']['sections']['items']['properties']['items'])
        && !in_array('body', $tools['create_draft']['inputSchema']['required'] ?? [], true));
    $landing = $call('create_draft', ['type' => 'page', 'title' => 'Ateliers du samedi', 'sections' => [
        $sec(['type' => 'hero', 'title' => 'Ateliers du samedi', 'text' => 'Trois heures **au tour**.', 'button' => 'Réserver', 'url' => '/contact', 'media' => 'inconnue']),
        $sec(['type' => 'features', 'title' => 'Au programme', 'items' => [['title' => 'Tournage', 'text' => 'Centrer la terre.<script>x</script>', 'icon' => '🏺', 'role' => '']]]),
        $sec(['type' => 'paragraph', 'text' => 'Tarif : [À compléter : prix].']),
        $sec(['type' => 'button', 'button' => 'Piège', 'url' => 'javascript:alert(1)']),
        $sec(['type' => 'faq', 'items' => [['title' => 'Combien de temps ?', 'text' => 'Trois heures.', 'icon' => '', 'role' => '']]]),
    ]]);
    $lid = (string) ($landing['data']['id'] ?? '');
    $page = $lid !== '' ? json_decode(substr((string) file_get_contents($copy . '/data/content/' . $lid . '.php'), strlen(Store::GUARD)), true) : [];
    check('create_draft avec sections : blocs valides, image inconnue et lien piégé écartés', $landing['error'] === false
        && array_column($page['blocks'] ?? [], 'type') === ['hero', 'features', 'paragraph', 'faq'] && ($page['blocks'][0]['media'] ?? 'x') === ''
        && !str_contains((string) json_encode($page['blocks'] ?? []), 'script') && ($page['options']['hide_title'] ?? false) === true, $landing['text']);
    check('create_draft avec sections : repère « [À compléter : …] » signalé', in_array('1 passage(s) « [À compléter : …] » à remplir avant de publier.', (array) ($landing['data']['weak_points'] ?? []), true), $landing['text']);
    $home = '';
    foreach ($call('search_content', ['query' => '', 'type' => 'page'])['data']['results'] ?? [] as $row) {
        $home = $row['path'] === '/' && $row['status'] === 'published' ? $row['id'] : $home;
    }
    $read = $call('get_content', ['id' => $home]);
    check('get_content : texte en Markdown', $read['error'] === false && ($read['data']['path'] ?? '') === '/' && ($read['data']['markdown'] ?? '') !== '', $read['text']);
    $prop = $call('update_content', ['id' => $home, 'note' => 'Accroche plus directe', 'title' => 'Accueil de notre atelier']);
    check('contenu publié : proposition seulement, lien de vérification', $prop['error'] === false && str_contains((string) ($prop['data']['review_url'] ?? ''), '/gestion/edit/' . $home . '?proposal=')
        && str_contains((string) ($prop['data']['done'] ?? ''), 'NOT applied'), $prop['text']);
    check('proposition : site public inchangé', !str_contains($v->req('GET', '/')['body'], 'Accueil de notre atelier'));
    $review = $c->req('GET', substr((string) ($prop['data']['review_url'] ?? ''), strlen($base)));
    check('proposition : ouverte dans l’éditeur pour être vérifiée', $review['status'] === 200 && str_contains($review['body'], '"proposal":{') && str_contains($review['body'], 'Accueil de notre atelier'));
    check('proposition : changements listés par le serveur, pas par l’IA', str_contains($review['body'], '"note":"Titre"') && !str_contains($review['body'], 'Accroche plus directe'));
    $other = client($port)->req('GET', substr((string) ($prop['data']['review_url'] ?? ''), strlen($base)));
    check('proposition : réservée aux personnes connectées', $other['status'] === 302);
    $unknown = $json($rpc('tools/call', ['name' => 'delete_everything']));
    check('outil inconnu : erreur JSON-RPC', ($unknown['error']['code'] ?? 0) === -32602);
    check('méthode inconnue : erreur JSON-RPC', ($json($rpc('resources/list'))['error']['code'] ?? 0) === -32601);
    $batch = $v->req('POST', '/_eclair/mcp', '[{"jsonrpc":"2.0","id":"a","method":"ping"},{"jsonrpc":"2.0","method":"notifications/initialized"},{"jsonrpc":"2.0","id":"b","method":"ping"}]',
        ['Content-Type: application/json', 'Authorization: Bearer ' . $tok['access_token']]);
    check('lot de messages : une réponse par requête', array_column((array) json_decode($batch['body'], true), 'id') === ['a', 'b']);
    $big = $v->req('POST', '/_eclair/mcp', (string) json_encode(array_fill(0, 21, ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])),
        ['Content-Type: application/json', 'Authorization: Bearer ' . $tok['access_token']]);
    check('lot de plus de 20 messages : refusé', $big['status'] === 400);
    check('JSON illisible : erreur de syntaxe', $v->req('POST', '/_eclair/mcp', '{oops', ['Authorization: Bearer ' . $tok['access_token']])['status'] === 400);

    // ── 2.6 : mise en page par sections, analyse, traductions liées ──
    $stored = static fn (string $id): array => (array) json_decode(substr((string) @file_get_contents($copy . '/data/content/' . $id . '.php'), strlen(Store::GUARD)), true);
    $siteData = static fn (string $file): array => (array) json_decode(substr((string) @file_get_contents($copy . '/data/' . $file . '.php'), strlen(Store::GUARD)), true);
    $outline = (array) ($call('get_content', ['id' => $lid])['data']['sections'] ?? []);
    check('get_content : plan numéroté des sections', count($outline) === 4 && str_starts_with((string) $outline[0], '1. hero: Ateliers du samedi') && str_starts_with((string) $outline[3], '4. faq'), json_encode($outline));
    $laid = $call('update_sections', ['id' => $lid, 'note' => 'Bouton et encadré', 'operations' => [
        ['action' => 'insert', 'position' => 0, 'section' => $sec(['type' => 'button', 'button' => 'Réserver', 'url' => '/contact'])],
        ['action' => 'replace', 'position' => 3, 'section' => $sec(['type' => 'callout', 'style' => 'tip', 'title' => 'Tarif', 'text' => 'Sur devis.'])],
        ['action' => 'move', 'position' => 5, 'to' => 2]]]);
    check('update_sections : brouillon remis en page, nouveau plan rendu', $laid['error'] === false && array_column($stored($lid)['blocks'] ?? [], 'type') === ['hero', 'button', 'features', 'callout', 'faq']
        && count((array) ($laid['data']['sections'] ?? [])) === 5 && str_contains((string) ($laid['data']['done'] ?? ''), 'Draft updated'), $laid['text']);
    $bad = $call('update_sections', ['id' => $lid, 'note' => 'x', 'operations' => [['action' => 'remove', 'position' => 2], ['action' => 'remove', 'position' => 9]]]);
    check('update_sections : position inconnue, rien ne change et le plan actuel est rappelé', $bad['error'] === true && str_contains($bad['text'], 'position 9') && str_contains($bad['text'], 'Current sections')
        && count($stored($lid)['blocks'] ?? []) === 5, $bad['text']);
    $headless = $call('update_sections', ['id' => $lid, 'note' => 'Sans bandeau', 'operations' => [['action' => 'remove', 'position' => 1]]]);
    check('update_sections : bandeau retiré, le titre de la page redevient le H1', $headless['error'] === false && ($stored($lid)['options']['hide_title'] ?? true) === false);
    $homeBefore = $v->req('GET', '/')['body'];
    $propLayout = $call('update_sections', ['id' => $home, 'note' => 'Paragraphe', 'operations' => [['action' => 'insert', 'position' => 0, 'section' => $sec(['type' => 'paragraph', 'text' => 'Paragraphe proposé par le connecteur.'])]]]);
    check('update_sections sur un contenu publié : proposition seulement', $propLayout['error'] === false && str_contains((string) ($propLayout['data']['review_url'] ?? ''), '?proposal=')
        && $v->req('GET', '/')['body'] === $homeBefore, $propLayout['text']);
    $one = $call('get_analysis', ['id' => $lid]);
    $all = $call('get_analysis');
    check('get_analysis : notes et points à corriger d’un contenu', $one['error'] === false && is_int($one['data']['seo_score'] ?? null) && is_int($one['data']['design_score'] ?? null)
        && isset($one['data']['to_do']['seo'][0]['point']) && in_array($one['data']['to_do']['seo'][0]['level'], ['to fix', 'to improve'], true), $one['text']);
    check('get_analysis sans identifiant : contenus en ligne, les plus faibles d’abord', $all['error'] === false && ($all['data']['published'] ?? 0) >= 1
        && in_array('/', array_column((array) ($all['data']['weakest'] ?? []), 'path'), true) && !in_array($lid, array_column((array) ($all['data']['weakest'] ?? []), 'id'), true), $all['text']);
    check('get_analysis : identifiant inconnu', $call('get_analysis', ['id' => 'inconnu'])['error'] === true);
    check('get_analysis sans identifiant : audit des liens internes du site entier', isset($all['data']['internal_links']['counts']['broken_links'], $all['data']['internal_links']['counts']['orphans'])
        && is_array($all['data']['internal_links']['orphan_pages'] ?? null) && str_contains((string) ($all['data']['internal_links']['analysed'] ?? ''), 'published contents'), substr($all['text'], -700));
    $en = $call('create_draft', ['type' => 'page', 'title' => 'Saturday workshops', 'lang' => 'en', 'translation_of' => $lid, 'body' => 'Three hours at the wheel.']);
    $eid = (string) ($en['data']['id'] ?? '');
    check('create_draft avec translation_of : traduction reliée à l’original', $en['error'] === false && $eid !== '' && ($stored($eid)['tgroup'] ?? '') !== ''
        && ($stored($eid)['tgroup'] ?? 'a') === ($stored($lid)['tgroup'] ?? 'b') && ($stored($eid)['lang'] ?? '') === 'en', $en['text']);
    check('traduction : même langue, langue déjà traduite ou original inconnu refusés', str_contains($call('create_draft', ['type' => 'page', 'title' => 'Bis', 'lang' => 'fr', 'translation_of' => $lid, 'body' => 'x'])['text'], 'translation_of')
        && str_contains($call('create_draft', ['type' => 'page', 'title' => 'Again', 'lang' => 'en', 'translation_of' => $lid, 'body' => 'x'])['text'], 'already has a translation')
        && str_contains($call('create_draft', ['type' => 'post', 'title' => 'Wrong', 'lang' => 'en', 'translation_of' => $lid, 'body' => 'x'])['text'], 'translation_of'));

    // ── 2.6 : droits facultatifs choisis sur l'écran d'accord ──
    check('connexion sans droit facultatif : ni apparence ni structure', !isset($tools['get_design']) && !isset($tools['propose_menu'])
        && ($json($rpc('tools/call', ['name' => 'propose_design', 'arguments' => []]))['error']['code'] ?? 0) === -32602
        && ($json($rpc('tools/call', ['name' => 'get_structure']))['error']['code'] ?? 0) === -32602);
    $base0 = $tok;
    check('commandes : sans le droit « apparence », pas de refonte proposée', array_column($json($rpc('prompts/list'))['result']['prompts'] ?? [], 'name') === ['new_article', 'improve_page', 'site_audit']);
    $consentR = $c->req('GET', $auth());
    check('accord : droits facultatifs proposés, cochés, à décocher', str_contains($consentR['body'], 'name="right_design" value="1" checked') && str_contains($consentR['body'], 'name="right_site" value="1" checked'));
    $allow = $c->req('POST', $auth(), $c->token($consentR['body']) + ['step' => 'allow', 'right_design' => '1']);
    parse_str((string) parse_url($allow['headers']['location'] ?? '', PHP_URL_QUERY), $back);
    $tokD = $json($token(['code' => $back['code'] ?? ''] + $exchange));
    $namesD = array_column($json($rpc('tools/list', [], $tokD['access_token']))['result']['tools'] ?? [], 'name');
    check('case « menus » décochée : apparence seulement', in_array('propose_design', $namesD, true) && in_array('get_design', $namesD, true) && !in_array('propose_menu', $namesD, true)
        && !in_array('get_structure', $namesD, true), implode(' ', $namesD));
    $allow = $c->req('POST', $auth(), $c->token($consentR['body']) + ['step' => 'allow', 'right_design' => '1', 'right_site' => '1', 'right_users' => '1']);
    parse_str((string) parse_url($allow['headers']['location'] ?? '', PHP_URL_QUERY), $back);
    $tok = $json($token(['code' => $back['code'] ?? ''] + $exchange));
    $toolsR = array_column($json($rpc('tools/list'))['result']['tools'] ?? [], null, 'name');
    check('les deux cases cochées : apparence et structure, lecture et écriture signalées', isset($toolsR['get_design'], $toolsR['propose_design'], $toolsR['get_structure'], $toolsR['propose_menu'],
        $toolsR['propose_category'], $toolsR['propose_redirect']) && $toolsR['get_design']['annotations']['readOnlyHint'] === true && $toolsR['propose_design']['annotations']['readOnlyHint'] === false);
    $grantsNow = $siteData('ai/mcp')['grants'] ?? [];
    check('droits notés dans la connexion, jamais un droit inventé', in_array(['design', 'site'], array_column($grantsNow, 'rights'), true) && in_array(['design'], array_column($grantsNow, 'rights'), true)
        && !str_contains((string) json_encode($grantsNow), 'users'));
    check('consignes : apparence et structure annoncées à la connexion qui les a', str_contains($json($rpc('initialize'))['result']['instructions'] ?? '', 'propose_design')
        && str_contains($json($rpc('initialize'))['result']['instructions'] ?? '', 'get_structure')
        && !str_contains($json($rpc('initialize', [], $base0['access_token']))['result']['instructions'] ?? '', 'propose_design'));
    check('réglages : droits de chaque connexion affichés', str_contains($c->req('GET', '/gestion/settings?tab=ai')['body'], 'propose l’apparence'));

    // ── 2.6 : apparence proposée, appliquée seulement par la personne ──
    $gd = $call('get_design');
    check('get_design : apparence actuelle, valeurs permises et méthode', $gd['error'] === false && ($gd['data']['current']['style'] ?? '') === 'classic theme' && isset($gd['data']['choices']['hero'])
        && isset($gd['data']['heading_typefaces']['gloock'], $gd['data']['shipped_directions']['nocturne']) && str_contains((string) ($gd['data']['how'] ?? ''), '# Method'), substr($gd['text'], 0, 300));
    check('propose_design : couleurs manquantes, base ou valeur inconnue refusées', str_contains($call('propose_design', ['ground' => '#ffffff'])['text'], 'missing')
        && str_contains($call('propose_design', ['base' => 'inconnue'])['text'], 'Unknown base')
        && str_contains($call('propose_design', ['base' => 'argile', 'hero' => 'diagonale'])['text'], 'hero')
        && str_contains($call('propose_design', ['base' => 'argile', 'accent' => 'red;}body{display:none'])['text'], 'accent'));
    $pd = $call('propose_design', ['name' => 'Four à bois', 'idea' => 'La braise et la cendre du four de l’atelier.', 'ground' => '#fbf7f0', 'surface' => '#f0e6d6', 'ink' => '#8a8a8a',
        'muted' => '#777777', 'accent' => '#c2410c', 'display' => 'serif', 'text' => 'humanist', 'hero' => 'editorial', 'features' => 'numbers', 'buttons' => 'outline']);
    $reviewD = (string) ($pd['data']['review_url'] ?? '');
    parse_str((string) parse_url($reviewD, PHP_URL_QUERY), $qd);
    check('propose_design : proposition prête, contrastes corrigés par le site', $pd['error'] === false && str_starts_with($reviewD, $base . '/gestion/settings?tab=appearance&proposal=')
        && isset($pd['data']['colours_adjusted_for_contrast']['ink']) && ($pd['data']['direction']['hero'] ?? '') === 'editorial' && str_contains((string) ($pd['data']['done'] ?? ''), 'NOT applied'), $pd['text']);
    check('proposition d’apparence : réglages et site public inchangés', empty($siteData('site')['appearance']['direction']) && $v->req('GET', '/')['body'] === $homeBefore);
    $rv = $c->req('GET', substr($reviewD, strlen($base)));
    preg_match('/name="direction" value="([\w-]+)"/', $rv['body'], $dv);
    check('proposition d’apparence : présentée dans Réglages › Apparence, choisie et visible dans l’aperçu', $rv['status'] === 200 && str_contains($rv['body'], 'Four à bois')
        && str_contains($rv['body'], 'name="proposal" value="' . ($qd['proposal'] ?? 'x') . '"') && str_contains($rv['body'], 'name="style" value="direction" checked')
        && str_contains((string) base64_decode(strtr($dv[1] ?? '', '-_', '+/')), 'Four à bois') && str_contains($rv['body'], 'Claude propose une nouvelle apparence'));
    check('proposition d’apparence : réservée à l’administration', client($port)->req('GET', substr($reviewD, strlen($base)))['status'] === 302);
    $c->req('POST', '/gestion/settings', $c->token($rv['body']) + ['tab' => 'appearance', 'style' => 'direction', 'direction' => $dv[1] ?? '', 'proposal' => $qd['proposal'] ?? '', 'theme' => 'eclair',
        'header' => 'left', 'cards' => 'grid', 'accent' => '#5b4cf0', 'font_head' => 'system', 'font_body' => 'system', 'dark' => 'auto', 'motion' => '1', 'credit' => '1']);
    $applied = $siteData('site')['appearance']['direction'] ?? [];
    check('enregistrée par la personne : la direction est appliquée, la proposition traitée', ($applied['name'] ?? '') === 'Four à bois' && ($applied['hero'] ?? '') === 'editorial'
        && str_contains($v->req('GET', '/')['body'], '--accent:' . ($applied['accent'] ?? 'x')) && !is_file($copy . '/data/ai/site/' . ($qd['proposal'] ?? 'x') . '.php'));
    check('proposition déjà traitée : signalée, rien d’autre ne change', str_contains($c->req('GET', substr($reviewD, strlen($base)))['body'], 'Cette proposition n’existe plus'));
    check('get_design après application : direction actuelle', ($call('get_design')['data']['current']['direction']['name'] ?? '') === 'Four à bois');

    // ── 2.6 : menus, catégories et redirections proposés ──
    $st = $call('get_structure');
    check('get_structure : menus, catégories, redirections', $st['error'] === false && is_array($st['data']['menus']['main'] ?? null) && isset($st['data']['categories'], $st['data']['redirects']['total']), substr($st['text'], 0, 300));
    $menusBefore = $siteData('menus');
    check('propose_menu : cible inconnue ou lien sans libellé refusés', $call('propose_menu', ['menu' => 'main', 'items' => [['target' => 'zzz']]])['error'] === true
        && $call('propose_menu', ['menu' => 'main', 'items' => [['target' => 'https://example.org/x']]])['error'] === true
        && $call('propose_menu', ['menu' => 'lateral', 'items' => [['target' => $home]]])['error'] === true
        && $call('propose_menu', ['menu' => 'main', 'items' => [['target' => 'javascript:alert(1)', 'label' => 'Piège']]])['error'] === true);
    $pm = $call('propose_menu', ['menu' => 'main', 'items' => [['target' => $home, 'label' => 'Accueil'], ['target' => 'blog'], ['target' => 'https://example.org/partenaire', 'label' => 'Partenaire']]]);
    $reviewM = (string) ($pm['data']['review_url'] ?? '');
    parse_str((string) parse_url($reviewM, PHP_URL_QUERY), $qm);
    $proposedMenu = $siteData('ai/site/' . ($qm['proposal'] ?? 'x'))['data']['items'] ?? [];
    check('propose_menu : proposition prête, menus du site inchangés', $pm['error'] === false && array_column($proposedMenu, 'type') === ['content', 'blog', 'link'] && $siteData('menus') === $menusBefore, $pm['text']);
    $mv = $c->req('GET', substr($reviewM, strlen($base)));
    check('proposition de menu : affichée dans Menus à la place de l’actuel', $mv['status'] === 200 && str_contains($mv['body'], 'Partenaire') && str_contains($mv['body'], 'name="proposal" value="' . ($qm['proposal'] ?? 'x') . '"')
        && str_contains($mv['body'], 'Claude propose de nouveaux liens'));
    $c->req('POST', '/gestion/menus', $c->token($mv['body']) + ['menus' => (string) json_encode(['main' => $proposedMenu, 'footer' => $menusBefore['footer'] ?? []]), 'proposal' => $qm['proposal'] ?? '']);
    check('menu enregistré par la personne : appliqué, proposition traitée', array_column($siteData('menus')['main'] ?? [], 'type') === ['content', 'blog', 'link']
        && !is_file($copy . '/data/ai/site/' . ($qm['proposal'] ?? 'x') . '.php') && str_contains($v->req('GET', '/')['body'], 'https://example.org/partenaire'));
    $pc = $call('propose_category', ['name' => 'Tutoriels', 'description' => 'Nos pas-à-pas.']);
    $reviewC = (string) ($pc['data']['review_url'] ?? '');
    parse_str((string) parse_url($reviewC, PHP_URL_QUERY), $qc);
    $cv = $c->req('GET', substr($reviewC, strlen($base)));
    check('propose_category : formulaire de création prérempli, rien n’est créé', $pc['error'] === false && str_contains($cv['body'], 'value="Tutoriels"') && str_contains($cv['body'], 'Nouvelle catégorie')
        && !in_array('Tutoriels', array_column($siteData('categories'), 'name'), true), $pc['text']);
    $c->req('POST', '/gestion/categories', $c->token($cv['body']) + ['id' => '', 'name' => 'Tutoriels', 'slug' => '', 'description' => 'Nos pas-à-pas.', 'seo_title' => '', 'kind' => 'post', 'proposal' => $qc['proposal'] ?? '']);
    check('catégorie créée par la personne ; la proposer de nouveau est refusé', in_array('Tutoriels', array_column($siteData('categories'), 'name'), true)
        && str_contains($call('propose_category', ['name' => 'tutoriels'])['text'], 'already exists') && $call('propose_category', ['name' => ' '])['error'] === true);
    check('propose_redirect : adresse d’une page publiée, adresse réservée ou accueil refusés', str_contains($call('propose_redirect', ['from' => '/contact', 'to' => '/'])['text'], 'published content')
        && str_contains($call('propose_redirect', ['from' => '/_eclair/mcp', 'to' => '/contact'])['text'], 'reserved') && $call('propose_redirect', ['from' => '/', 'to' => '/contact'])['error'] === true
        && $call('propose_redirect', ['from' => '/vieux', 'to' => 'javascript:alert(1)'])['error'] === true && $call('propose_redirect', ['from' => '/vieux', 'to' => '/vieux/'])['error'] === true);
    $pr = $call('propose_redirect', ['from' => '/vieux-tarifs/', 'to' => '/contact']);
    $reviewR = (string) ($pr['data']['review_url'] ?? '');
    parse_str((string) parse_url($reviewR, PHP_URL_QUERY), $qr);
    $rr = $c->req('GET', substr($reviewR, strlen($base)));
    check('propose_redirect : formulaire prérempli, rien n’est redirigé', $pr['error'] === false && !isset($pr['data']['warning']) && str_contains($rr['body'], 'value="/vieux-tarifs"')
        && str_contains($rr['body'], 'value="/contact"') && $v->req('GET', '/vieux-tarifs')['status'] === 404, $pr['text']);
    $c->req('POST', '/gestion/redirects', $c->token($rr['body']) + ['from' => '/vieux-tarifs', 'to' => '/contact', 'code' => '301', 'proposal' => $qr['proposal'] ?? '']);
    check('redirection ajoutée par la personne', $v->req('GET', '/vieux-tarifs')['status'] === 301 && !is_file($copy . '/data/ai/site/' . ($qr['proposal'] ?? 'x') . '.php'));
    check('cible sans contenu connu : signalée au modèle', isset($call('propose_redirect', ['from' => '/ancien', 'to' => '/nulle-part'])['data']['warning']));
    check('connexion « apparence seule » : structure toujours refusée', ($json($rpc('tools/call', ['name' => 'propose_menu', 'arguments' => ['menu' => 'main', 'items' => [['target' => 'blog']]]], $tokD['access_token']))['error']['code'] ?? 0) === -32602);

    // ── 2.6 : journal du connecteur, commandes, outils des fonctions ──
    $logPage = $c->req('GET', '/gestion/settings?tab=ai')['body'];
    check('journal du connecteur : écritures et propositions listées avec leur lien', str_contains($logPage, 'Dernières actions du connecteur') && str_contains($logPage, 'Apparence proposée')
        && str_contains($logPage, 'Menu proposé') && str_contains($logPage, 'Brouillon créé') && str_contains($logPage, 'Mise en page préparée') && str_contains($logPage, 'Four à bois')
        && str_contains($logPage, 'href="/gestion/redirects?proposal='));
    $logRaw = (string) file_get_contents($copy . '/data/ai/mcp-log.php');
    check('journal : ni lecture ni texte envoyé par le modèle', !str_contains($logRaw, 'get_content') && !str_contains($logRaw, 'get_design') && !str_contains($logRaw, 'Three hours at the wheel'));
    $prompts = array_column($json($rpc('prompts/list'))['result']['prompts'] ?? [], null, 'name');
    check('commandes prêtes à l’emploi : titres traduits, arguments déclarés', array_keys($prompts) === ['new_article', 'improve_page', 'site_audit', 'redesign'] && $prompts['new_article']['title'] === 'Nouvel article'
        && ($prompts['new_article']['arguments'][0] ?? []) === ['name' => 'topic', 'description' => 'Sujet de l’article', 'required' => true] && !isset($prompts['new_article']['text']), json_encode(array_keys($prompts)));
    $got = $json($rpc('prompts/get', ['name' => 'new_article', 'arguments' => ['topic' => 'Le raku pour débutants']]));
    check('commande : déroulé rendu avec l’argument', str_contains((string) ($got['result']['messages'][0]['content']['text'] ?? ''), 'Le raku pour débutants')
        && str_contains((string) ($got['result']['messages'][0]['content']['text'] ?? ''), 'create_draft') && ($got['result']['messages'][0]['role'] ?? '') === 'user');
    check('commande : argument obligatoire manquant ou nom inconnu refusés', ($json($rpc('prompts/get', ['name' => 'new_article']))['error']['code'] ?? 0) === -32602
        && ($json($rpc('prompts/get', ['name' => 'inconnue']))['error']['code'] ?? 0) === -32602);
    $c->req('POST', '/gestion/extensions', $c->token($c->req('GET', '/gestion/extensions')['body']) + ['action' => 'add', 'id' => 'planning']);
    $c->req('POST', '/gestion/extensions', $c->token($c->req('GET', '/gestion/extensions')['body']) + ['action' => 'add', 'id' => 'ai-visits']);
    $toolsX = array_column($json($rpc('tools/list'))['result']['tools'] ?? [], null, 'name');
    check('fonctions actives : leurs outils s’ajoutent au connecteur', isset($toolsX['get_plan'], $toolsX['add_plan_idea'], $toolsX['get_ai_visits']) && $toolsX['get_plan']['annotations']['readOnlyHint'] === true
        && $toolsX['add_plan_idea']['annotations']['readOnlyHint'] === false && ($toolsX['get_ai_visits']['inputSchema']['properties']['days']['enum'] ?? []) === ['30', '7', '90'], implode(' ', array_keys($toolsX)));
    $idea = $call('add_plan_idea', ['title' => 'Le raku pour <b>débutants</b>', 'date' => '2031-05-05', 'keyword' => 'raku débutant', 'inconnu' => 'x']);
    check('add_plan_idea : idée ajoutée au planning (texte nettoyé), jamais un article', $idea['error'] === false && in_array('Le raku pour débutants', array_column($siteData('plan')['items'] ?? [], 'title'), true)
        && !isset($idea['data']['log']) && str_ends_with((string) ($idea['data']['review_url'] ?? ''), '/gestion/x/planning'), $idea['text']);
    check('add_plan_idea : date invalide refusée', $call('add_plan_idea', ['title' => 'Autre idée', 'date' => '05/05/2031'])['error'] === true);
    $plan = $call('get_plan');
    check('get_plan : idées et leur état', $plan['error'] === false && in_array('Le raku pour débutants', array_column((array) ($plan['data']['ideas'] ?? []), 'title'), true)
        && in_array('idea', array_column((array) ($plan['data']['ideas'] ?? []), 'state'), true), $plan['text']);
    $bots = $call('get_ai_visits', ['days' => '7']);
    check('get_ai_visits : rapport des robots d’IA', $bots['error'] === false && ($bots['data']['days'] ?? 0) === 7 && isset($bots['data']['by_purpose']['user_questions'], $bots['data']['published_never_read']), $bots['text']);
    $c->req('POST', '/gestion/extensions', $c->token($c->req('GET', '/gestion/extensions')['body']) + ['action' => 'add', 'id' => 'visits']);
    $v->req('GET', '/', [], ['Referer: https://chatgpt.com/', 'User-Agent: Mozilla/5.0 (Macintosh) Safari/605.1.15']);
    usleep(200000);
    $arrivals = $call('get_visits', ['days' => '7']);
    check('get_visits : arrivées par famille de sources, dont les assistants IA', $arrivals['error'] === false && ($arrivals['data']['arrivals'] ?? 0) >= 1
        && ($arrivals['data']['by_family']['ai'] ?? 0) >= 1 && ($arrivals['data']['ai_assistants'][0]['name'] ?? '') === 'ChatGPT' && !isset($arrivals['data']['by_day']), $arrivals['text']);
    check('accord : fonctions qui apportent des outils annoncées', str_contains($c->req('GET', $auth())['body'], 'Utiliser les outils des fonctions actives') && str_contains($c->req('GET', $auth())['body'], 'Planning éditorial'));
    check('commandes : l’audit s’appuie sur les outils présents', str_contains((string) ($json($rpc('prompts/get', ['name' => 'site_audit']))['result']['messages'][0]['content']['text'] ?? ''), 'get_ai_visits'));

    // Publication automatique : désactivée par défaut, puis activée pour le site et acceptée par une nouvelle connexion.
    check('publication automatique désactivée : outil absent, appel refusé', !isset($tools['publish_content'])
        && ($json($rpc('tools/call', ['name' => 'publish_content', 'arguments' => ['id' => $did]]))['error']['code'] ?? 0) === -32602);
    $mediaFile = $copy . '/data/media.php';
    $library = is_file($mediaFile) ? (array) json_decode(substr((string) file_get_contents($mediaFile), strlen(Store::GUARD)), true) : [];
    $library['imgtest1'] = ['id' => 'imgtest1', 'file' => '2026/11/bol-gres', 'ext' => 'jpg', 'w' => 1600, 'h' => 900, 'webp' => [], 'alt' => 'Bol en grès émaillé',
        'name' => 'bol-gres.jpg', 'created' => time(), 'user' => ''];
    file_put_contents($mediaFile, Store::GUARD . json_encode($library));
    $settingsAi(['mcp' => '1', 'mcp_publish' => '1', 'mcp_daily' => '2']);
    $page = $c->req('GET', '/gestion/settings?tab=ai');
    check('réglages : publication automatique activée, 2 articles par 24 heures', (bool) preg_match('/name="mcp_publish" value="1" checked/', $page['body'])
        && str_contains($page['body'], 'name="mcp_daily" min="1" max="50" step="1" value="2"'));
    check('connexion faite avant le réglage : ne publie pas', !in_array('publish_content', array_column($json($rpc('tools/list'))['result']['tools'] ?? [], 'name'), true)
        && ($json($rpc('tools/call', ['name' => 'publish_content', 'arguments' => ['id' => $did]]))['error']['code'] ?? 0) === -32602);
    $consent2 = $c->req('GET', $auth());
    check('accord : la publication est annoncée, mot de passe demandé', str_contains($consent2['body'], 'Publier sans toi les articles qu’elle rédige : 2 par 24 heures au plus')
        && str_contains($consent2['body'], 'name="confirm_password"') && !str_contains($consent2['body'], 'Jamais publier, supprimer'));
    $noPass = $c->req('POST', $auth(), $c->token($consent2['body']) + ['step' => 'allow']);
    check('accord pour publier sans mot de passe : refusé', $noPass['status'] === 401 && !isset($noPass['headers']['location']));
    $allow = $c->req('POST', $auth(), $c->token($consent2['body']) + ['step' => 'allow', 'confirm_password' => 'Un-mot-de-passe-solide']);
    parse_str((string) parse_url($allow['headers']['location'] ?? '', PHP_URL_QUERY), $back);
    $tok = $json($token(['code' => $back['code'] ?? ''] + $exchange));
    $tools2 = array_column($json($rpc('tools/list'))['result']['tools'] ?? [], null, 'name');
    check('nouvelle connexion : outil publish_content, images toujours absentes', isset($tools2['publish_content']) && !isset($tools2['generate_image'])
        && $tools2['publish_content']['annotations']['readOnlyHint'] === false && str_contains($json($rpc('initialize'))['result']['instructions'] ?? '', 'publish_content'));
    check('réglages : la connexion qui peut publier est signalée', str_contains($c->req('GET', '/gestion/settings?tab=ai')['body'], 'peut publier'));
    $weak = $call('publish_content', ['id' => $did]);
    check('brouillon trop faible : refusé, avec la liste de ce qui manque', $weak['error'] === true && count((array) ($weak['data']['to_fix'] ?? [])) >= 4
        && $v->req('GET', '/blog/bien-choisir-son-bol-en-gres')['status'] === 404, $weak['text']);
    check('page : jamais publiée par le connecteur', $call('publish_content', ['id' => $lid])['error'] === true && str_contains($call('publish_content', ['id' => $lid])['text'], 'Only articles'));
    check('contenu qui ne vient pas du connecteur : refusé', str_contains($call('publish_content', ['id' => $home])['text'], 'Only a draft you created'));
    $article = static fn (string $title, string $slug): array => ['type' => 'post', 'title' => $title, 'slug' => $slug, 'keyword' => 'bol en grès', 'image' => 'imgtest1',
        'seo_title' => $title, 'seo_description' => 'Comment choisir un bol en grès : épaisseur, émail, cuisson et entretien. Les repères d’un atelier de céramique pour acheter une pièce qui dure.',
        'summary' => 'Un bol en grès se choisit à son épaisseur, à son émail et à sa température de cuisson. Cuit au-dessus de 1 200 °C, il ne boit plus l’eau, passe au lave-vaisselle et garde la chaleur d’un plat pendant de longues minutes.',
        'body' => "Choisir un bol en grès demande de regarder trois choses : la terre, l’émail et la cuisson. Voici les repères que nous donnons à l’atelier.\n\n"
            . "## Pourquoi choisir un bol en grès ?\n\nLe grès est une argile cuite entre 1 200 et 1 300 °C. À cette température, la terre se vitrifie : elle devient dure et presque étanche, "
            . "comme l’explique [l’article de Wikipédia sur le grès](https://fr.wikipedia.org/wiki/Gr%C3%A8s_(c%C3%A9ramique)). Un bol en grès résiste donc mieux aux chocs qu’une faïence.\n\n"
            . "- Il passe au lave-vaisselle sans se ternir.\n- Il supporte le four à micro-ondes.\n- Il garde la chaleur d’une soupe ou d’un thé.\n\n"
            . "## Comment reconnaître un bon émail ?\n\nUn émail réussi est lisse au toucher, sans bulle ni manque. Passe le doigt à l’intérieur du bol : la surface ne doit pas accrocher. "
            . "Vérifie aussi le pied, laissé sans émail : il doit être poncé pour ne pas rayer la table. Un émail alimentaire ne contient ni plomb ni cadmium, ce que le potier doit pouvoir confirmer.\n\n"
            . "## Quelle épaisseur pour un usage quotidien ?\n\nPour un bol de tous les jours, vise une paroi de quatre à six millimètres. Plus fine, elle s’ébrèche vite ; plus épaisse, le bol devient lourd. "
            . "Soulève la pièce : le poids doit sembler bien réparti entre le fond et le bord. Un bol équilibré se tient d’une seule main sans effort, même rempli.\n\n"
            . "## Comment entretenir son bol en grès ?\n\nLave-le à l’eau chaude, avec une éponge douce. Évite les chocs thermiques brutaux : ne passe pas un bol du congélateur au four. "
            . "Si des traces grises de couverts apparaissent, un peu de pierre d’argile les efface. Rangé sans être empilé trop haut, un bol en grès dure des dizaines d’années.\n\n"
            . "## Combien coûte un bol fait main ?\n\nDans un atelier, compte entre vingt et quarante-cinq euros selon la taille et l’émail. Ce prix couvre le tournage, deux cuissons et le temps de séchage. "
            . "Consulte aussi [notre page de contact](/contact) pour commander une série assortie.",
        'faq' => [['question' => 'Un bol en grès passe-t-il au lave-vaisselle ?', 'answer' => 'Oui : cuit au-dessus de 1 200 °C, le grès est vitrifié et son émail ne se ternit pas au lavage.'],
            ['question' => 'Le grès est-il plus solide que la faïence ?', 'answer' => 'Oui, sa cuisson plus chaude le rend plus dur et moins poreux que la faïence.']]];
    $good = $call('create_draft', $article('Bien choisir un bol en grès : nos repères', 'choisir-bol-en-gres'));
    $gid = (string) ($good['data']['id'] ?? '');
    $pub = $call('publish_content', ['id' => $gid]);
    check('article complet et sourcé : publié, adresse rendue', $pub['error'] === false && ($pub['data']['status'] ?? '') === 'published'
        && ($pub['data']['url'] ?? '') === $base . '/blog/choisir-bol-en-gres' && $v->req('GET', '/blog/choisir-bol-en-gres')['status'] === 200, $good['text'] . ' ' . $pub['text']);
    check('déjà publié : pas une seconde fois', str_contains($call('publish_content', ['id' => $gid])['text'], 'already published'));
    check('publication notée au journal de sécurité', str_contains(implode('', array_map('file_get_contents', glob($copy . '/data/logs/security*') ?: [])), 'mcp_published'));
    $later = $call('create_draft', $article('Entretenir un bol en grès au quotidien', 'entretenir-bol-en-gres'));
    check('date passée ou trop lointaine : refusée', str_contains($call('publish_content', ['id' => (string) ($later['data']['id'] ?? ''), 'date' => '2020-01-01T10:00:00Z'])['text'], 'Invalid date')
        && str_contains($call('publish_content', ['id' => (string) ($later['data']['id'] ?? ''), 'date' => date('c', time() + 90 * 86400)])['text'], 'Invalid date'));
    $sched = $call('publish_content', ['id' => (string) ($later['data']['id'] ?? ''), 'date' => date('c', time() + 86400)]);
    check('date future : article programmé, pas encore en ligne', ($sched['data']['status'] ?? '') === 'scheduled' && $v->req('GET', '/blog/entretenir-bol-en-gres')['status'] === 404, $sched['text']);
    $third = $call('create_draft', $article('Offrir un bol en grès fait main', 'offrir-bol-en-gres'));
    $over = $call('publish_content', ['id' => (string) ($third['data']['id'] ?? '')]);
    check('quota du jour atteint : refusé, le brouillon reste', $over['error'] === true && str_contains($over['text'], 'Daily limit') && $v->req('GET', '/blog/offrir-bol-en-gres')['status'] === 404, $over['text']);
    $settingsAi(['mcp' => '1']);
    check('réglage désactivé : la connexion ne publie plus', !in_array('publish_content', array_column($json($rpc('tools/list'))['result']['tools'] ?? [], 'name'), true)
        && ($json($rpc('tools/call', ['name' => 'publish_content', 'arguments' => ['id' => (string) ($third['data']['id'] ?? '')]]))['error']['code'] ?? 0) === -32602);

    // Renouvellement : le nouveau jeton remplace l'ancien.
    $old = $tok;
    $ref = $token(['grant_type' => 'refresh_token', 'refresh_token' => $old['refresh_token'], 'client_id' => $cid]);
    $tok = $json($ref);
    check('renouvellement : nouveaux jetons', $ref['status'] === 200 && ($tok['access_token'] ?? '') !== $old['access_token'] && ($tok['refresh_token'] ?? '') !== $old['refresh_token']);
    check('renouvellement : ancien jeton d’accès refusé, nouveau accepté', $rpc('ping', [], $old['access_token'])['status'] === 401 && $rpc('ping')['status'] === 200);
    check('renouvellement : ancien jeton réutilisé (volé), connexion coupée', ($json($token(['grant_type' => 'refresh_token', 'refresh_token' => $old['refresh_token'], 'client_id' => $cid]))['error'] ?? '') === 'invalid_grant'
        && $rpc('ping')['status'] === 401 && ($json($token(['grant_type' => 'refresh_token', 'refresh_token' => $tok['refresh_token'], 'client_id' => $cid]))['error'] ?? '') === 'invalid_grant');
    $allow = $c->req('POST', $auth(), $c->token($c->req('GET', $auth())['body']) + ['step' => 'allow']);
    parse_str((string) parse_url($allow['headers']['location'] ?? '', PHP_URL_QUERY), $back);
    $tok = $json($token(['code' => $back['code'] ?? ''] + $exchange));
    $expired = $rpc('ping', [], str_repeat('f', 64));
    check('jeton inconnu : 401 invalid_token', $expired['status'] === 401 && str_contains($expired['headers']['www-authenticate'] ?? '', 'error="invalid_token"'));

    settings($copy, ['security' => ['https' => true]]);
    $plain = $v->req('GET', '/_eclair/oauth/authorize?client_id=x');
    check('site en HTTPS : autorisation jamais servie en clair', $plain['status'] === 308 && str_starts_with($plain['headers']['location'] ?? '', 'https://'));
    settings($copy, ['security' => ['https' => false]]);
    for ($i = 0; $i < 6; $i++) {
        $allow = $c->req('POST', $auth(), $c->token($c->req('GET', $auth())['body']) + ['step' => 'allow']);
        parse_str((string) parse_url($allow['headers']['location'] ?? '', PHP_URL_QUERY), $back);
        $tok = $json($token(['code' => $back['code'] ?? ''] + $exchange));
    }
    $grants = json_decode(substr((string) file_get_contents($copy . '/data/ai/mcp.php'), strlen(Store::GUARD)), true)['grants'] ?? [];
    check('5 connexions au plus par personne, les plus anciennes s’effacent', count($grants) === 5 && $rpc('ping')['status'] === 200, (string) count($grants));

    // Coupure : depuis les réglages, par la déconnexion générale, ou en désactivant le MCP.
    $page = $c->req('GET', '/gestion/settings?tab=ai');
    preg_match('/name="mcp_revoke" value="([a-z0-9]+)"/', $page['body'], $g);
    check('réglages : application connectée listée', isset($g[1]) && str_contains($page['body'], 'claude.ai'));
    $settingsAi(['mcp' => '1', 'mcp_revoke' => $g[1] ?? '']);
    check('accès coupé : jeton refusé aussitôt', $rpc('ping')['status'] === 401);
    $allow = $c->req('POST', $auth(), $c->token($c->req('GET', $auth())['body']) + ['step' => 'allow']);
    parse_str((string) parse_url($allow['headers']['location'] ?? '', PHP_URL_QUERY), $back);
    $tok = $json($token(['code' => $back['code'] ?? ''] + $exchange));
    check('nouvelle autorisation : accès rétabli', $rpc('ping')['status'] === 200);
    $users = json_decode(substr((string) file_get_contents($copy . '/data/users.php'), strlen(Store::GUARD)), true);
    foreach ($users as &$u) {
        $u['ver'] = (int) ($u['ver'] ?? 1) + 1;
    }
    unset($u);
    file_put_contents($copy . '/data/users.php', Store::GUARD . json_encode($users));
    check('déconnexion générale (ou nouveau mot de passe) : connecteur coupé aussi', $rpc('ping')['status'] === 401);
    $c->login('camille@example.com', 'Un-mot-de-passe-solide');
    $settingsAi([]);
    check('MCP désactivé : connexions effacées, adresses introuvables', $rpc('ping')['status'] === 405 && $v->req('GET', '/.well-known/oauth-protected-resource')['status'] === 404
        && !preg_match('/"g[a-f0-9]{10}"/', (string) file_get_contents($copy . '/data/ai/mcp.php')));
} finally {
    proc_terminate($server);
    exec('rm -rf ' . escapeshellarg($copy));
}
