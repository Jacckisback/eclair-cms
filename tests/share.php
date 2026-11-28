<?php
// SPDX-License-Identifier: AGPL-3.0-only
// Copyright (c) 2026 Thierry Gustin
/**
 * Lien d'aperçu partageable d'un contenu non publié (inclus par tests/run.php) : jeton dont seule l'empreinte est gardée,
 * même 404 que le site pour tout ce qui n'est pas un lien valide, page jamais mise en cache ni indexée, aucune session ni
 * cookie, limite de tentatives par réseau, et rien d'autre que ce contenu.
 */
declare(strict_types=1);

use Eclair\Backup;
use Eclair\Share;
use Eclair\Store;

(static function (array $argv): void {
    section('Aperçu partagé : liens (unitaire)');
    $read = static fn (string $file): array => json_decode(Store::strip((string) @file_get_contents($file)), true) ?: [];
    $disk = ECLAIR_DATA . '/shares.php';
    $token = static fn (array $link): string => (string) substr((string) strrchr((string) ($link['url'] ?? ''), '/'), 1);
    Store::delete('shares');

    $a = Share::create('aaaaaaaaaa');
    $ta = $token($a);
    $raw = (string) file_get_contents($disk);
    check('lien : /_eclair/preview/<jeton de 32 octets en hexadécimal>, échéance en clair', preg_match('~/_eclair/preview/[a-f0-9]{64}$~D', $a['url']) === 1
        && $a['until'] === 'Lien actif jusqu’au ' . fmt_date((int) $read($disk)[0]['expires'], 'fr', true) . '.', json_encode($a));
    check('disque : l’empreinte SHA-256 du jeton, jamais le jeton', str_contains($raw, hash('sha256', $ta)) && !str_contains($raw, $ta)
        && str_starts_with($raw, Store::GUARD) && (fileperms($disk) & 0777) === 0600);
    $one = $read($disk);
    check('lien valable 7 jours', count($one) === 1 && abs((int) $one[0]['expires'] - time() - 604800) <= 2 && $one[0]['id'] === 'aaaaaaaaaa');
    $b = Share::create('aaaaaaaaaa');
    $two = $read($disk);
    check('un seul lien par contenu : le nouveau remplace l’ancien', count($two) === 1 && $two[0]['hash'] === hash('sha256', $token($b)) && $token($b) !== $ta);
    check('deux jetons jamais identiques', count(array_unique(array_map(static fn (int $i): string => $token(Share::create('cccccccccc')), range(1, 5)))) === 5);
    check('éditeur : « Lien actif jusqu’au… » pour ce contenu seulement', Share::until('aaaaaaaaaa') === $b['until'] && Share::until('zzzzzzzzzz') === '');
    check('sauvegarde : jamais les liens d’aperçu', is_file($disk) && !in_array('data/shares.php', array_keys(Backup::files()), true));

    // Liens expirés : ignorés, puis retirés du fichier à la première occasion (éditeur ouvert, lien créé ou révoqué).
    $old = ['id' => 'dddddddddd', 'hash' => hash('sha256', 'ancien'), 'expires' => time() - 5];
    file_put_contents($disk, Store::GUARD . json_encode(array_merge([$old, 'pas un lien', ['id' => 7]], $read($disk))));
    Store::forget();
    check('lien expiré : inactif', Share::until('dddddddddd') === '');
    Store::forget();
    check('liens expirés ou illisibles purgés du fichier', !str_contains((string) file_get_contents($disk), hash('sha256', 'ancien')) && count($read($disk)) === 2);

    // Nombre de liens borné : les plus anciens laissent leur place.
    for ($i = 0; $i < 203; $i++) {
        Share::create('n' . $i);
    }
    $many = $read($disk);
    check('au plus 200 liens gardés, les plus récents', count($many) === 200 && !in_array('aaaaaaaaaa', array_column($many, 'id'), true)
        && end($many)['id'] === 'n202', (string) count($many));
    Share::revoke('n202');
    check('révocation : le lien quitte le fichier', !in_array('n202', array_column($read($disk), 'id'), true) && count($read($disk)) === 199);
    foreach (array_column($read($disk), 'id') as $id) {
        Share::revoke((string) $id);
    }
    check('plus aucun lien : plus de fichier', !is_file($disk));
    Store::forget();
    $events = implode("\n", array_map(static fn (array $r): string => (string) json_encode($r), Eclair\Log::read('security', 600)));
    check('journal de sécurité : création et révocation notées, jamais le jeton', str_contains($events, '"share_created"') && str_contains($events, '"share_revoked"')
        && str_contains($events, '"content":"aaaaaaaaaa"') && !str_contains($events, $ta) && !str_contains($events, $token($b)));

    // Page d'aperçu refermée : bandeau, ni canonical ni version Markdown, robots écartés, aucune adresse d'origine transmise.
    $page = "<html lang=\"fr\"><head>\n<title>T</title>\n<link rel=\"canonical\" href=\"https://exemple.fr/blog/secret\">\n<meta name=\"robots\" content=\"noindex, follow\">\n"
        . "<meta property=\"og:url\" content=\"https://exemple.fr/blog/secret\">\n<link rel=\"alternate\" type=\"text/markdown\" href=\"/blog/secret.md\">\n</head>\n"
        . "<body class=\"is-post\" data-id=\"abc\">\n<main>Texte</main></body></html>";
    [$sealed, $headers] = Share::seal($page, ['Content-Type: text/html; charset=utf-8', 'Cache-Control: no-store', 'Referrer-Policy: strict-origin-when-cross-origin', 'X-Frame-Options: SAMEORIGIN']);
    check('page refermée : ni canonical, ni og:url, ni version Markdown', !str_contains($sealed, 'canonical') && !str_contains($sealed, 'og:url') && !str_contains($sealed, '.md'));
    check('page refermée : robots écartés, origine jamais transmise', str_contains($sealed, '<meta name="robots" content="noindex, nofollow">')
        && str_contains($sealed, '<meta name="referrer" content="no-referrer">') && !str_contains($sealed, 'noindex, follow'));
    check('page refermée : bandeau juste après <body>', (bool) preg_match('~<body class="is-post" data-id="abc">\n<p class="preview-note" role="note">[^<]+</p>\n<main>~', $sealed), $sealed);
    check('en-têtes : Referrer-Policy remplacée (une seule), X-Robots-Tag ajouté', count(preg_grep('~^Referrer-Policy:~', $headers)) === 1
        && in_array('Referrer-Policy: no-referrer', $headers, true) && in_array('X-Robots-Tag: noindex, nofollow', $headers, true)
        && in_array('Cache-Control: no-store', $headers, true) && in_array('X-Frame-Options: SAMEORIGIN', $headers, true), implode(' | ', $headers));
    foreach (['fr' => 'Aperçu', 'es' => 'Vista previa', 'en' => 'Preview', 'de' => 'Vorschau', 'it' => 'Anteprima', 'pt' => 'Pré-visualização'] as $lang => $word) {
        check("bandeau traduit ($lang)", str_starts_with(Eclair\Theme::t('preview_note', $lang), $word . ($lang === 'fr' ? ' :' : ':')));
    }

    if (in_array('--unit', $argv, true)) {
        return;
    }

    section('Aperçu partagé : intégration HTTP');
    [$copy, $port, $server] = serve('share');
    try {
        $origin = 'http://127.0.0.1:' . $port;
        $c = client($port);
        $form = $c->req('GET', '/');
        $c->req('POST', '/', $c->token($form['body']) + [
            'ui' => 'fr', 'site_name' => 'Atelier Partage', 'site_tagline' => 'Test', 'site_lang' => 'fr', 'site_type' => 'business',
            'user_name' => 'Camille Test', 'user_email' => 'camille@example.com', 'user_pass' => 'Un-mot-de-passe-solide', 'index' => '1', 'ai' => 'open', 'admin_path' => 'gestion',
        ], ['Accept: application/json']);
        $c->login('camille@example.com', 'Un-mot-de-passe-solide');
        preg_match('/"csrf":"([a-f0-9]+)"/', $c->req('GET', '/gestion/')['body'], $m);
        $json = ['Accept: application/json', 'Content-Type: application/json'];
        $auth = array_merge($json, ['X-CSRF-Token: ' . ($m[1] ?? '')]);
        $api = static fn (string $path, array $data): array => json_decode($c->req('POST', '/gestion/api/' . $path, (string) json_encode($data), $auth)['body'], true) ?: [];
        $shares = $copy . '/data/shares.php';
        $path = static fn (array $res): string => (string) parse_url((string) ($res['url'] ?? ''), PHP_URL_PATH);
        // Les visites refusées comptent pour la limite du réseau (toujours 127.0.0.1 ici) : compteurs remis à zéro entre les parties.
        $calm = static function () use ($copy): void {
            array_map('unlink', glob($copy . '/data/limits/*.php') ?: []);
        };
        $v = client($port);
        $home = $v->req('GET', '/');
        $unknown = $v->req('GET', '/_eclair/preview/' . str_repeat('g', 64));
        check('aucun lien : aucune adresse d’aperçu, aucun fichier de liens', $unknown['status'] === 404 && !is_file($shares)
            && $v->req('GET', '/_eclair/preview/' . str_repeat('a', 64))['status'] === 404 && !is_file($shares));
        $calm();

        $text = 'Paragraphe confidentiel du brouillon numéro un.';
        $draft = $api('save', ['type' => 'post', 'title' => 'Brouillon secret Alpha', 'status' => 'draft', 'blocks' => [['type' => 'paragraph', 'text' => $text]]]);
        $other = $api('save', ['type' => 'post', 'title' => 'Autre brouillon Oméga', 'status' => 'draft', 'blocks' => [['type' => 'paragraph', 'text' => 'Texte du second brouillon, jamais partagé.']]]);
        $id = (string) ($draft['item']['id'] ?? '');
        $publicPath = (string) ($draft['path'] ?? '');
        check('brouillons créés, hors ligne', $id !== '' && ($draft['visible'] ?? true) === false && $v->req('GET', $publicPath)['status'] === 404);

        // Création : session, jeton CSRF, même origine, droit « content ».
        $body = (string) json_encode(['id' => $id]);
        $anon = client($port)->req('POST', '/gestion/api/share', $body, $json);
        check('création sans session : 401, rien de créé', $anon['status'] === 401 && !is_file($shares));
        check('création sans jeton CSRF : 419', $c->req('POST', '/gestion/api/share', $body, $json)['status'] === 419 && !is_file($shares));
        check('création avec un faux jeton CSRF : 419', $c->req('POST', '/gestion/api/share', $body, array_merge($json, ['X-CSRF-Token: ' . str_repeat('0', 64)]))['status'] === 419);
        check('création depuis un autre site : 419', $c->req('POST', '/gestion/api/share', $body, array_merge($auth, ['Sec-Fetch-Site: cross-site']))['status'] === 419
            && $c->req('POST', '/gestion/api/share', $body, array_merge($auth, ['Origin: https://evil.example']))['status'] === 419 && !is_file($shares));
        check('création par GET : route inconnue', $c->req('GET', '/gestion/api/share?id=' . $id, [], ['Accept: application/json'])['status'] === 404 && !is_file($shares));
        check('contenu inconnu : 404, rien de créé', $c->req('POST', '/gestion/api/share', '{"id":"0000000000"}', $auth)['status'] === 404
            && $c->req('POST', '/gestion/api/share', '{"id":"../site"}', $auth)['status'] === 404 && $c->req('POST', '/gestion/api/share', '{"id":["' . $id . '"]}', $auth)['status'] === 404
            && $c->req('POST', '/gestion/api/share', '{}', $auth)['status'] === 404 && $c->req('POST', '/gestion/api/share', '{"id":"' . $id . '","off":true}', $auth)['status'] === 200 && !is_file($shares));
        $link = $api('share', ['id' => $id]);
        $tok = (string) substr($path($link), 17);
        check('lien créé : adresse du site, jeton de 64 chiffres hexadécimaux, échéance', ($link['ok'] ?? false) === true && str_starts_with((string) $link['url'], $origin . '/_eclair/preview/')
            && preg_match('~^[a-f0-9]{64}$~D', $tok) === 1, json_encode($link));
        $stored = $read($shares);
        // L'échéance est affichée à l'heure du site (son fuseau), pas à celle de ce processus.
        $zone = date_default_timezone_get();
        date_default_timezone_set((string) ($read($copy . '/data/site.php')['timezone'] ?? '') ?: 'UTC');
        $announced = 'Lien actif jusqu’au ' . fmt_date((int) ($stored[0]['expires'] ?? 0), 'fr', true) . '.';
        date_default_timezone_set($zone);
        check('échéance annoncée : celle du lien, dans sept jours, à l’heure du site', ($link['until'] ?? '') === $announced && abs((int) ($stored[0]['expires'] ?? 0) - time() - 604800) <= 5,
            json_encode($link) . ' ≠ ' . $announced);
        check('disque : empreinte seule, fichier privé', count($stored) === 1 && $stored[0]['hash'] === hash('sha256', $tok) && $stored[0]['id'] === $id
            && (fileperms($shares) & 0777) === 0600 && array_keys($stored[0]) === ['id', 'hash', 'expires']);
        $found = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($copy, FilesystemIterator::SKIP_DOTS)) as $file) {
            if (str_starts_with((string) $file, $copy . '/data') || str_starts_with((string) $file, $copy . '/cache')) {
                if (str_contains((string) file_get_contents((string) $file), $tok)) {
                    $found[] = (string) $file;
                }
            }
        }
        check('le jeton n’est écrit nulle part (données, journaux, sessions, cache)', $found === [], implode(' ', $found));
        $editor = $c->req('GET', '/gestion/edit/' . $id)['body'];
        check('éditeur : action « Partager l’aperçu », échéance du lien en cours, jamais son adresse', str_contains($editor, 'id="share-new"') && str_contains($editor, 'Partager l’aperçu')
            && str_contains($editor, 'Lien actif jusqu') && !str_contains($editor, $tok) && str_contains($editor, 'id="share-off"'));
        check('éditeur d’un contenu sans lien : aucune échéance', str_contains($c->req('GET', '/gestion/edit/' . $other['item']['id'])['body'], '"share":""'));

        // Rédacteur (droit « content ») : peut partager, comme il peut modifier.
        $users = $read($copy . '/data/users.php');
        $users['ed1'] = ['id' => 'ed1', 'name' => 'Rédac', 'email' => 'redac@example.com', 'role' => 'editor', 'pass' => password_hash('Mot-de-passe-redac-1', PASSWORD_DEFAULT),
            'ver' => 1, 'created' => time(), 'slug' => 'redac', 'lang' => 'en', 'must_change' => false, 'totp' => ['on' => false, 'secret' => '', 'last' => 0, 'recovery' => []]];
        file_put_contents($copy . '/data/users.php', Store::GUARD . json_encode($users));
        $e = client($port);
        $e->login('redac@example.com', 'Mot-de-passe-redac-1');
        preg_match('/"csrf":"([a-f0-9]+)"/', $e->req('GET', '/gestion')['body'], $em);
        $byEditor = json_decode($e->req('POST', '/gestion/api/share', (string) json_encode(['id' => $other['item']['id']]), array_merge($json, ['X-CSRF-Token: ' . ($em[1] ?? '')]))['body'], true) ?: [];
        check('rédacteur : lien créé, échéance dans sa langue', ($byEditor['ok'] ?? false) === true && str_starts_with((string) ($byEditor['until'] ?? ''), 'Link active until '), json_encode($byEditor));
        $e->req('POST', '/gestion/api/share', (string) json_encode(['id' => $other['item']['id'], 'off' => true]), array_merge($json, ['X-CSRF-Token: ' . ($em[1] ?? '')]));
        check('rédacteur : lien révoqué, l’autre lien intact', count($read($shares)) === 1 && $read($shares)[0]['id'] === $id);

        // Visite sans session.
        $before = sessions($copy);
        $guest = client($port);
        $r = $guest->req('GET', $path($link));
        check('aperçu affiché sans session : le brouillon, dans le thème du site', $r['status'] === 200 && str_contains($r['body'], 'Brouillon secret Alpha') && str_contains($r['body'], $text)
            && str_contains($r['body'], 'class="site-header"') && str_contains($r['body'], '<article class="content post">'), (string) $r['status']);
        check('bandeau « Aperçu : ce contenu n’est pas publié », en tête de page', (bool) preg_match('~<body[^>]*>\s*<p class="preview-note" role="note">Aperçu\x{00A0}: ce contenu n’est pas publié</p>~u', $r['body']));
        check('aucun cookie posé, aucune session créée', !isset($r['headers']['set-cookie']) && sessions($copy) === $before);
        $stale = $guest->req('GET', $path($link), [], ['Cookie: eclair_sid=' . str_repeat('ab', 20) . '; eclair_ft=' . str_repeat('c', 32)]);
        check('cookie de session périmé ou inventé : ignoré, aucun cookie renvoyé', $stale['status'] === 200 && !isset($stale['headers']['set-cookie']) && sessions($copy) === $before);
        $asAdmin = $c->req('GET', $path($link));
        check('personne connectée : même page, sa session n’est ni lue ni renouvelée', $asAdmin['status'] === 200 && !isset($asAdmin['headers']['set-cookie']) && $asAdmin['body'] === $r['body']);

        // En-têtes.
        $h = $r['headers'];
        check('jamais mise en cache : Cache-Control no-store', ($h['cache-control'] ?? '') === 'no-store' && !isset($h['x-cache']) && !isset($h['expires']));
        check('X-Robots-Tag : noindex, nofollow', ($h['x-robots-tag'] ?? '') === 'noindex, nofollow');
        $rawHeaders = array_map('strtolower', (array) @get_headers($origin . $path($link)));
        check('Referrer-Policy : no-referrer, une seule fois', ($h['referrer-policy'] ?? '') === 'no-referrer' && count(preg_grep('~^referrer-policy:~', $rawHeaders)) === 1
            && count(preg_grep('~^(x-robots-tag|cache-control|content-security-policy):~', $rawHeaders)) === 3, implode(' | ', $rawHeaders));
        $policy = static fn (string $csp): string => (string) preg_replace("~ 'sha256-[A-Za-z0-9+/=]+'~", '', $csp);
        check('même politique de sécurité que les pages publiques (aux empreintes près)', ($h['content-security-policy'] ?? '') !== ''
            && $policy($h['content-security-policy']) === $policy($home['headers']['content-security-policy'] ?? '-'), $h['content-security-policy'] ?? '');
        foreach (['x-content-type-options', 'x-frame-options', 'permissions-policy', 'cross-origin-opener-policy'] as $name) {
            check("même en-tête $name que les pages publiques", isset($h[$name]) && $h[$name] === ($home['headers'][$name] ?? null));
        }
        preg_match('~<style>(.*?)</style>~s', $r['body'], $st);
        check('style du bandeau dans la feuille de la page, autorisée par son empreinte', str_contains($st[1] ?? '', '.preview-note{')
            && str_contains($h['content-security-policy'], "style-src 'self' 'sha256-" . base64_encode(hash('sha256', $st[1] ?? '', true)) . "'") && !preg_match('~\sstyle="~', $r['body']));
        check('pages publiques : feuille de style inchangée (aucun style de bandeau)', !str_contains($home['body'], 'preview-note'));
        check('aucune règle de chargement anticipé, script-src sans empreinte', !str_contains($r['body'], 'speculationrules') && str_contains($h['content-security-policy'], "script-src 'self';")
            && str_contains($home['body'], 'speculationrules'));
        check('aucun script écrit dans la page', preg_match_all('~<script(?![^>]*\bsrc=)(?![^>]*type="application/ld\+json")~', $r['body']) === 0);
        check('balise robots noindex, nofollow ; origine jamais transmise', str_contains($r['body'], '<meta name="robots" content="noindex, nofollow">')
            && str_contains($r['body'], '<meta name="referrer" content="no-referrer">') && substr_count($r['body'], '<meta name="robots"') === 1);
        check('ni adresse canonique, ni og:url, ni version Markdown annoncée', !str_contains($r['body'], 'rel="canonical"') && !str_contains($r['body'], 'og:url') && !str_contains($r['body'], 'text/markdown'));
        check('le jeton ne figure nulle part dans la page', !str_contains($r['body'], $tok) && !str_contains($r['body'], '_eclair/preview'));
        check('aucune donnée de l’administration dans la page', !str_contains($r['body'], '/gestion') && !str_contains($r['body'], 'csrf') && !str_contains($r['body'], 'camille@example.com'));
        $head = array_map('strtolower', (array) @get_headers($origin . $path($link), false, stream_context_create(['http' => ['method' => 'HEAD']])));
        check('HEAD : mêmes en-têtes', str_contains($head[0] ?? '', '200') && in_array('cache-control: no-store', $head, true) && in_array('referrer-policy: no-referrer', $head, true)
            && in_array('x-robots-tag: noindex, nofollow', $head, true) && !preg_grep('~^set-cookie:~', $head), implode(' | ', $head));
        $again = $guest->req('GET', $path($link));
        $cached = [];
        foreach (glob($copy . '/cache/pages/*') ?: [] as $file) {
            if (str_contains((string) file_get_contents($file), 'Brouillon secret Alpha') || str_contains((string) file_get_contents($file), 'preview-note')) {
                $cached[] = basename($file);
            }
        }
        check('cache de pages : l’aperçu n’y entre jamais', $again['status'] === 200 && !isset($again['headers']['x-cache']) && $cached === [] && !is_file($copy . '/cache/pages/' . md5($path($link))));
        $tricks = $guest->req('GET', $path($link) . '?edit=1&preview=1');
        check('paramètres ajoutés à l’adresse : même page, jamais le mode Visuel de l’administration', $tricks['status'] === 200 && $tricks['body'] === $r['body']
            && !str_contains($tricks['body'], 'visual.js') && !str_contains($tricks['body'], 'theme-preview.js') && ($tricks['headers']['cache-control'] ?? '') === 'no-store');
        check('autres méthodes : refusées comme partout sur le site', $guest->req('POST', $path($link), ['x' => '1'])['status'] === 405 && $guest->req('DELETE', $path($link))['status'] === 405
            && $guest->req('POST', '/inconnue', ['x' => '1'])['status'] === 405);

        // Rien d'autre que ce contenu.
        $otherId = (string) $other['item']['id'];
        check('aucun autre brouillon dans la page', !str_contains($r['body'], 'Oméga') && !str_contains($r['body'], $otherId));
        check('le lien ne donne accès à aucun autre brouillon', $guest->req('GET', (string) $other['path'])['status'] === 404
            && !str_contains($guest->req('GET', $path($link) . '?id=' . $otherId . '&p=' . $otherId)['body'], 'Oméga')
            && $guest->req('GET', $path($link) . '/' . $otherId)['status'] === 404 && $guest->req('GET', '/_eclair/preview/' . $otherId)['status'] === 404);
        $adminTry = $guest->req('GET', '/gestion/preview/' . $otherId, [], ['Referer: ' . $link['url']]);
        check('le lien n’ouvre ni l’administration ni son aperçu', $adminTry['status'] === 302 && str_contains($adminTry['headers']['location'] ?? '', '/gestion/login')
            && $guest->req('GET', '/_eclair/edit/' . $id)['status'] === 404 && $guest->req('GET', '/gestion/edit/' . $id)['status'] === 302);
        $calm();

        // Hors du plan du site, de llms.txt, des flux, de la recherche, de la version Markdown.
        foreach (['/sitemap.xml', '/llms.txt', '/llms-full.txt', '/feed.xml', '/robots.txt', '/', '/blog', '/recherche?q=secret', '/recherche?q=confidentiel', '/recherche?q=Alpha'] as $listing) {
            $out = $v->req('GET', $listing);
            check("$listing : ni le brouillon ni son lien", $out['status'] === 200 && !str_contains($out['body'], 'Brouillon secret') && !str_contains($out['body'], 'du brouillon numéro un')
                && !str_contains($out['body'], '_eclair/preview') && !str_contains($out['body'], $tok) && !str_contains($out['body'], $id), (string) $out['status']);
        }
        check('aucune version Markdown : ni du lien, ni du brouillon', $v->req('GET', $path($link) . '.md')['status'] === 404 && $v->req('GET', $publicPath . '.md')['status'] === 404);
        check('recherche interne : le texte du brouillon n’est pas dans l’index', !str_contains((string) @file_get_contents($copy . '/data/search.php'), 'confidentiel'));
        $calm();

        // Version enregistrée au moment de la visite.
        $api('save', ['id' => $id, 'type' => 'post', 'title' => 'Brouillon secret Alpha', 'status' => 'draft', 'blocks' => [['type' => 'paragraph', 'text' => 'Seconde version, retravaillée ce matin.']]]);
        $fresh = $guest->req('GET', $path($link));
        check('brouillon modifié : le lien montre la version enregistrée, plus l’ancienne', $fresh['status'] === 200 && str_contains($fresh['body'], 'Seconde version, retravaillée ce matin.')
            && !str_contains($fresh['body'], 'numéro un'));
        $en = $api('save', ['type' => 'page', 'title' => 'English draft page', 'lang' => 'en', 'status' => 'draft', 'blocks' => [['type' => 'paragraph', 'text' => 'Draft text in English.']]]);
        $enLink = $api('share', ['id' => $en['item']['id']]);
        $enPage = $guest->req('GET', $path($enLink));
        check('bandeau dans la langue du contenu (anglais)', $enPage['status'] === 200 && str_contains($enPage['body'], '<p class="preview-note" role="note">Preview: this content is not published</p>')
            && str_contains($enPage['body'], '<html lang="en">') && str_contains($enPage['body'], 'Draft text in English.'));

        // Jetons faux, tronqués, trop longs : la page 404 du site, à l'octet près.
        $same = static function (array $x, string $px, array $y, string $py): bool {
            $drop = static fn (array $h): array => array_diff_key($h, ['date' => 1, 'etag' => 1]);
            return $x['status'] === 404 && $y['status'] === 404 && str_replace($px, '', $x['body']) === str_replace($py, '', $y['body']) && $drop($x['headers']) == $drop($y['headers']);
        };
        $calm();
        $site404 = '/_eclair/preview/' . str_repeat('g', 64); // jamais un jeton (pas hexadécimal) : réponse du site pour une adresse inconnue
        $ref = $v->req('GET', $site404);
        $wrong = '/_eclair/preview/' . hash('sha256', 'faux');
        check('jeton inconnu : même réponse 404 que n’importe quelle adresse inconnue', $same($v->req('GET', $wrong), $wrong, $ref, $site404) && ($ref['headers']['cache-control'] ?? '') === 'no-store');
        $near = '/_eclair/preview/' . substr($tok, 0, 63) . ($tok[63] === '0' ? '1' : '0');
        check('jeton faux d’un seul caractère : même 404', $same($v->req('GET', $near), $near, $ref, $site404));
        $short = '/_eclair/preview/' . substr($tok, 0, 63);
        $long = '/_eclair/preview/' . $tok . '0';
        check('jeton tronqué : 404 du site', $v->req('GET', $short)['status'] === 404 && $same($v->req('GET', $short . 'g'), $short . 'g', $ref, $site404));
        check('jeton trop long : 404 du site', $v->req('GET', $long)['status'] === 404 && $v->req('GET', '/_eclair/preview/' . $tok . $tok)['status'] === 404
            && $v->req('GET', '/_eclair/preview/' . $tok . '%0a')['status'] === 404 && $v->req('GET', '/_eclair/preview/' . $tok . '%00')['status'] === 404
            && $v->req('GET', '/_eclair/preview')['status'] === 404 && $v->req('GET', '/_eclair/preview/' . $tok . '/x')['status'] === 404);
        check('empreinte présentée à la place du jeton : 404', $v->req('GET', '/_eclair/preview/' . hash('sha256', $tok))['status'] === 404);
        $upper = $v->req('GET', '/_eclair/preview/' . strtoupper($tok));
        check('jeton en majuscules : traité comme toute adresse en majuscules (redirection du site), jamais servi tel quel', $upper['status'] === 301
            && ($upper['headers']['cache-control'] ?? '') === 'no-store');
        $calm();

        // Remplacement : un seul lien actif par contenu.
        $link2 = $api('share', ['id' => $id]);
        $tok2 = (string) substr($path($link2), 17);
        $gone = $v->req('GET', $path($link));
        check('nouveau lien : l’ancien répond la 404 du site', $tok2 !== $tok && $same($gone, $path($link), $ref, $site404) && $guest->req('GET', $path($link2))['status'] === 200
            && count(array_filter($read($shares), static fn (array $l): bool => $l['id'] === $id)) === 1 && !str_contains((string) file_get_contents($shares), hash('sha256', $tok)));

        // Révocation.
        check('révocation sans jeton CSRF : refusée', $c->req('POST', '/gestion/api/share', (string) json_encode(['id' => $id, 'off' => true]), $json)['status'] === 419
            && $guest->req('GET', $path($link2))['status'] === 200);
        $off = $api('share', ['id' => $id, 'off' => true]);
        check('lien révoqué : la 404 du site, empreinte retirée du disque', ($off['ok'] ?? false) === true && !isset($off['url']) && $same($v->req('GET', $path($link2)), $path($link2), $ref, $site404)
            && !str_contains((string) file_get_contents($shares), hash('sha256', $tok2)));
        check('éditeur après révocation : plus d’échéance', str_contains($c->req('GET', '/gestion/edit/' . $id)['body'], '"share":""'));
        $calm();

        // Expiration : sept jours, puis l'adresse n'existe plus ; le lien expiré quitte le fichier à la première occasion.
        $link3 = $api('share', ['id' => $id]);
        $tok3 = (string) substr($path($link3), 17);
        check('lien neuf : valable', $guest->req('GET', $path($link3))['status'] === 200);
        $age = static function (string $hash, int $expires) use ($shares, $read): void {
            file_put_contents($shares, Store::GUARD . json_encode(array_map(static fn (array $l): array => $l['hash'] === $hash ? ['expires' => $expires] + $l : $l, $read($shares))));
        };
        $age(hash('sha256', $tok3), time() + 30);
        check('à quelques secondes de l’échéance : encore valable', $guest->req('GET', $path($link3))['status'] === 200);
        $age(hash('sha256', $tok3), time() - 1);
        check('lien expiré : la 404 du site', $same($v->req('GET', $path($link3)), $path($link3), $ref, $site404));
        check('éditeur : lien expiré ni annoncé ni gardé sur le disque', str_contains($c->req('GET', '/gestion/edit/' . $id)['body'], '"share":""')
            && !str_contains((string) file_get_contents($shares), hash('sha256', $tok3)));
        $calm();

        // Contenu programmé : aperçu jusqu'à sa parution, puis adresse publique.
        $soon = $api('save', ['type' => 'post', 'title' => 'Article programmé Delta', 'status' => 'published', 'date' => date('Y-m-d\TH:i', time() + 86400),
            'blocks' => [['type' => 'paragraph', 'text' => 'Texte qui paraîtra demain.']]]);
        $soonLink = $api('share', ['id' => $soon['item']['id']]);
        $soonPage = $guest->req('GET', $path($soonLink));
        check('contenu programmé : aperçu avec bandeau tant qu’il n’est pas paru', ($soon['visible'] ?? true) === false && $soonPage['status'] === 200
            && str_contains($soonPage['body'], 'Texte qui paraîtra demain.') && str_contains($soonPage['body'], 'preview-note') && $v->req('GET', (string) $soon['path'])['status'] === 404);

        // Produit d'une boutique fermée (hors ligne, comme un brouillon) : même aperçu, mêmes protections.
        $mug = $api('save', ['type' => 'product', 'title' => 'Tasse en grès Kappa', 'status' => 'published', 'blocks' => [['type' => 'paragraph', 'text' => 'Tournée à la main.']],
            'product' => ['price' => '19.90']]);
        $mugLink = $api('share', ['id' => $mug['item']['id']]);
        $mugPage = $guest->req('GET', $path($mugLink));
        check('produit hors ligne (boutique fermée) : aperçu avec bandeau, robots écartés, sans canonical', ($mug['visible'] ?? true) === false && $mugPage['status'] === 200
            && str_contains($mugPage['body'], 'Tasse en grès Kappa') && str_contains($mugPage['body'], 'preview-note') && str_contains($mugPage['body'], 'is-product')
            && str_contains($mugPage['body'], '<meta name="robots" content="noindex, nofollow">') && !str_contains($mugPage['body'], 'rel="canonical"')
            && ($mugPage['headers']['cache-control'] ?? '') === 'no-store' && ($mugPage['headers']['referrer-policy'] ?? '') === 'no-referrer', (string) $mugPage['status']);
        $api('delete', ['id' => $mug['item']['id']]);

        // Publication : le lien encore valable mène à l'adresse publique ; dépublié, il montre de nouveau l'aperçu.
        $link4 = $api('share', ['id' => $id]);
        $pub = $api('save', ['id' => $id, 'type' => 'post', 'title' => 'Brouillon secret Alpha', 'status' => 'published', 'blocks' => [['type' => 'paragraph', 'text' => 'Version publiée.']]]);
        $red = $guest->req('GET', $path($link4));
        check('contenu publié : le lien redirige (302) vers l’adresse publique', ($pub['visible'] ?? false) === true && $red['status'] === 302
            && ($red['headers']['location'] ?? '') === $pub['path'] && $red['body'] === '', $red['status'] . ' ' . ($red['headers']['location'] ?? ''));
        check('redirection : jamais en cache, jeton jamais transmis, pas de cookie', ($red['headers']['cache-control'] ?? '') === 'no-store' && ($red['headers']['referrer-policy'] ?? '') === 'no-referrer'
            && ($red['headers']['x-robots-tag'] ?? '') === 'noindex, nofollow' && !isset($red['headers']['set-cookie']));
        $public = $v->req('GET', (string) $pub['path']);
        check('page publique : ni bandeau, ni jeton, mise en cache normale', $public['status'] === 200 && !str_contains($public['body'], 'preview-note') && !str_contains($public['body'], '_eclair/preview')
            && str_contains($public['body'], 'rel="canonical"') && ($v->req('GET', (string) $pub['path'])['headers']['x-cache'] ?? '') === 'HIT');
        check('éditeur d’un contenu en ligne : partage masqué par l’interface, lien toujours annoncé', str_contains($c->req('GET', '/gestion/edit/' . $id)['body'], '"visible":true'));
        $api('save', ['id' => $id, 'type' => 'post', 'title' => 'Brouillon secret Alpha', 'status' => 'draft', 'blocks' => [['type' => 'paragraph', 'text' => 'Retour en brouillon.']]]);
        $back = $guest->req('GET', $path($link4));
        check('contenu dépublié : le lien encore valable montre de nouveau l’aperçu, la page publique disparaît', $back['status'] === 200 && str_contains($back['body'], 'Retour en brouillon.')
            && str_contains($back['body'], 'preview-note') && $v->req('GET', (string) $pub['path'])['status'] === 404);

        // Suppression du contenu.
        $del = $api('delete', ['id' => $id]);
        check('contenu supprimé : la 404 du site, lien retiré du disque', ($del['ok'] ?? false) === true && $same($v->req('GET', $path($link4)), $path($link4), $ref, $site404)
            && !in_array($id, array_column($read($shares), 'id'), true));
        // Fichier du contenu retiré à la main (FTP) : le lien resté dans le fichier ne montre rien non plus.
        $enId = (string) $en['item']['id'];
        rename($copy . '/data/content/' . $enId . '.php', $copy . '/data/content/' . $enId . '.bak');
        check('fichier du contenu disparu : 404', $v->req('GET', $path($enLink))['status'] === 404);
        rename($copy . '/data/content/' . $enId . '.bak', $copy . '/data/content/' . $enId . '.php');
        $calm();
        check('fichier revenu : lien de nouveau valable (il n’avait pas été révoqué)', $guest->req('GET', $path($enLink))['status'] === 200);

        // Limite de tentatives par réseau : dix adresses refusées en dix minutes, puis un quart d'heure de blocage.
        settings($copy, ['security' => ['proxy' => 'HTTP_X_REAL_IP']]);
        $calm();
        $from = static fn (string $ip): array => ['X-Real-IP: ' . $ip];
        $codes = [];
        $cookies = 0;
        $open = sessions($copy);
        for ($i = 0; $i < 11; $i++) {
            // Avec un cookie de session inventé : le refus, noté au journal au onzième, n'ouvre aucune session.
            $try = $v->req('GET', '/_eclair/preview/' . hash('sha256', 'essai' . $i), [], array_merge($from('198.51.100.7'), ['Cookie: eclair_sid=' . str_repeat('cd', 20)]));
            $codes[] = $try['status'];
            $cookies += isset($try['headers']['set-cookie']) ? 1 : 0;
        }
        check('onze jetons inconnus : onze 404', $codes === array_fill(0, 11, 404), implode(',', $codes));
        check('refus et blocage : aucun cookie posé, aucune session ouverte', $cookies === 0 && sessions($copy) === $open);
        $blocked = $v->req('GET', $path($enLink), [], $from('198.51.100.7'));
        check('réseau bloqué : même un lien valide répond la 404 du site', $same($blocked, $path($enLink), $v->req('GET', $site404, [], $from('198.51.100.7')), $site404));
        $elsewhere = $v->req('GET', $path($enLink), [], $from('203.0.113.50'));
        check('le lien reste valide pour les autres réseaux', $elsewhere['status'] === 200 && str_contains($elsewhere['body'], 'Draft text in English.'));
        $limits = count(glob($copy . '/data/limits/*.php') ?: []);
        for ($i = 0; $i < 25; $i++) {
            $v->req('GET', $path($enLink), [], $from('203.0.113.50'));
        }
        check('visites valides : aucun compteur, jamais de blocage', count(glob($copy . '/data/limits/*.php') ?: []) === $limits && $v->req('GET', $path($enLink), [], $from('203.0.113.50'))['status'] === 200);
        $log = (string) file_get_contents($copy . '/data/logs/security.php');
        check('journal de sécurité : blocage noté une fois, avec le réseau', substr_count($log, '"share_blocked"') === 1 && str_contains($log, '"ip":"198.51.100.7"'));
        check('journal de sécurité : créations et révocations, par leur auteur', substr_count($log, '"share_created"') >= 6 && substr_count($log, '"share_revoked"') >= 3
            && str_contains($log, '"content":"' . $id . '"') && str_contains($log, 'camille@example.com') && str_contains($log, 'redac@example.com'));
        $leaks = array_filter([$tok, $tok2, $tok3, substr($path($link4), 17), substr($path($enLink), 17), substr($path($soonLink), 17)], static fn (string $t): bool => str_contains($log, $t)
            || str_contains((string) @file_get_contents($copy . '/data/logs/errors.php'), $t));
        check('journaux : aucun jeton', $leaks === []);
        $calm();
        check('blocage levé : le lien répond de nouveau', $v->req('GET', $path($enLink), [], $from('198.51.100.7'))['status'] === 200);
        settings($copy, ['security' => ['proxy' => '']]);

        // Le jeton n'est écrit dans aucun journal, même par le chemin rapide (robots IA) ou quand le rendu échoue.
        $tokEn = (string) substr($path($enLink), 17);
        $aiDir = $copy . '/data/ai-journal';
        @mkdir($aiDir, 0700);
        $v->req('GET', '/');
        file_put_contents($copy . '/cache/runtime.php', Store::GUARD . json_encode(['ai' => $aiDir, 'ai_re' => '~ChatGPT-User|Claude-User~i'] + $read($copy . '/cache/runtime.php')));
        $bot = ['User-Agent: Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; ChatGPT-User/1.0; +https://openai.com/bot'];
        $v->req('GET', '/blog', [], $bot);
        $byBot = $v->req('GET', $path($enLink), [], $bot);
        foreach (['/_eclair/preview/' . strtoupper($tokEn), '/_eclair//preview/' . $tokEn, '/%5Feclair/preview/' . $tokEn . '/', '/index.php/_eclair/preview/' . $tokEn, $path($enLink) . '?x=1'] as $variant) {
            $v->req('GET', $variant, [], $bot);
        }
        $aiLog = (string) @file_get_contents($aiDir . '/' . gmdate('Y-m') . '.php');
        check('robots IA : la visite d’une page publique est notée, celle d’un aperçu jamais (ni ses variantes d’adresse)', $byBot['status'] === 200
            && str_contains($aiLog, "\tChatGPT-User\t/blog\n") && substr_count($aiLog, "\n") === 2 && stripos($aiLog, $tokEn) === false && stripos($aiLog, 'eclair') === false, $aiLog);
        $calm();
        $frail = $api('save', ['type' => 'page', 'title' => 'Page au fichier abîmé', 'status' => 'draft', 'blocks' => [['type' => 'paragraph', 'text' => 'Texte.']]]);
        $frailLink = $api('share', ['id' => $frail['item']['id']]);
        $tokFrail = (string) substr($path($frailLink), 17);
        file_put_contents($copy . '/data/content/' . $frail['item']['id'] . '.php', Store::GUARD . json_encode(['id' => $frail['item']['id'], 'blocks' => []]));
        $failed = $guest->req('GET', $path($frailLink));
        $errors = (string) @file_get_contents($copy . '/data/logs/errors.php');
        check('rendu en échec (fichier du contenu incomplet) : erreur notée sans le jeton', $failed['status'] >= 500 && !str_contains($failed['body'], 'Texte.')
            && str_contains($errors, '/_eclair/preview/…') && !str_contains($errors, $tokFrail) && !str_contains($failed['body'], $tokFrail), $failed['status'] . ' ' . substr($errors, -300));
        $api('delete', ['id' => $frail['item']['id']]);

        // Site en HTTPS : jamais d'aperçu en clair.
        settings($copy, ['security' => ['https' => true]]);
        $clear = $guest->req('GET', $path($enLink));
        check('site en HTTPS, visite en clair : redirigée comme toute page du site, aucun contenu servi', $clear['status'] === 301 && $clear['body'] === ''
            && $guest->req('GET', '/')['status'] === 301 && ($clear['headers']['cache-control'] ?? '') === 'no-store');
        check('site en HTTPS : aperçu servi en HTTPS', $guest->req('GET', $path($enLink), [], ['X-Forwarded-Proto: https'])['status'] === 200);
        settings($copy, ['security' => ['https' => false]]);

        // Sauvegarde : les liens n'y sont jamais.
        $names = static function (string $zipFile): array {
            $zip = new ZipArchive();
            $out = [];
            if ($zip->open($zipFile) === true) {
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $out[] = (string) $zip->getNameIndex($i);
                }
                $zip->close();
            }
            return $out;
        };
        $page = $c->req('GET', '/gestion/security');
        $backup = $c->req('POST', '/gestion/backup', $c->token($page['body']) + ['confirm_password' => 'Un-mot-de-passe-solide']);
        $tmp = (string) tempnam(sys_get_temp_dir(), 'bk');
        file_put_contents($tmp, $backup['body']);
        $inZip = $names($tmp);
        @unlink($tmp);
        check('sauvegarde téléchargée : contenus présents, liens d’aperçu absents', is_file($shares) && in_array('data/index.php', $inZip, true) && !in_array('data/shares.php', $inZip, true), implode(' ', array_slice($inZip, 0, 6)));
    } finally {
        proc_terminate($server);
        exec('rm -rf ' . escapeshellarg($copy));
    }
})($argv);
