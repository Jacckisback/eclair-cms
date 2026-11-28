<?php
// SPDX-License-Identifier: AGPL-3.0-only
// Copyright (c) 2026 Thierry Gustin
/**
 * Visites : arrivées sur le site notées par index.php (page servie par le cache comme page générée), sans cookie, adresse IP,
 * agent ni identifiant ; classement des sources (assistants IA, moteurs de recherche, réseaux sociaux, autres sites, accès
 * direct), rapport, rétention et plafond, écran de l'administration. Inclus par tests/run.php.
 */
declare(strict_types=1);

require_once ECLAIR_ROOT . '/app/bundled/visits/lib/Visits.php';
require_once ECLAIR_ROOT . '/app/bundled/ai-visits/lib/AiVisits.php';

use EclairExt\AiVisits\AiVisits;
use EclairExt\Visits\Visits;
use Eclair\Backup;
use Eclair\Extensions;
use Eclair\Session;
use Eclair\Store;
use Eclair\Usage;

section('Visites : agents ignorés, classement des sources');
$vRe = Visits::pattern();
$vChrome = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Safari/537.36';
$vBrowsers = [
    $vChrome,
    'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1',
    'Mozilla/5.0 (X11; Linux x86_64; rv:131.0) Gecko/20100101 Firefox/131.0',
    'Mozilla/5.0 (Linux; Android 14; SM-S918B) AppleWebKit/537.36 (KHTML, like Gecko) SamsungBrowser/25.0 Chrome/121.0.0.0 Mobile Safari/537.36',
    'Mozilla/5.0 (Linux; Android 11; CUBOT NOTE 20 PRO) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Mobile Safari/537.36',
    'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/21F90 [FBAN/FBIOS;FBAV/470.0.0.34.108;FBDV/iPhone14,5;FBLC/fr_FR]',
    'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Mobile Safari/537.36 GSA/15.44.31.28.arm64',
    'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/128.0.0.0 YaBrowser/24.10.0.0 Safari/537.36',
    'Mozilla/5.0 (compatible; MSIE 10.0; Windows NT 6.2; Trident/6.0)',
    'Opera/9.80 (Android; Opera Mini/7.5.33361/191.273; U; fr) Presto/2.12.423 Version/12.16',
];
$vRobots = [
    '', 'curl/8.5.0', 'python-requests/2.31.0', 'Go-http-client/1.1', 'WhatsApp/2.23.20.0 A', 'Mediapartners-Google',
    'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)',
    'Mozilla/5.0 (compatible; bingbot/2.0; +http://www.bing.com/bingbot.htm)',
    'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; ChatGPT-User/1.0; +https://openai.com/bot',
    'Mozilla/5.0 (compatible; Claude-User/1.0; +Claude-User@anthropic.com)',
    'facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)',
    'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/120.0.0.0 Safari/537.36',
    'Mozilla/5.0 (Linux; Android 7.0; Moto G (4)) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/109.0.0.0 Mobile Safari/537.36 Chrome-Lighthouse',
    'Mozilla/5.0 (compatible; UptimeRobot/2.0; http://www.uptimerobot.com/)',
    'Mozilla/5.0 (Windows NT 6.1; rv:6.0) Gecko/20110814 Firefox/6.0 Google favicon',
    'Mozilla/5.0 (compatible; StatusCake)',
    'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36 DatadogSynthetics',
    'Mozilla/5.0 (compatible; MSIE 9.0; Windows NT 6.1; Trident/5.0; AppInsights)',
    'Mozilla/5.0 (compatible; PRTG Network Monitor (www.paessler.com); Windows)',
];
check('navigateurs comptés (ordinateur, téléphone, navigateurs intégrés aux applications, téléphone « Cubot », Opera Mini)',
    array_filter($vBrowsers, static fn (string $a): bool => (bool) preg_match($vRe, $a)) === []);
check('robots déclarés, outils, services de surveillance, scripts et agent vide ignorés', @preg_match($vRe, '') === 1
    && array_filter($vRobots, static fn (string $a): bool => !preg_match($vRe, $a)) === []);
$vMissed = array_filter(array_column(AiVisits::BOTS, 0), static fn (string $bot): bool => !preg_match($vRe, 'Mozilla/5.0 ' . $bot . '/1.0'));
check('tous les robots d’IA notés par « Robots IA » sont ignorés par leur seul nom', count(AiVisits::BOTS) > 20 && $vMissed === [], implode(' ', $vMissed));

$vFamily = static fn (string $source): string => Visits::classify($source)['family'];
$vName = static fn (string $source): string => Visits::classify($source)['name'];
$vAi = ['chatgpt.com' => 'ChatGPT', 'chat.openai.com' => 'ChatGPT', 'perplexity.ai' => 'Perplexity', 'www.perplexity.ai' => 'Perplexity', 'claude.ai' => 'Claude',
    'gemini.google.com' => 'Gemini', 'copilot.microsoft.com' => 'Copilot', 'chat.mistral.ai' => 'Le Chat (Mistral)', 'you.com' => 'You.com', 'phind.com' => 'Phind',
    'poe.com' => 'Poe', 'meta.ai' => 'Meta AI', 'chat.deepseek.com' => 'DeepSeek', 'grok.com' => 'Grok', 'chatgpt' => 'ChatGPT', 'perplexity' => 'Perplexity'];
$vWrong = array_filter(array_keys($vAi), static fn (string $s): bool => Visits::classify($s) !== ['family' => 'ai', 'name' => $vAi[$s]]);
check('assistants IA reconnus à leur domaine ou à la valeur de utm_source, regroupés par assistant', $vWrong === [], implode(' ', $vWrong));
$vSearch = ['google.com', 'google.fr', 'google.co.uk', 'google.com.br', 'bing.com', 'cn.bing.com', 'duckduckgo.com', 'html.duckduckgo.com', 'qwant.com', 'ecosia.org',
    'fr.search.yahoo.com', 'search.yahoo.co.jp', 'yandex.ru', 'yandex.com.tr', 'baidu.com', 'search.brave.com', 'startpage.com', 'com.google.android.googlequicksearchbox', 'google'];
$vWrong = array_filter($vSearch, static fn (string $s): bool => $vFamily($s) !== 'search');
check('moteurs de recherche, toutes extensions de pays (google.*, yahoo.*, yandex.*)', $vWrong === [] && $vName('google.co.uk') === 'Google', implode(' ', $vWrong));
$vSocial = ['facebook.com', 'l.facebook.com', 'm.facebook.com', 'instagram.com', 't.co', 'x.com', 'linkedin.com', 'lnkd.in', 'youtube.com', 'pinterest.fr', 'out.reddit.com', 'bsky.app', 'x'];
$vWrong = array_filter($vSocial, static fn (string $s): bool => $vFamily($s) !== 'social');
check('réseaux sociaux et leurs domaines de redirection', $vWrong === [], implode(' ', $vWrong));
check('autres sites, liens marqués (utm_source) et accès direct', Visits::classify('blog.exemple.org') === ['family' => 'other', 'name' => 'blog.exemple.org']
    && $vFamily('newsletter') === 'other' && Visits::classify('') === ['family' => 'direct', 'name' => ''] && Visits::FAMILIES === ['ai', 'search', 'social', 'other', 'direct']);
$vFake = ['chatgpt.com.evil.example', 'evil-chatgpt.com', 'notchatgpt.com', 'claude.ai.evil.example', 'google.com.evil', 'google.evil.io', 'thank-you.com', 'box.ai', 'blog.google', 'abing.com'];
$vWrong = array_filter($vFake, static fn (string $s): bool => $vFamily($s) !== 'other');
check('faux hôtes : un domaine qui ne fait que contenir un nom connu reste un « autre site »', $vWrong === [], implode(' ', $vWrong));
check('le plus précis l’emporte : gemini.google.com est un assistant, google.fr un moteur ; x.ai et x.com ne se confondent pas', $vFamily('gemini.google.com') === 'ai'
    && $vFamily('yiyan.baidu.com') === 'ai' && $vFamily('baidu.com') === 'search' && $vName('x.ai') === 'Grok' && $vName('x.com') === 'X (Twitter)');

$vIndex = (string) file_get_contents(ECLAIR_ROOT . '/index.php');
check('index.php : même plafond par jour et même cookie de session que l’application', (bool) preg_match('~\$size\s*<\s*' . Visits::MAX_DAY . '\b~', $vIndex)
    && str_contains($vIndex, "\$_COOKIE['" . Session::NAME . "']") && Visits::MAX_DAY === 262144);
$vManifest = Extensions::bundled()['visits'] ?? [];
check('fonction livrée « Visites » : valide, sans adresse publique, écran et menu réservés au droit Contenus', ($vManifest['name'] ?? '') === 'Visites'
    && Extensions::validate((string) ($vManifest['dir'] ?? '')) === [] && $vManifest['routes']['public'] === []
    && array_column($vManifest['routes']['admin'], 'right') === ['content'] && array_column($vManifest['nav'], 'right') === ['content']);
check('jamais ajoutée par le préréglage d’un usage : la personne l’active elle-même', array_filter(Usage::PRESETS, static fn (array $p): bool => isset($p['visits'])) === []);
$vTexts = (string) file_get_contents(ECLAIR_ROOT . '/app/bundled/visits/lib/page.php') . (string) file_get_contents(ECLAIR_ROOT . '/app/bundled/visits/extension.json');
check('textes de la fonction : ce qui est noté et ce qui ne l’est pas, aucune affirmation juridique', str_contains($vTexts, 'ni adresse IP, ni navigateur, ni cookie, ni identifiant')
    && !preg_match('~RGPD|GDPR|consentement|conform|légal|bandeau~iu', $vTexts));
$vObject = require ECLAIR_ROOT . '/app/bundled/visits/extension.php';
check('réglages remis à index.php : dossier du journal dans les données, expression des agents ignorés', $vObject->runtime() === ['visits' => ECLAIR_DATA . '/ext/visits', 'visits_re' => $vRe]);

section('Visites : rapport, rétention, plafond');
$vDir = Visits::dir();
exec('rm -rf ' . escapeshellarg($vDir));
@mkdir($vDir, 0700, true);
try {
    $vNow = gmmktime(15, 30, 0, 6, 15, 2026);
    $vDay = static fn (int $ago): string => gmdate('Y-m-d', $vNow - $ago * 86400);
    $vPut = static fn (int $ago, array $lines): int|false => file_put_contents($vDir . '/' . $vDay($ago) . '.php', "<?php exit; ?>\n" . implode("\n", $lines) . "\n");
    $vPut(0, ["09\t/\tchatgpt.com", "09\t/pain-au-levain\tchatgpt.com", "10\t/pain-au-levain\tperplexity.ai", "10\t/pain-au-levain\tgoogle.fr", "11\t/\tgoogle.com",
        "11\t/caf%C3%A9\t", "12\t/\tl.facebook.com", "12\t/\tnewsletter", "13\t/\texemple.org",
        // Lignes abîmées ou fabriquées : heure impossible, champ en trop ou en moins, adresse hors du site, source hors format.
        "24\t/\tgoogle.com", "9\t/\tgoogle.com", "10\tpas-une-adresse\tgoogle.com", "10\t/\tGoogle.com", "10\t/\tgoo gle", "10\t/", 'ligne abîmée', "10\t/\tx\ty",
        "10\t/\t" . str_repeat('a', 81), "10\t/" . str_repeat('b', 2000) . "\tgoogle.com"]);
    $vPut(1, ["08\t/\tclaude.ai", "08\t/a-propos\t"]);
    $vPut(6, ["23\t/\tbing.com"]);
    $vPut(7, ["00\t/\tchatgpt.com"]);
    $vPut(40, ["00\t/\tchatgpt.com"]);
    $vPut(399, ["00\t/\tgoogle.com"]);
    $vPut(401, ["00\t/\tgoogle.com"]);
    file_put_contents($vDir . '/notes.php', "<?php exit; ?>\n{}");
    $r = Visits::report(7, $vNow);
    check('rapport sur 7 jours : forme documentée', array_keys($r) === ['days', 'from', 'to', 'total', 'families', 'ai', 'sources', 'pages', 'by_day', 'capped']
        && array_keys($r['ai']) === ['assistants', 'pages'] && $r['days'] === 7 && $r['from'] === $vDay(6) && $r['to'] === $vDay(0) && $r['capped'] === [], json_encode(array_keys($r)));
    check('arrivées comptées par famille ; lignes abîmées, trop longues ou hors période écartées', $r['total'] === 12
        && $r['families'] === ['ai' => 4, 'search' => 3, 'social' => 1, 'other' => 2, 'direct' => 2], json_encode($r['families']));
    check('assistants IA : du plus fréquent au moins fréquent, puis par ordre alphabétique', $r['ai']['assistants'] === [['name' => 'ChatGPT', 'count' => 2],
        ['name' => 'Claude', 'count' => 1], ['name' => 'Perplexity', 'count' => 1]], json_encode($r['ai']['assistants']));
    check('pages d’arrivée depuis les assistants IA', $r['ai']['pages'] === [['path' => '/', 'count' => 2], ['path' => '/pain-au-levain', 'count' => 2]], json_encode($r['ai']['pages']));
    check('pages d’arrivée toutes sources, adresse décodée, part des assistants IA', $r['pages'] === [['path' => '/', 'count' => 7, 'ai' => 2],
        ['path' => '/pain-au-levain', 'count' => 3, 'ai' => 2], ['path' => '/a-propos', 'count' => 1, 'ai' => 0], ['path' => '/café', 'count' => 1, 'ai' => 0]], json_encode($r['pages'], JSON_UNESCAPED_UNICODE));
    check('sources regroupées par nom (google.fr et google.com : Google), sans l’accès direct', array_slice($r['sources'], 0, 2) === [['name' => 'ChatGPT', 'family' => 'ai', 'count' => 2],
        ['name' => 'Google', 'family' => 'search', 'count' => 2]] && count($r['sources']) === 8 && in_array(['name' => 'newsletter', 'family' => 'other', 'count' => 1], $r['sources'], true),
        json_encode($r['sources']));
    check('par jour : chaque jour de la période, du plus ancien au plus récent', array_keys($r['by_day']) === array_map($vDay, [6, 5, 4, 3, 2, 1, 0])
        && $r['by_day'][$vDay(0)] === ['count' => 9, 'ai' => 3] && $r['by_day'][$vDay(1)] === ['count' => 2, 'ai' => 1] && $r['by_day'][$vDay(3)] === ['count' => 0, 'ai' => 0]);
    check('30 et 90 jours ; période bornée de 1 à 400 jours', Visits::report(30, $vNow)['total'] === 13 && Visits::report(90, $vNow)['total'] === 14
        && Visits::report(0, $vNow)['days'] === 1 && count(Visits::report(-5, $vNow)['by_day']) === 1 && Visits::report(100000, $vNow)['days'] === 400);
    check('journaux de plus de 13 mois effacés, les autres gardés', !is_file($vDir . '/' . $vDay(401) . '.php') && is_file($vDir . '/' . $vDay(399) . '.php') && is_file($vDir . '/notes.php'));
    // Jour au plafond (index.php a cessé d'écrire) et sources inventées par dizaines : listes bornées, totaux exacts.
    $vPut(3, array_fill(0, 16384, "10\t/\tgoogle.com"));
    $vPut(4, array_map(static fn (int $i): string => "10\t/page-$i\tsite-$i.example", range(1, 60)));
    $r = Visits::report(7, $vNow);
    check('jour où le plafond est atteint : signalé dans le rapport', filesize($vDir . '/' . $vDay(3) . '.php') >= Visits::MAX_DAY && $r['capped'] === [$vDay(3)] && $r['total'] === 12 + 16384 + 60);
    check('listes bornées à 50 lignes, totaux exacts', count($r['sources']) === Visits::TOP && count($r['pages']) === Visits::TOP && $r['families']['other'] === 62 && $r['sources'][0]['name'] === 'Google');
    check('adresse notée : toujours un chemin de ce site, sans caractère de contrôle', Visits::path('//evil.example/x') === '/evil.example/x' && Visits::path('/\\evil.example') === '/evil.example'
        && Visits::path("/a\x01b%0Ac") === '/abc' && Visits::path('/caf%C3%A9') === '/café' && Visits::path('http://x') === '/http://x' && str_starts_with(Visits::path('/%FF'), '/')
        && mb_strlen(Visits::path('/' . str_repeat('é', 500))) === 200);
    check('rapport demandé à l’objet de la fonction (connecteur MCP) : même forme', array_keys($vObject->report(7)) === array_keys($r));
    $vBackup = array_keys(Backup::files());
    check('journal absent des sauvegardes (comme celui des robots IA), effacé avec les données de la fonction', !in_array('data/ext/visits/' . $vDay(0) . '.php', $vBackup, true)
        && in_array('data/ext/visits/notes.php', $vBackup, true) && in_array('ext/visits/' . $vDay(0), Store::names('ext/visits'), true));
} finally {
    exec('rm -rf ' . escapeshellarg($vDir));
}

/* ─────────────────────────── Parcours HTTP ─────────────────────────── */
if (!in_array('--unit', $argv, true)) {
    section('Visites : journal tenu par index.php, écran de l’administration');
    [$copy, $port, $server] = serve('visits');
    try {
        $c = client($port);
        $form = $c->req('GET', '/');
        $c->req('POST', '/', $c->token($form['body']) + [
            'ui' => 'fr', 'site_name' => 'Fournil Test', 'site_tagline' => 'Pain au levain à Lyon', 'site_lang' => 'fr', 'site_type' => 'blog',
            'user_name' => 'Camille Test', 'user_email' => 'camille@example.com', 'user_pass' => 'Un-mot-de-passe-solide', 'index' => '1', 'ai' => 'open', 'admin_path' => 'gestion',
        ], ['Accept: application/json']);
        $visitor = client($port);
        $visit = static fn (string $path, array $headers = [], ?string $agent = null): array
            => $visitor->req('GET', $path, [], array_merge(['User-Agent: ' . ($agent ?? $vChrome), 'X-Forwarded-For: 203.0.113.9'], $headers));
        // Lignes notées, tous journaux confondus (un passage de minuit UTC pendant le test en ouvre un second), sans la ligne de protection.
        $rows = static function () use ($copy): array {
            clearstatcache();
            $out = [];
            foreach (glob($copy . '/data/ext/visits/*.php') ?: [] as $file) {
                $out = array_merge($out, array_slice(explode("\n", rtrim((string) file_get_contents($file), "\n")), 1));
            }
            return $out;
        };
        // La ligne est écrite à la fin de la requête, après l'envoi de la page : on l'attend un instant.
        $wait = static function (int $n) use ($rows): array {
            for ($i = 0; $i < 250 && count($rows()) < $n; $i++) {
                usleep(20000);
            }
            return $rows();
        };
        // Arrivée qui doit être comptée : sa ligne est attendue avant la requête suivante (l'ordre des lignes est celui des requêtes).
        $arrive = static function (string $path, array $headers = [], ?string $agent = null) use ($visit, $rows, $wait): array {
            $n = count($rows());
            $r = $visit($path, $headers, $agent);
            $wait($n + 1);
            return $r;
        };
        // Requêtes qui ne doivent rien noter : on laisse à une ligne indue le temps de s'écrire, puis on compte.
        $quiet = static function () use ($rows): int {
            usleep(300000);
            return count($rows());
        };
        $runtime = static fn (): string => (string) @file_get_contents($copy . '/cache/runtime.php');

        // Fonction inactive (site neuf) : rien n'est noté, rien n'est chargé.
        $visit('/', ['Referer: https://www.google.com/']);
        $visit('/', ['Referer: https://www.google.com/']);
        $plain = $visit('/', ['Referer: https://www.google.com/']);
        usleep(200000);
        check('fonction inactive : page servie par le cache, rien de noté, aucun réglage remis à index.php, aucun code installé', $plain['status'] === 200
            && ($plain['headers']['x-cache'] ?? '') === 'HIT' && !is_dir($copy . '/data/ext/visits') && !str_contains($runtime(), 'visits') && $runtime() !== ''
            && !is_dir($copy . '/site/extensions/visits'), $plain['status'] . ' ' . ($plain['headers']['x-cache'] ?? '-') . ' ' . $runtime());

        $c->login('camille@example.com', 'Un-mot-de-passe-solide');
        $c->req('POST', '/gestion/extensions', $c->token($c->req('GET', '/gestion/extensions')['body']) + ['action' => 'add', 'id' => 'visits']);
        check('fonction ajoutée : réglages du journal remis à index.php, dossier privé créé dans les données', str_contains((string) @file_get_contents($copy . '/data/extensions.php'), '"visits"')
            && str_contains($runtime(), '"visits":') && str_contains($runtime(), '"visits_re":') && is_dir($copy . '/data/ext/visits') && (fileperms($copy . '/data/ext/visits') & 0077) === 0);
        $empty = $c->req('GET', '/gestion/x/visits');
        check('écran sans donnée : état vide expliqué, ce qui est noté et ce qui ne l’est pas', $empty['status'] === 200 && str_contains($empty['body'], 'Aucune arrivée notée')
            && str_contains($empty['body'], 'ni adresse IP') && !str_contains($empty['body'], '<meter'));

        // Arrivées comptées : page générée, page servie par le cache, 304, article.
        $cold = $arrive('/', ['Referer: https://www.google.com/search?q=mot+secret']);
        $first = $rows();
        check('arrivée depuis un autre site, page générée par l’application : notée (heure, adresse, domaine du référent)', $cold['status'] === 200
            && ($cold['headers']['x-cache'] ?? '') !== 'HIT' && count($first) === 1 && (bool) preg_match('~^(?:[01]\d|2[0-3])\t/\tgoogle\.com$~', $first[0]), json_encode($first));
        check('HTML public identique à l’octet près avec ou sans la fonction, sans cookie', $cold['body'] === $plain['body'] && !isset($cold['headers']['set-cookie']));
        $hit = $arrive('/?utm_source=chatgpt.com&utm_medium=referral');
        $direct = $arrive('/');
        $seen = $rows();
        check('page servie par le cache (chemin rapide) : notée aussi ; utm_source sert de source, l’adresse est notée sans paramètres', ($hit['headers']['x-cache'] ?? '') === 'HIT'
            && $hit['body'] === $plain['body'] && !isset($hit['headers']['set-cookie']) && count($seen) === 3 && str_ends_with($seen[1], "\t/\tchatgpt.com"), json_encode($seen));
        check('arrivée sans référent : notée avec une source vide (accès direct ou source inconnue)', ($direct['headers']['x-cache'] ?? '') === 'HIT' && str_ends_with($seen[2] ?? '', "\t/\t"));
        $article = preg_match('~href="(/blog/[a-z0-9-]+)"~', $plain['body'], $m) ? $m[1] : '/blog';
        $post = $arrive($article, ['Referer: https://www.perplexity.ai/search/une-question']);
        $again = $arrive($article, ['Referer: https://www.perplexity.ai/search/une-question', 'If-None-Match: ' . ($post['headers']['etag'] ?? '')]);
        $seen = $rows();
        check('article : arrivée notée à son adresse ; page déjà chez le visiteur (304) comptée comme une arrivée', $post['status'] === 200 && $again['status'] === 304
            && count($seen) === 5 && str_ends_with($seen[3], "\t" . $article . "\tperplexity.ai") && $seen[4] === $seen[3], json_encode(array_slice($seen, 3)));

        // Jamais comptés.
        $self = 'http://127.0.0.1:' . $port;
        $google = ['Referer: https://www.google.com/'];
        $visit('/', ['Referer: ' . $self . '/blog']);
        $visit($article, ['Referer: HTTP://127.0.0.1:' . $port]);
        $visit('/', ['Sec-Fetch-Site: same-origin']);
        check('navigation interne (référent du site, ou requête que le navigateur dit venir du site) : pas comptée', $quiet() === 5);
        $visit('/', $google + [1 => 'Sec-Purpose: prefetch;prerender']);
        $visit('/', $google + [1 => 'Purpose: prefetch']);
        $visit('/', $google + [1 => 'X-Moz: prefetch']);
        $visit('/', $google + [1 => 'Sec-Fetch-Dest: iframe']);
        check('préchargement, prérendu et page affichée dans un cadre : pas comptés', $quiet() === 5);
        $visit('/', $google, 'Mozilla/5.0 (compatible; GPTBot/1.2; +https://openai.com/gptbot)');
        $visit('/', $google, 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; ChatGPT-User/1.0; +https://openai.com/bot');
        $visit('/', $google, 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)');
        $visit('/', $google, 'curl/8.5.0');
        $visitor->req('GET', '/', [], $google);
        check('robots (IA, moteurs), scripts et agent vide : pas comptés', $quiet() === 5);
        $own = $c->req('GET', '/', [], array_merge(['User-Agent: ' . $vChrome], $google));
        check('personne connectée à l’administration : pas comptée', $own['status'] === 200 && $quiet() === 5);
        $missing = $visit('/page-introuvable', $google);
        $files = array_map(static fn (string $p): int => $visit($p, $google)['status'], ['/sitemap.xml', '/robots.txt', '/feed.xml', '/llms.txt', $article . '.md', '/favicon.ico', '/assets/site/site.js']);
        $head = $visitor->req('HEAD', '/', [], array_merge(['User-Agent: ' . $vChrome], $google));
        $login = client($port)->req('GET', '/gestion/login', [], array_merge(['User-Agent: ' . $vChrome], $google));
        check('page introuvable (404), fichiers (.xml, .txt, .md, flux), requête HEAD, page de connexion : pas comptés', $missing['status'] === 404
            && array_slice($files, 0, 3) === [200, 200, 200] && $head['status'] === 200 && $login['status'] === 200 && $quiet() === 5, json_encode($files));

        // Valeurs hostiles : elles viennent du visiteur.
        $big = str_repeat('a', 10000);
        $arrive('/?utm_source=' . rawurlencode("x\n23\t/gestion\tchatgpt.com"));
        $arrive('/?utm_source=' . $big);
        $arrive('/?utm_source[]=chatgpt.com', ['Referer: https://EXAMPLE.org:8443/dossier/secret?token=abc#ancre']);
        $arrive('/', ['Referer: https://evil.example/' . $big]);
        $arrive('/', ['Referer: https://' . $big . '.example/']);
        $arrive('/', ["Referer: https://evil\x01\x7f.example/"]);
        $arrive('/', ["Referer: https://evil.example/\r\nX-Glisse: 1"]);
        $arrive('/', ['Referer: https://chatgpt.com@evil.example/']);
        $arrive('/', ['Referer: https://chatgpt.com.evil.example/chatgpt.com']);
        $arrive('/', ['Referer: https://evil.example/?utm_source=chatgpt.com']);
        $arrive('/', ['Referer: javascript:alert(1)//chatgpt.com/']);
        $arrive('/', ['Referer: android-app://com.google.android.googlequicksearchbox/']);
        $seen = $wait(17);
        $raw = implode("\n", $seen);
        $sources = array_map(static fn (string $l): string => (string) (explode("\t", $l)[2] ?? '?'), array_slice($seen, 5));
        check('valeurs hostiles : une ligne par arrivée, trois champs, rien d’injecté (saut de ligne, tabulation, caractère de contrôle)', count($seen) === 17
            && array_filter($seen, static fn (string $l): bool => !preg_match('~^(?:[01]\d|2[0-3])\t/[\x21-\x7e]*\t[a-z0-9._-]{0,80}$~', $l)) === [], json_encode($seen));
        check('valeurs géantes bornées (référent ou utm_source de 10 Ko)', max(array_map('strlen', $seen)) < 400 && ($sources[1] ?? '') === str_repeat('a', 60)
            && ($sources[3] ?? '') === 'evil.example' && ($sources[4] ?? '?') === '', json_encode($sources));
        check('saut de ligne ou tabulation dans utm_source : une seule ligne, valeur nettoyée', ($sources[0] ?? '') === 'x-23-gestion-chatgpt.com');
        check('référent : seulement son hôte, jamais son adresse, son port ni ses paramètres', ($sources[2] ?? '') === 'example.org' && !str_contains($raw, 'secret')
            && !str_contains($raw, 'token') && !str_contains($raw, '8443') && !str_contains($raw, 'une-question'));
        check('faux hôtes : jamais pris pour un assistant IA (identifiants dans l’adresse, nom connu en sous-domaine, en chemin ou en paramètre)', ($sources[5] ?? '?') === ''
            && ($sources[6] ?? '') === 'evil.example' && ($sources[7] ?? '?') === '' && ($sources[8] ?? '') === 'chatgpt.com.evil.example' && Visits::classify($sources[8] ?? '')['family'] === 'other'
            && ($sources[9] ?? '') === 'evil.example' && ($sources[10] ?? '?') === '' && Visits::classify($sources[11] ?? '') === ['family' => 'search', 'name' => 'Google'], json_encode($sources));
        check('ni adresse IP, ni agent, ni cookie dans le journal', !str_contains($raw, '203.0.113') && !str_contains($raw, '127.0.0.1') && !str_contains($raw, 'Mozilla')
            && !str_contains($raw, 'Chrome') && !str_contains($raw, Session::NAME));
        $log = (string) (glob($copy . '/data/ext/visits/*.php')[0] ?? '');
        $web = $visitor->req('GET', '/data/ext/visits/' . basename($log));
        check('journal protégé : fichier PHP qui s’arrête aussitôt, illisible depuis le web', str_starts_with((string) file_get_contents($log), "<?php exit; ?>\n")
            && ($web['status'] !== 200 || !str_contains($web['body'], 'google.com')));

        // Écran de l'administration.
        $page = $c->req('GET', '/gestion/x/visits');
        check('écran Visites : total, familles de sources, assistants IA et pages d’arrivée', $page['status'] === 200 && str_contains($page['body'], 'Arrivées sur le site')
            && str_contains($page['body'], 'Assistants IA') && str_contains($page['body'], 'Moteurs de recherche') && str_contains($page['body'], 'ChatGPT') && str_contains($page['body'], 'Perplexity')
            && str_contains($page['body'], '<meter') && str_contains($page['body'], 'data-height=') && str_contains($page['body'], 'href="' . $article . '"'));
        check('écran Visites : famille « Accès direct ou source inconnue », qui dit contenir des robots non déclarés', str_contains($page['body'], 'Accès direct ou source inconnue')
            && str_contains($page['body'], 'robots qui ne se déclarent pas'));
        check('écran Visites : dit ce qui est noté et ce qui ne l’est pas', str_contains($page['body'], 'le jour et l’heure (sans les minutes)')
            && str_contains($page['body'], 'ni adresse IP, ni navigateur, ni cookie, ni identifiant'));
        check('écran Visites : sans attribut style (CSP de l’administration), valeurs du journal échappées', !preg_match('~<[^>]+\sstyle="~', $page['body'])
            && !str_contains($page['body'], '<script>alert'));
        check('écran Visites : période choisie (7, 30, 90 jours ; par semaine au-delà de 45 jours)', $c->req('GET', '/gestion/x/visits?days=7')['status'] === 200
            && str_contains($c->req('GET', '/gestion/x/visits?days=999')['body'], 'aria-current="page">30 jours')
            && str_contains($c->req('GET', '/gestion/x/visits?days=90')['body'], 'Arrivées par semaine') && str_contains($page['body'], 'Arrivées par jour'));
        check('menu de l’administration : entrée Visites', str_contains($c->req('GET', '/gestion/')['body'], 'href="/gestion/x/visits"'));

        // Droits d'accès : droit Contenus (rédacteur compris), jamais sans connexion.
        $anon = client($port)->req('GET', '/gestion/x/visits');
        $users = json_decode(substr((string) file_get_contents($copy . '/data/users.php'), strlen(Store::GUARD)), true);
        $users['ed1'] = ['id' => 'ed1', 'name' => 'Rédac Visites', 'email' => 'redac-visites@example.com', 'role' => 'editor', 'pass' => password_hash('Mot-de-passe-redac-1', PASSWORD_DEFAULT),
            'ver' => 1, 'created' => time(), 'slug' => 'redac-visites', 'lang' => 'fr', 'must_change' => false, 'totp' => ['on' => false, 'secret' => '', 'last' => 0, 'recovery' => []]];
        file_put_contents($copy . '/data/users.php', Store::GUARD . json_encode($users));
        $editor = client($port);
        $editor->login('redac-visites@example.com', 'Mot-de-passe-redac-1');
        check('droits d’accès : écran refusé sans connexion, ouvert à un rédacteur (droit Contenus)', $anon['status'] === 302 && !str_contains($anon['body'], 'Arrivées')
            && str_contains($editor->req('GET', '/gestion/x/visits')['body'], 'Arrivées sur le site'));

        // Plafond du jour : au-delà, index.php n'écrit plus rien et le site répond toujours.
        $kept = (string) file_get_contents($log);
        foreach (glob($copy . '/data/ext/visits/*.php') ?: [] as $file) {
            file_put_contents($file, str_repeat('x', Visits::MAX_DAY));
        }
        $full = $visit('/', $google);
        usleep(300000);
        clearstatcache();
        check('journal du jour plein (256 Ko) : plus rien n’est ajouté, le site répond toujours', $full['status'] === 200 && filesize($log) === Visits::MAX_DAY
            && max(array_map('filesize', glob($copy . '/data/ext/visits/*.php') ?: [])) === Visits::MAX_DAY);
        file_put_contents($log, $kept);

        // Désactiver : plus rien n'est noté, le journal reste (désactiver ne détruit rien).
        $c->req('POST', '/gestion/extensions', $c->token($c->req('GET', '/gestion/extensions')['body']) + ['action' => 'deactivate', 'id' => 'visits']);
        $visit('/', $google);
        $after = $visit('/', $google);
        usleep(300000);
        check('fonction désactivée : plus rien n’est noté ni remis à index.php, le journal est gardé, l’écran disparaît', $after['status'] === 200 && !str_contains($runtime(), 'visits')
            && (string) file_get_contents($log) === $kept && $c->req('GET', '/gestion/x/visits')['status'] === 404);
    } finally {
        proc_terminate($server);
        exec('rm -rf ' . escapeshellarg($copy));
    }
}
