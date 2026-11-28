<?php
// SPDX-License-Identifier: AGPL-3.0-only
// Copyright (c) 2026 Thierry Gustin
/**
 * Audit du site entier (SiteAudit, inclus par tests/run.php) : pages orphelines, liens internes cassés, expressions-clés en
 * double, liens reçus et donnés par contenu ; résultat gardé et invalidé quand le site change ; plafonds des gros sites ;
 * écran « Liens internes » et carte du tableau de bord. Les verdicts sont comparés à ce que le site répond vraiment
 * (chaque adresse demandée, et un parcours du site depuis l'accueil).
 */
declare(strict_types=1);

use Eclair\Aliases;
use Eclair\Categories;
use Eclair\Content;
use Eclair\Menus;
use Eclair\Redirects;
use Eclair\Settings;
use Eclair\SiteAudit;
use Eclair\Store;

(static function (array $argv): void {
    section('Audit du site : expression-clé comparée (casse, accents, espaces, pluriels simples)');
    check('casse, accents, espaces et ponctuation', SiteAudit::keyword('  Entretien   Vélo-Électrique ') === SiteAudit::keyword('entretien velo electrique')
        && SiteAudit::keyword('Chaussure de running !') === 'chaussure de running');
    check('pluriels simples : « s » et « x » finals d’un mot de plus de trois lettres', SiteAudit::keyword('Chaussures de Running') === SiteAudit::keyword('chaussure de running')
        && SiteAudit::keyword('Vélos électriques') === SiteAudit::keyword('vélo électrique') && SiteAudit::keyword('tuyaux') === SiteAudit::keyword('tuyau')
        && SiteAudit::keyword('bus') === 'bus' && SiteAudit::keyword('Le Mans') === 'le man' && SiteAudit::keyword('mans') === SiteAudit::keyword('man'));
    check('expressions différentes non confondues ; autre alphabet comparé tel quel', SiteAudit::keyword('vélo électrique') !== SiteAudit::keyword('vélo de route')
        && SiteAudit::keyword('Купить  Велосипед') === 'купить велосипед' && SiteAudit::keyword('München', 'de') === 'muenchen');

    /* ─────────────────────────── Site d'essai (dans ce processus) ─────────────────────────── */
    $author = ['id' => 'auditauteur', 'role' => 'admin', 'name' => 'Camille Audit', 'email' => 'audit@example.com'];
    $fresh = static function (): void {
        Content::forget();
        Store::forget();
        Settings::forget();
    };
    $loaded = static function (): bool {
        $p = new ReflectionProperty(Content::class, 'index');
        $p->setAccessible(true);
        return $p->getValue() !== null;
    };
    $wipe = static function () use ($fresh): void {
        foreach (['content', 'revisions', 'redirects-index', 'redirect-hits'] as $dir) {
            exec('rm -rf ' . escapeshellarg(ECLAIR_DATA . '/' . $dir));
        }
        Store::write('index', []);
        Store::write('search', []);
        foreach (['index-lite', 'menus', 'redirects', 'aliases', 'categories'] as $name) {
            Store::delete($name);
        }
        SiteAudit::forget();
        $fresh();
    };
    $wipe();
    Settings::installed() || Settings::save(['lang' => 'fr']);
    $before = ['home' => Settings::get('home'), 'url' => Settings::get('url'), 'blog' => ['enabled' => Settings::get('blog.enabled')], 'shop' => ['enabled' => (bool) Settings::get('shop.enabled')],
        'search' => Settings::get('search')];
    Settings::save(['home' => '', 'url' => 'https://audit.example', 'blog' => ['enabled' => true], 'shop' => ['enabled' => false], 'search' => true]);

    $p = static fn (string $html): array => ['type' => 'paragraph', 'text' => $html];
    $a = static fn (string $href): string => '<a href="' . $href . '">lien</a> ';
    $n = 0;
    // Dates décroissantes : l'ordre de création est l'ordre « du plus récent au plus ancien ».
    $save = static function (array $data) use ($author, &$n): array {
        return Content::save($data + ['type' => 'page', 'status' => 'published', 'lang' => 'fr', 'date' => date('Y-m-d H:i:s', time() - 3600 * ++$n),
            'blocks' => [['type' => 'paragraph', 'text' => 'Texte du contenu « ' . ($data['title'] ?? '') . ' ».']]], $author);
    };
    $cat = Categories::save(['name' => 'Conseils', 'kind' => 'post']);
    $home = $save(['title' => 'Accueil audit', 'blocks' => [
        ['type' => 'hero', 'title' => 'Bienvenue', 'text' => '', 'button' => '', 'url' => '/hero-sans-bouton', 'button2' => 'Voir', 'url2' => '/services'],
        $p($a('/Contact/') . $a('https://audit.example/a-propos?utm_source=x#equipe') . $a('#haut') . $a('mailto:a@b.fr') . $a('tel:+33102030405') . $a('https://autre.example/x')
            . $a('//audit.example/services') . $a('https://www.audit.example/contact') . $a('?page=2')),
        ['type' => 'code', 'code' => '<a href="/dans-le-code">exemple</a>', 'lang' => 'html'],
    ]]);
    $services = $save(['title' => 'Services', 'blocks' => [$p($a('/blog/guide-a') . $a('/2019/ancienne-page') . $a('/2019/ancienne-page/'))]]);
    $contact = $save(['title' => 'Contact', 'blocks' => [$p('Écris-nous.'), ['type' => 'contact', 'title' => '', 'button' => '']]]);
    $privacy = $save(['title' => 'Confidentialité', 'slug' => 'confidentialite']);
    $about = $save(['title' => 'À propos', 'tgroup' => 'groupeaudit', 'seo' => ['keyword' => 'atelier vélo']]);
    $aboutEn = $save(['title' => 'About', 'lang' => 'en', 'tgroup' => 'groupeaudit', 'seo' => ['keyword' => 'Atelier Vélo']]);
    $tarifs = $save(['title' => 'Tarifs']);
    $ileA = $save(['title' => 'Île A', 'slug' => 'ile-a', 'blocks' => [$p($a('/ile-b'))]]);
    $ileB = $save(['title' => 'Île B', 'slug' => 'ile-b', 'blocks' => [$p($a('/ile-a'))]]);
    $merci = $save(['title' => 'Merci', 'seo' => ['noindex' => true]]);
    $copie = $save(['title' => 'Copie', 'seo' => ['canonical' => 'https://autre.example/original']]);
    $old = $save(['title' => 'Ancienne page', 'route' => '/2019/ancienne-page/']);
    $parent = $save(['title' => 'Offres', 'slug' => 'offres']);
    $child = $save(['title' => 'Offre d’hiver', 'slug' => 'offres/hiver']);
    $draft = $save(['title' => 'Offre secrète', 'slug' => 'offre-secrete', 'status' => 'draft']);
    $sched = $save(['type' => 'post', 'title' => 'Bientôt', 'slug' => 'bientot', 'date' => date('Y-m-d H:i:s', time() + 86400)]);
    $brokenLinks = ['/blog/inconnu' => 'not_found', '/offre-secrete' => 'draft', '/blog/bientot' => 'scheduled', '/vieille' => 'not_found', '/?p=99' => 'not_found',
        '/blog/inconnu.md' => 'not_found', '/blog/conseils/page/9' => 'not_found', '/media/2020/absent.pdf' => 'not_found', 'www.exemple.fr' => 'not_found'];
    $guideA = $save(['type' => 'post', 'title' => 'Guide A', 'slug' => 'guide-a', 'category' => $cat['id'], 'seo' => ['keyword' => 'Chaussures de Running'], 'blocks' => [
        $p(implode('', array_map($a, array_keys($brokenLinks)))),
        $p($a('/ancienne') . $a('/?p=12') . $a('/blog/guide-b.md') . $a('/feed.xml') . $a('/sitemap.xml') . $a('/blog/conseils') . $a('/blog/page/1') . $a('/assets/site/site.js')
            . $a('/recherche?q=x') . $a('guide-b') . $a('/blog/guide-a#section') . $a('/offres/hiver') . $a('/index.php/contact') . $a('/accueil-audit') . $a('/BLOG/Guide-B/')),
    ]]);
    $guideB = $save(['type' => 'post', 'title' => 'Guide B', 'slug' => 'guide-b', 'seo' => ['keyword' => 'chaussure  de running']]);
    $guideC = $save(['type' => 'post', 'title' => 'Guide C', 'slug' => 'guide-c', 'lang' => 'en', 'seo' => ['keyword' => 'Chaussure de running']]);
    $guideD = $save(['type' => 'post', 'title' => 'Guide D', 'slug' => 'guide-d']);
    Redirects::add('/ancienne', '/services', false);
    Redirects::add('/vieille', '/disparue', false);
    Aliases::add(['p:12' => '/a-propos']);
    Menus::save('main', [['type' => 'content', 'id' => $services['id'], 'label' => ''], ['type' => 'blog', 'id' => '', 'label' => '']]);
    Menus::save('footer', [['type' => 'link', 'id' => '', 'label' => 'Vieux lien', 'url' => '/menu-casse'], ['type' => 'link', 'id' => '', 'label' => 'Ailleurs', 'url' => 'https://autre.example/'],
        ['type' => 'content', 'id' => $draft['id'], 'label' => '']]);
    Settings::save(['home' => $home['id']]);
    $online = 18;

    section('Audit du site : résultat, sans lire l’index complet ni garder de contenu en mémoire');
    $fresh();
    check('rien de gardé : summary() renvoie null, sans rien calculer ni écrire', SiteAudit::summary() === null && !is_file(ECLAIR_DATA . '/audit.php') && !is_file(ECLAIR_DATA . '/audit-detail.php'));
    $r = SiteAudit::run();
    $memo = new ReflectionProperty(Store::class, 'memo');
    $memo->setAccessible(true);
    check('calculé à partir de l’index léger, contenus lus un par un (aucun gardé en mémoire)', $loaded() === false && $r['cached'] === false
        && array_filter(array_keys($memo->getValue()), static fn (string $k): bool => str_starts_with($k, 'content/') || $k === 'audit-detail') === []);
    check('forme du résultat : clés annoncées, dans l’ordre', array_keys($r) === ['version', 'generated', 'cached', 'ms', 'total', 'analyzed', 'limited', 'counts', 'broken', 'orphans',
        'unlinked', 'cannibalization', 'no_keyword', 'no_outgoing', 'contents'] && $r['version'] === 1 && is_int($r['ms']) && abs($r['generated'] - time()) < 5
        && array_keys($r['counts']) === ['broken', 'broken_links', 'orphans', 'unlinked', 'cannibalized', 'no_keyword', 'no_outgoing'], json_encode(array_keys($r)));
    check('tous les contenus en ligne analysés (ni brouillon ni contenu programmé)', $r['total'] === $online && $r['analyzed'] === $online && $r['limited'] === false
        && count($r['contents']) === $online, $r['total'] . ' / ' . $r['analyzed']);
    $by = static fn (array $list): array => array_column($list, null, 'id');
    $ids = static fn (array $list): array => array_map('strval', array_column($list, 'id'));
    $same = static function (array $got, array $want): bool {
        sort($got);
        sort($want);
        return $got === array_map('strval', $want);
    };
    $c = $by($r['contents']);
    check('chaque contenu porte identifiant, titre, adresse, type, langue, liens reçus et donnés', array_keys($r['contents'][0]) === ['id', 'title', 'path', 'type', 'lang', 'in', 'out']
        && $c[$guideA['id']] === ['id' => $guideA['id'], 'title' => 'Guide A', 'path' => '/blog/guide-a', 'type' => 'post', 'lang' => 'fr', 'in' => 1, 'out' => 8]
        && $c[$home['id']]['path'] === '/' && $c[$old['id']]['path'] === '/2019/ancienne-page/' && $c[$aboutEn['id']]['lang'] === 'en', json_encode($c[$guideA['id']] ?? null));
    check('contenus rendus du plus récent au plus ancien', $ids($r['contents'])[0] === $home['id'] && $ids($r['contents'])[$online - 1] === $guideD['id']);

    section('Audit du site : liens internes cassés');
    $b = $by($r['broken']);
    $found = array_column($b[$guideA['id']]['links'] ?? [], 'reason', 'url');
    check('un contenu aux liens cassés : chaque lien cassé, avec sa raison', $found == $brokenLinks && $b[$guideA['id']]['count'] === count($brokenLinks), json_encode($found, JSON_UNESCAPED_SLASHES));
    $targets = array_column($b[$guideA['id']]['links'] ?? [], 'target', 'url');
    check('lien vers un brouillon ou un contenu programmé : le contenu visé est désigné', ($targets['/offre-secrete'] ?? '') === $draft['id'] && ($targets['/blog/bientot'] ?? '') === $sched['id']
        && ($targets['/blog/inconnu'] ?? 'x') === '');
    check('redirection vers une page disparue : cassé ; redirection vers une page en ligne, ancienne adresse à paramètres connue : valides',
        isset($found['/vieille'], $found['/?p=99']) && !isset($found['/ancienne']) && !isset($found['/?p=12']));
    check('version .md, flux, plan du site, catégorie, page 1 du blog, fichier présent, recherche, adresse relative : valides', array_intersect_key($found, array_flip(['/blog/guide-b.md',
        '/feed.xml', '/sitemap.xml', '/blog/conseils', '/blog/page/1', '/assets/site/site.js', '/recherche?q=x', 'guide-b', '/index.php/contact', '/accueil-audit', '/BLOG/Guide-B/'])) === []);
    check('ancre, paramètres, « / » final, majuscules, adresse absolue ou sans protocole vers le site, avec ou sans www : valides',
        !isset($b[$home['id']]) && !isset($b[$services['id']]) && $c[$home['id']]['out'] === 3 && $c[$services['id']]['out'] === 2);
    check('e-mail, téléphone, autre site, ancre seule, lien cité dans du code, bouton de bannière sans texte : ni comptés ni cassés', $c[$home['id']]['out'] === 3 && $r['counts']['broken'] === 2);
    $menu = array_values(array_filter($r['broken'], static fn (array $it): bool => $it['type'] === 'menu'));
    check('menu : lien personnalisé cassé signalé (ni le lien vers un autre site, ni l’entrée vers un brouillon, que le site n’affiche pas)', count($menu) === 1 && $menu[0]['menu'] === 'footer'
        && $menu[0]['id'] === '' && array_column($menu[0]['links'], 'url') === ['/menu-casse'] && $r['broken'][0]['type'] === 'menu', json_encode($menu));
    check('nombres : 2 sources (un contenu, un menu), 10 liens cassés', $r['counts']['broken'] === 2 && $r['counts']['broken_links'] === count($brokenLinks) + 1, json_encode($r['counts']));

    section('Audit du site : pages orphelines, contenus cités par aucun texte');
    check('orphelines : la page que rien ne cite, et les deux pages qui ne se citent qu’entre elles', $same($ids($r['orphans']), [$tarifs['id'], $ileA['id'], $ileB['id']])
        && $r['counts']['orphans'] === 3, json_encode(array_column($r['orphans'], 'title'), JSON_UNESCAPED_UNICODE));
    $o = $by($r['orphans']);
    check('…leurs liens reçus disent pourquoi (0 : aucun lien ; 1 : citée seulement par une orpheline)', $o[$tarifs['id']]['in'] === 0 && $o[$ileA['id']]['in'] === 1 && $o[$ileB['id']]['in'] === 1);
    check('jamais orphelins : accueil, page d’un menu, page citée par un texte, traduction (« Lire en… »), adresse exacte citée avec ou sans « / » final',
        array_intersect($ids($r['orphans']), [$home['id'], $services['id'], $contact['id'], $about['id'], $aboutEn['id'], $old['id'], $child['id']]) === []);
    check('page exclue des moteurs (noindex, adresse canonique ailleurs) : jamais signalée', array_intersect([(string) $merci['id'], (string) $copie['id']],
        array_merge($ids($r['orphans']), $ids($r['unlinked']), $ids($r['no_keyword']), $ids($r['no_outgoing']))) === [] && isset($c[$merci['id']], $c[$copie['id']]));
    check('articles listés par le blog, page de confidentialité d’un formulaire de contact, page parente d’une sous-page : atteints, mais cités par aucun texte',
        $same($ids($r['unlinked']), [$privacy['id'], $parent['id'], $guideC['id'], $guideD['id']]) && $r['counts']['unlinked'] === 4, json_encode(array_column($r['unlinked'], 'title'), JSON_UNESCAPED_UNICODE));
    check('traduction : citée par sa version d’origine, jamais comptée « sans lien » ; article cité par un texte non plus', !in_array((string) $aboutEn['id'], $ids($r['unlinked']), true)
        && $c[$aboutEn['id']]['in'] === 0 && !in_array((string) $guideA['id'], $ids($r['unlinked']), true) && !in_array((string) $guideB['id'], $ids($r['unlinked']), true));
    check('liens reçus : redirection, ancienne adresse à paramètres, adresse de la page d’accueil et lien vers soi-même comptés à leur place', $c[$services['id']]['in'] === 2
        && $c[$about['id']]['in'] === 2 && $c[$contact['id']]['in'] === 2 && $c[$home['id']]['in'] === 1 && $c[$guideB['id']]['in'] === 1 && $c[$old['id']]['in'] === 1
        && $c[$guideA['id']]['in'] === 1, json_encode([$c[$services['id']]['in'], $c[$about['id']]['in'], $c[$contact['id']]['in'], $c[$home['id']]['in'], $c[$guideB['id']]['in']]));

    section('Audit du site : expressions-clés en double, contenus à compléter');
    $g = $r['cannibalization'];
    check('même expression (casse, espaces, pluriel), même langue : un doublon, le contenu le plus cité d’abord', count($g) === 1 && $r['counts']['cannibalized'] === 1 && $g[0]['lang'] === 'fr'
        && $g[0]['count'] === 2 && SiteAudit::keyword($g[0]['keyword']) === 'chaussure de running' && $ids($g[0]['items']) === [(string) $guideA['id'], (string) $guideB['id']]
        && array_keys($g[0]['items'][0]) === ['id', 'title', 'path', 'type', 'lang', 'in', 'out'], json_encode($g, JSON_UNESCAPED_UNICODE));
    check('même expression dans une autre langue, ou entre les traductions d’un même contenu : pas un doublon',
        !in_array((string) $guideC['id'], $ids($g[0]['items'] ?? []), true) && !in_array((string) $about['id'], array_merge(...array_map(static fn (array $x): array => $ids($x['items']), $g)), true));
    check('sans expression-clé : chaque contenu indexable qui n’en a pas', $same($ids($r['no_keyword']), [$home['id'], $services['id'], $contact['id'], $privacy['id'], $tarifs['id'], $ileA['id'],
        $ileB['id'], $old['id'], $parent['id'], $child['id'], $guideD['id']]) && $r['counts']['no_keyword'] === 11, json_encode(array_column($r['no_keyword'], 'title'), JSON_UNESCAPED_UNICODE));
    check('sans lien sortant : les articles qui ne mènent nulle part (une page courte n’est pas concernée)', $same($ids($r['no_outgoing']), [$guideB['id'], $guideC['id'], $guideD['id']])
        && $r['counts']['no_outgoing'] === 3);
    $longPage = $save(['title' => 'Longue page', 'blocks' => [$p(str_repeat('Un mot après l’autre, sans jamais citer une autre page. ', 40))]]);
    $r2 = SiteAudit::run();
    check('…une page de plus de 300 mots sans lien, elle, est signalée (et orpheline, puisque rien ne la cite)', in_array((string) $longPage['id'], $ids($r2['no_outgoing']), true)
        && in_array((string) $longPage['id'], $ids($r2['orphans']), true) && $r2['cached'] === false);
    Content::delete($longPage['id']);

    section('Audit du site : résultat gardé, invalidé quand le site change');
    $fresh();
    $first = SiteAudit::run();
    $fresh();
    $again = SiteAudit::run();
    check('deuxième appel : résultat relu, identique (mêmes clés, mêmes types, même ordre), sans calcul', $first['cached'] === false && $again['cached'] === true
        && $again === array_merge($first, ['cached' => true]), json_encode([$first['cached'], $again['cached']]));
    $fresh();
    $s = SiteAudit::summary();
    check('summary() : date, nombres et état du résultat gardé, sans le détail', $s === ['generated' => $first['generated'], 'stale' => false, 'total' => $online, 'analyzed' => $online,
        'limited' => false, 'counts' => $first['counts']], json_encode($s));
    $head = filemtime(ECLAIR_DATA . '/audit.php') . '.' . fileinode(ECLAIR_DATA . '/audit.php');
    $stale = static function () use ($fresh, &$head): bool {
        $fresh();
        $s = SiteAudit::summary();
        clearstatcache();
        // Périmé, mais ni recalculé ni réécrit par summary().
        return ($s['stale'] ?? null) === true && filemtime(ECLAIR_DATA . '/audit.php') . '.' . fileinode(ECLAIR_DATA . '/audit.php') === $head;
    };
    $renew = static function () use ($fresh, &$head): array {
        $fresh();
        $r = SiteAudit::run();
        clearstatcache();
        $head = filemtime(ECLAIR_DATA . '/audit.php') . '.' . fileinode(ECLAIR_DATA . '/audit.php');
        return $r;
    };
    // Lien cassé corrigé dans un contenu (même seconde, même taille d'index possible) : l'index est réécrit, le résultat périmé.
    $fixed = Content::get($guideA['id']);
    $fixed['blocks'][0]['text'] = str_replace('/blog/inconnu"', '/blog/guide-d"', $fixed['blocks'][0]['text']);
    Content::save($fixed, $author);
    $wasStale = $stale();
    $r3 = $renew();
    check('contenu enregistré : résultat périmé, recalculé au prochain appel (lien corrigé, article désormais cité)', $wasStale && $r3['cached'] === false
        && $r3['counts']['broken_links'] === $first['counts']['broken_links'] - 1 && !in_array((string) $guideD['id'], $ids($r3['unlinked']), true), json_encode($r3['counts']));
    Menus::save('footer', [['type' => 'content', 'id' => $tarifs['id'], 'label' => '']]);
    $wasStale = $stale();
    $r4 = $renew();
    check('menu modifié : périmé, puis la page ajoutée au menu n’est plus orpheline et le lien de menu cassé a disparu', $wasStale && $r4['cached'] === false
        && !in_array((string) $tarifs['id'], $ids($r4['orphans']), true) && array_filter($r4['broken'], static fn (array $it): bool => $it['type'] === 'menu') === []);
    Redirects::add('/disparue', '/tarifs', false);
    $wasStale = $stale();
    $r5 = $renew();
    check('redirection ajoutée : périmé, puis le lien qui menait nulle part est valide', $wasStale && $r5['cached'] === false
        && !in_array('/vieille', array_column($by($r5['broken'])[$guideA['id']]['links'], 'url'), true) && $by($r5['contents'])[$tarifs['id']]['in'] === 1);
    // Chaque modification du site vide le cache des pages et tire une nouvelle génération : elle périme aussi le résultat,
    // même si les fichiers de données gardaient taille, date et numéro (deux enregistrements dans la même seconde).
    \Eclair\Cache::purge();
    $wasStale = $stale();
    check('cache des pages vidé (toute modification du site le fait) : résultat périmé', $wasStale && $renew()['cached'] === false);
    $due = time() + 3;
    $soon = $save(['type' => 'post', 'title' => 'Dans un instant', 'slug' => 'dans-un-instant', 'date' => date('Y-m-d H:i:s', $due)]);
    $r6 = $renew();
    $fresh();
    $cachedBefore = SiteAudit::run()['cached'];
    // Sur une machine très chargée, la date a pu passer avant ces deux lectures : elles ne sont alors pas vérifiées.
    $inTime = time() < $due;
    while (time() <= $due) {
        usleep(200000);
    }
    $wasStale = $stale();
    $r7 = $renew();
    check('contenu programmé qui paraît : le résultat gardé ne vaut que jusqu’à sa date', (!$inTime || ($r6['total'] === $online && $cachedBefore === true)) && $wasStale
        && $r7['cached'] === false && $r7['total'] === $online + 1 && isset($by($r7['contents'])[$soon['id']]), json_encode([$inTime, $r6['total'], $cachedBefore, $wasStale, $r7['total']]));
    Content::delete($soon['id']);
    $renew();
    SiteAudit::forget();
    $fresh();
    check('forget() : plus rien de gardé', SiteAudit::summary() === null && !is_file(ECLAIR_DATA . '/audit-detail.php'));
    // Détail perdu ou d'un autre calcul que l'en-tête (écriture interrompue) : jamais rendu tel quel, tout est recalculé.
    $r8 = $renew();
    $detail = json_decode(Store::strip((string) file_get_contents(ECLAIR_DATA . '/audit-detail.php')), true);
    file_put_contents(ECLAIR_DATA . '/audit-detail.php', Store::GUARD . json_encode(['key' => 'autre'] + $detail));
    $fresh();
    $r9 = SiteAudit::run();
    check('détail qui ne correspond pas à l’en-tête : recalculé', $r8['cached'] === false && $r9['cached'] === false && $r9['counts'] === $r8['counts']);
    $read = static fn (string $name): array => (array) json_decode(Store::strip((string) file_get_contents(ECLAIR_DATA . '/' . $name . '.php')), true);
    check('fichiers gardés : protégés, en-tête minuscule (tout ce que lit le tableau de bord), détail à part', str_starts_with((string) file_get_contents(ECLAIR_DATA . '/audit.php'), Store::GUARD)
        && filesize(ECLAIR_DATA . '/audit.php') < 1000 && !isset($read('audit')['contents']) && count($read('audit-detail')['contents']) === $online
        && (fileperms(ECLAIR_DATA . '/audit.php') & 0777) === 0600);

    section('Audit du site : listes automatiques (blog, boutique) et leurs contenus');
    // Plus aucun menu ni texte ne mène au blog ni à un article : la liste est signalée une fois, pas chacun de ses articles.
    $plain = Content::get($services['id']);
    $plain['blocks'] = [$p('Nos services, sans lien.')];
    Content::save($plain, $author);
    Menus::save('main', [['type' => 'content', 'id' => $services['id'], 'label' => '']]);
    $r10 = $renew();
    $lists = array_values(array_filter($r10['orphans'], static fn (array $it): bool => $it['id'] === ''));
    check('blog que rien ne cite : signalé une fois parmi les orphelins (type « blog », nombre d’articles), ses articles restent « listés »', count($lists) === 1 && $lists[0]['type'] === 'blog'
        && $lists[0]['path'] === '/blog' && $lists[0]['count'] === 4 && $lists[0]['title'] === (string) Settings::get('blog.title')
        && array_intersect($ids($r10['orphans']), [(string) $guideA['id'], (string) $guideB['id'], (string) $guideC['id'], (string) $guideD['id']]) === []
        && in_array((string) $guideA['id'], $ids($r10['unlinked']), true), json_encode($lists, JSON_UNESCAPED_UNICODE));
    Settings::save(['blog' => ['enabled' => false]]);
    $r11 = $renew();
    check('blog désactivé : plus de liste, les articles que rien ne cite sont orphelins ; un lien vers le blog ou sa catégorie est cassé', array_filter($r11['orphans'], static fn (array $it): bool => $it['id'] === '') === []
        && in_array((string) $guideC['id'], $ids($r11['orphans']), true) && in_array('/blog/conseils', array_column($by($r11['broken'])[$guideA['id']]['links'], 'url'), true)
        && in_array('/feed.xml', array_column($by($r11['broken'])[$guideA['id']]['links'], 'url'), true));
    Settings::save(['blog' => ['enabled' => true], 'shop' => ['enabled' => true]]);
    $product = $save(['type' => 'product', 'title' => 'Tasse d’essai', 'slug' => 'tasse-essai', 'product' => ['price' => '12']]);
    $link = Content::get($services['id']);
    $link['blocks'] = [$p('Voir ' . $a('/blog') . $a(\Eclair\Shop::path() . '/tasse-essai') . $a(\Eclair\Shop::path() . '/page/1'))];
    Content::save($link, $author);
    $r12 = $renew();
    check('boutique et blog cités par un texte : plus de liste orpheline, produit et articles atteints, liens valides', array_filter($r12['orphans'], static fn (array $it): bool => $it['id'] === '') === []
        && isset($by($r12['contents'])[$product['id']]) && !in_array((string) $product['id'], $ids($r12['orphans']), true) && !isset($by($r12['broken'])[$services['id']])
        && $by($r12['contents'])[$services['id']]['out'] === 3, json_encode($by($r12['broken'])[$services['id']] ?? null));
    Settings::save(['shop' => ['enabled' => false]]);
    $r13 = $renew();
    $closed = array_column($by($r13['broken'])[$services['id']]['links'] ?? [], null, 'url');
    check('boutique fermée : le produit n’est plus analysé, les liens vers lui et vers le catalogue sont cassés (raison : boutique fermée)', !isset($by($r13['contents'])[$product['id']])
        && ($closed[\Eclair\Shop::path() . '/tasse-essai']['reason'] ?? '') === 'shop_closed' && ($closed[\Eclair\Shop::path() . '/tasse-essai']['target'] ?? '') === (string) $product['id']
        && ($closed[\Eclair\Shop::path() . '/page/1']['reason'] ?? '') === 'not_found' && count($closed) === 2, json_encode($closed));
    Content::delete($product['id']);
    // Site installé dans un sous-dossier : seules les adresses absolues de ce dossier sont celles du site.
    Settings::save(['url' => 'https://audit.example/dossier']);
    $sub = Content::get($services['id']);
    $sub['blocks'] = [$p($a('https://audit.example/dossier/tarifs') . $a('https://audit.example/dossier/inconnue') . $a('https://audit.example/ailleurs') . $a('https://audit.example:8443/dossier/x')
        . $a('/contact'))];
    Content::save($sub, $author);
    $r14 = $renew();
    check('site dans un sous-dossier : adresse absolue du dossier reconnue (valide ou cassée), le reste du domaine et un autre port sont un autre site',
        array_column($by($r14['broken'])[$services['id']]['links'] ?? [], 'url') === ['https://audit.example/dossier/inconnue'] && $by($r14['contents'])[$services['id']]['out'] === 2,
        json_encode($by($r14['broken'])[$services['id']] ?? null, JSON_UNESCAPED_SLASHES));
    Settings::save(['url' => 'https://audit.example']);

    section('Audit du site : plafonds des gros sites');
    $fresh();
    $capped = SiteAudit::run(true, 5);
    check('plafond : seuls les 5 contenus les plus récents sont lus, et le résultat le dit', $capped['analyzed'] === 5 && $capped['limited'] === true && $capped['total'] === $online
        && $ids($capped['contents']) === array_map('strval', [$home['id'], $services['id'], $contact['id'], $privacy['id'], $about['id']]), json_encode($ids($capped['contents'])));
    check('…les constats ne portent que sur eux (et sur la liste du blog, que plus rien ne cite)', array_diff(array_merge($ids($capped['orphans']), $ids($capped['unlinked']),
        $ids($capped['no_keyword'])), $ids($capped['contents'])) === [''] && $capped['counts']['orphans'] === count($capped['orphans']));
    $fresh();
    check('…summary() le dit aussi ; un appel sans plafond recalcule tout', SiteAudit::summary()['limited'] === true && SiteAudit::summary()['analyzed'] === 5
        && ($full = SiteAudit::run())['cached'] === false && $full['analyzed'] === $online && $full['limited'] === false);
    $timed = SiteAudit::run(true, null, 0.0);
    check('durée maximale atteinte : l’analyse s’arrête et se dit limitée (au moins un contenu lu)', $timed['limited'] === true && $timed['analyzed'] >= 1 && $timed['analyzed'] < $online, (string) $timed['analyzed']);
    check('plafonds déclarés : 10 000 contenus (celui d’un site), 20 secondes, 200 éléments par liste', SiteAudit::MAX_ITEMS === Content::MAX_ITEMS && SiteAudit::MAX_SECONDS === 20.0
        && SiteAudit::MAX_LIST === 200 && SiteAudit::run(true, 999999)['limited'] === false);
    // 260 articles de plus, écrits directement (comme un import) : listes coupées à 200, nombres exacts, mémoire bornée.
    for ($i = 1; $i <= 260; $i++) {
        // Identifiants tout en chiffres (un sur cent environ dans un vrai site) : PHP en fait des clés entières, le résultat les rend en texte.
        $id = sprintf('%010d', 4000000000 + $i);
        $at = time() - 86400 * 30 - $i * 60;
        $item = ['id' => $id, 'type' => 'post', 'status' => 'published', 'title' => 'Article en nombre ' . $i, 'slug' => 'article-en-nombre-' . $i, 'route' => '', 'lang' => 'fr', 'tgroup' => '',
            'blocks' => [['type' => 'paragraph', 'text' => 'Texte. <a href="/blog/absent-' . $i . '">cassé</a> <a href="/blog/article-en-nombre-' . ($i % 260 + 1) . '">suivant</a>']],
            'summary' => '', 'image' => '', 'category' => '', 'author' => 'auditauteur', 'created' => $at, 'date' => $at, 'updated' => $at,
            'seo' => ['title' => '', 'description' => '', 'keyword' => $i % 2 ? 'expression partagée' : '', 'canonical' => '', 'noindex' => false],
            'options' => ['hide_title' => false, 'toc' => 'auto', 'wide' => false, 'noads' => false], 'score' => ['seo' => 0, 'geo' => 0]];
        file_put_contents(ECLAIR_DATA . '/content/' . $id . '.php', Store::GUARD . json_encode($item, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
    Store::delete('index');
    $fresh();
    Content::reindex();
    $fresh();
    // Pointe de mémoire de ce calcul seul (PHP 8.2 et plus : la pointe du processus, montée par les tests précédents, est remise à zéro).
    $measured = function_exists('memory_reset_peak_usage');
    $measured && memory_reset_peak_usage();
    $baseline = memory_get_usage();
    $big = SiteAudit::run();
    $used = memory_get_peak_usage() - $baseline;
    check('gros site : 260 contenus de plus analysés, sans index complet ni contenu gardé en mémoire', $big['analyzed'] === $online + 260 && $big['limited'] === false && $loaded() === false
        && array_filter(array_keys($memo->getValue()), static fn (string $k): bool => str_starts_with($k, 'content/')) === [], (string) $big['analyzed']);
    $bigBroken = array_column($big['broken'], null, 'id');
    check('identifiants tout en chiffres : rendus en texte partout, constats à leur nom', array_filter(array_merge($big['contents'], $big['broken'], $big['no_keyword']),
        static fn (array $it): bool => !is_string($it['id'])) === [] && ($bigBroken['4000000001']['links'][0]['url'] ?? '') === '/blog/absent-1'
        && (array_column($big['contents'], null, 'id')['4000000002']['in'] ?? 0) === 1 && (array_column($big['contents'], null, 'id')['4000000002']['out'] ?? 0) === 1);
    check('liste de plus de 200 éléments coupée à 200, nombres exacts (les autres listes entières)', count($big['broken']) === 200 && $big['counts']['broken'] === $full['counts']['broken'] + 260
        && $big['counts']['broken_links'] === $full['counts']['broken_links'] + 260 && $big['counts']['no_keyword'] === $full['counts']['no_keyword'] + 130 && count($big['no_keyword']) === $big['counts']['no_keyword']
        && count($big['contents']) === $online + 260, json_encode($big['counts']));
    $shared = array_values(array_filter($big['cannibalization'], static fn (array $x): bool => SiteAudit::keyword($x['keyword']) === SiteAudit::keyword('expression partagée')));
    check('expression visée par 130 contenus : un seul constat, 20 contenus détaillés, nombre exact', count($shared) === 1 && $shared[0]['count'] === 130 && count($shared[0]['items']) === SiteAudit::MAX_GROUP
        && $big['cannibalization'][0] === $shared[0]);
    check('en-tête gardé toujours minuscule, quelle que soit la taille du site ; quelques Mo de mémoire pour 278 contenus', filesize(ECLAIR_DATA . '/audit.php') < 1000
        && (!$measured || $used < 8 * 1048576), filesize(ECLAIR_DATA . '/audit.php') . ' octets, ' . round($used / 1048576, 1) . ' Mo');

    // Ménage : le site d'essai disparaît, les réglages reviennent.
    Categories::delete($cat['id']);
    Settings::save($before);
    $wipe();

    /* ─────────────────────────── Écran, tableau de bord, droits (HTTP) ─────────────────────────── */
    if (in_array('--unit', $argv, true)) {
        return;
    }
    section('Liens internes : écran, tableau de bord, droits d’accès');
    $admin = (string) file_get_contents(ECLAIR_ROOT . '/app/lib/Admin.php');
    check('écran et relance réservés au droit « content »', str_contains($admin, "'GET /audit' => [AdminSite::class, 'audit', 'content']")
        && str_contains($admin, "'POST /audit' => [AdminSite::class, 'runAudit', 'content']"));
    [$copy, $port, $server] = serve('audit');
    $data = static fn (string $name): array => (array) json_decode(Store::strip((string) @file_get_contents($copy . '/data/' . $name . '.php')), true);
    try {
        $c = client($port);
        $form = $c->req('GET', '/');
        $c->req('POST', '/', $c->token($form['body']) + [
            'ui' => 'fr', 'site_name' => 'Atelier Audit', 'site_tagline' => 'Test', 'site_lang' => 'fr', 'site_type' => 'business',
            'user_name' => 'Camille Test', 'user_email' => 'camille@example.com', 'user_pass' => 'Un-mot-de-passe-solide', 'index' => '1', 'ai' => 'open', 'admin_path' => 'gestion',
        ], ['Accept: application/json']);
        $v = client($port);
        foreach (['/', '/blog', '/contact', '/sitemap.xml', '/introuvable'] as $path) {
            $v->req('GET', $path);
        }
        $anon = $v->req('GET', '/gestion/audit');
        $anonPost = $v->req('POST', '/gestion/audit');
        check('visiteur : écran et relance renvoyés à la connexion', $anon['status'] === 302 && str_contains($anon['headers']['location'] ?? '', '/gestion/login') && $anonPost['status'] === 302);
        check('pages publiques et tentatives sans session : aucune analyse lancée, rien d’écrit', !is_file($copy . '/data/audit.php') && !is_file($copy . '/data/audit-detail.php'));

        $c->login('camille@example.com', 'Un-mot-de-passe-solide');
        $dash = $c->req('GET', '/gestion/');
        preg_match('/"csrf":"([a-f0-9]+)"/', $dash['body'], $m);
        $csrf = (string) ($m[1] ?? '');
        check('tableau de bord, site jamais analysé : propose l’analyse, sans la lancer', str_contains($dash['body'], 'data-audit-card') && str_contains($dash['body'], 'href="/gestion/audit">Analyser</a>')
            && str_contains($dash['body'], 'vérifie tout ton site en un clic') && !is_file($copy . '/data/audit.php'));
        check('menu de l’administration : entrée « Liens internes »', (bool) preg_match('~<a href="/gestion/audit"[^>]*>.*?Liens internes~s', $dash['body']));

        $api = static fn (array $item): array => json_decode($c->req('POST', '/gestion/api/save', (string) json_encode($item),
            ['Accept: application/json', 'Content-Type: application/json', 'X-CSRF-Token: ' . $csrf])['body'], true) ?: [];
        $para = static fn (string $html): array => [['type' => 'paragraph', 'text' => $html]];
        $base = 'http://127.0.0.1:' . $port;
        // Adresses à vérifier : l'audit doit dire « cassé » exactement quand le site répond 404.
        $candidates = ['/', '/contact', '/contact/', '/Contact', '/contact?x=1#y', $base . '/a-propos', $base . '/a-propos/#equipe', '/blog', '/blog/', '/blog/page/1', '/blog/page/7',
            '/blog/premiers-pas-avec-eclair', '/blog/premiers-pas-avec-eclair.md', '/index.md', '/blog/inconnu.md', '/contact.md', '/feed.xml', '/sitemap.xml', '/robots.txt', '/llms.txt', '/llms-full.txt',
            '/products.xml', '/ads.txt', '/favicon.ico', '/recherche', '/recherche?q=atelier', '/blog/auteur/camille-test', '/blog/auteur/camille-test/page/1', '/blog/auteur/camille-test/page/3',
            '/blog/auteur/inconnu', '/blog/conseils-audit', '/blog/conseils-audit/page/2', '/blog/categorie-inconnue', '/introuvable', '/brouillon-secret', '/blog/article-programme',
            '/index.php/contact', '/index.php', '/accueil', '/assets/site/site.js', '/assets/site/absent.js', '/media/absent.png', '/gestion', '/gestion/login', '/ancienne-adresse', '/vers-le-vide',
            '/vers-ailleurs', '/?p=5', '/?p=7', '/?utm_source=lettre', '/boutique', '/offres-audit/hiver', '/2021/vieil-article/', '/2021/vieil-article', '/2021/VIEIL-ARTICLE/',
            '/app/bootstrap.php', '/data/site.php', '/.htaccess', '/blog//premiers-pas-avec-eclair', '/contact#formulaire', 'premiers-pas-avec-eclair', '../contact', 'www.exemple.fr'];
        $c->req('POST', '/gestion/categories', ['_csrf' => $csrf, 'name' => 'Conseils audit', 'kind' => 'post']);
        $catId = (string) (array_column($data('categories'), 'id', 'slug')['conseils-audit'] ?? '');
        $c->req('POST', '/gestion/redirects', ['_csrf' => $csrf, 'from' => '/ancienne-adresse', 'to' => '/contact', 'code' => '301']);
        $c->req('POST', '/gestion/redirects', ['_csrf' => $csrf, 'from' => '/vers-le-vide', 'to' => '/page-disparue', 'code' => '301']);
        $c->req('POST', '/gestion/redirects', ['_csrf' => $csrf, 'from' => '/vers-ailleurs', 'to' => 'https://autre.example/page', 'code' => '302']);
        file_put_contents($copy . '/data/aliases.php', Store::GUARD . json_encode(['p:7' => '/contact']));
        $api(['type' => 'page', 'title' => 'Brouillon secret', 'status' => 'draft', 'blocks' => $para('À venir.')]);
        $api(['type' => 'post', 'title' => 'Article programmé', 'status' => 'published', 'date' => date('Y-m-d\TH:i', time() + 86400 * 3), 'blocks' => $para('Bientôt.')]);
        $tarifs = $api(['type' => 'page', 'title' => 'Tarifs audit', 'status' => 'published', 'blocks' => $para('Nos tarifs.')]);
        $api(['type' => 'page', 'title' => 'Offres audit', 'status' => 'published', 'blocks' => $para('Nos offres.')]);
        $api(['type' => 'page', 'title' => 'Offre d’hiver', 'slug' => 'offres-audit/hiver', 'status' => 'published', 'blocks' => $para('Offre de saison.')]);
        $api(['type' => 'page', 'title' => 'Vieil article', 'status' => 'published', 'route' => '/2021/vieil-article/', 'blocks' => $para('Repris de l’ancien site.')]);
        $isle = $api(['type' => 'page', 'title' => 'Page isolée', 'status' => 'published', 'seo' => ['keyword' => 'Atelier de Céramiques'], 'blocks' => $para('Personne ne mène ici.')]);
        $aboutId = (string) (array_column($data('index'), 'id', 'slug')['a-propos'] ?? '');
        $api(['type' => 'page', 'title' => 'About us', 'lang' => 'en', 'status' => 'published', 'translation_of' => $aboutId, 'blocks' => $para('About the workshop.')]);
        // Huit adresses par article : tous les liens cassés d'un contenu sont alors détaillés (dix au plus le sont).
        $guides = [];
        foreach (array_chunk($candidates, 8) as $i => $chunk) {
            $guides[] = $api(['type' => 'post', 'title' => 'Guide des liens ' . ($i + 1), 'status' => 'published', 'category' => $catId, 'seo' => ['keyword' => $i === 0 ? 'atelier de céramique' : 'guide ' . $i],
                'blocks' => $para(implode(' ', array_map(static fn (string $u): string => '<a href="' . e($u) . '">lien</a>', $chunk)))]);
        }
        $guideIds = array_map(static fn (array $g): string => (string) ($g['item']['id'] ?? ''), $guides);
        check('site d’essai enregistré', ($guides[0]['path'] ?? '') === '/blog/guide-des-liens-1' && ($tarifs['visible'] ?? false) === true && $catId !== '' && $aboutId !== ''
            && !in_array('', $guideIds, true), json_encode($guides[0]['path'] ?? null));

        $stat = static fn (): string => (clearstatcache() ?? '') . @filemtime($copy . '/data/audit.php') . '.' . @fileinode($copy . '/data/audit.php');
        $page = $c->req('GET', '/gestion/audit');
        $audit = $data('audit') + $data('audit-detail');
        check('écran ouvert : analyse faite et gardée', $page['status'] === 200 && is_file($copy . '/data/audit.php') && ($audit['version'] ?? 0) === 1 && $audit['analyzed'] === $audit['total']
            && str_contains($page['body'], 'Liens internes'), (string) $page['status']);
        check('écran : sans attribut style ni script en ligne (politique de sécurité)', !preg_match('~<[^>]+\sstyle="~', $page['body'])
            && preg_match_all('~<script(?![^>]*\bsrc=)(?![^>]*type="application/json")~', $page['body']) === 0);

        // 1. Chaque adresse : « cassé » pour l'audit si, et seulement si, le site répond 404 (redirections suivies).
        $said = [];
        $saidCount = 0;
        foreach ($audit['broken'] as $it) {
            if (in_array((string) $it['id'], $guideIds, true)) {
                $said += array_column($it['links'], 'reason', 'url');
                $saidCount += $it['count'];
            }
        }
        $follow = static function (string $url) use ($v, $base): int {
            // Adresse relative : lue depuis le dossier de l'article, comme le fait le navigateur.
            $path = str_starts_with($url, $base) ? substr($url, strlen($base)) : $url;
            $path = explode('#', $path, 2)[0];
            if ($path === '' || $path[0] !== '/') {
                $parts = [];
                foreach (explode('/', '/blog/' . $path) as $seg) {
                    if ($seg === '..') {
                        array_pop($parts);
                    } elseif ($seg !== '' && $seg !== '.') {
                        $parts[] = $seg;
                    }
                }
                $path = '/' . implode('/', $parts);
            }
            for ($hop = 0; $hop < 6; $hop++) {
                $res = $v->req('GET', $path);
                $to = (string) ($res['headers']['location'] ?? '');
                if (!in_array($res['status'], [301, 302], true) || $to === '') {
                    return $res['status'];
                }
                if (preg_match('~^https?://~', $to)) {
                    if (!str_starts_with($to, $base)) {
                        return 200; // vers un autre site : le lien répond
                    }
                    $to = substr($to, strlen($base)) ?: '/';
                }
                $path = $to;
            }
            return 0;
        };
        $wrong = [];
        $dead = 0;
        foreach ($candidates as $url) {
            $status = $follow($url);
            $dead += $status === 404 ? 1 : 0;
            if (($status === 404) !== isset($said[$url])) {
                $wrong[] = $url . ' → ' . $status . (isset($said[$url]) ? ' (dit cassé)' : ' (dit valide)');
            }
        }
        check('liens cassés : pour chacune des ' . count($candidates) . ' adresses, l’audit dit « cassé » exactement quand le site répond 404', $wrong === [] && $dead >= 15
            && $saidCount === $dead && count($audit['broken']) === $audit['counts']['broken'], implode(' | ', $wrong) . ' ; ' . $dead . ' introuvables, ' . $saidCount . ' dits cassés');
        check('raisons : brouillon et contenu programmé reconnus', ($said['/brouillon-secret'] ?? '') === 'draft' && ($said['/blog/article-programme'] ?? '') === 'scheduled'
            && ($said['/introuvable'] ?? '') === 'not_found');
        check('écran : liens cassés affichés avec leur raison, lien vers l’éditeur du contenu et vers le brouillon visé', str_contains($page['body'], '<code>/introuvable</code>')
            && str_contains($page['body'], 'mène à un brouillon') && str_contains($page['body'], 'href="/gestion/edit/' . $guideIds[0] . '"') && str_contains($page['body'], 'Ouvrir ce contenu'));

        // 2. Parcours réel du site depuis l'accueil : ce que l'audit dit orphelin n'est jamais atteint, tout le reste l'est.
        $seen = [];
        $todo = ['/'];
        while ($todo && count($seen) < 300) {
            $path = array_shift($todo);
            if (isset($seen[$path])) {
                continue;
            }
            $res = $v->req('GET', $path);
            $seen[$path] = $res['status'];
            // Une redirection du site est suivie, comme par un navigateur.
            $to = (string) ($res['headers']['location'] ?? '');
            if (in_array($res['status'], [301, 302], true) && str_starts_with($to, $base . '/')) {
                $todo[] = rawurldecode(explode('?', substr($to, strlen($base)), 2)[0]);
            } elseif (in_array($res['status'], [301, 302], true) && str_starts_with($to, '/') && !str_starts_with($to, '//')) {
                $todo[] = rawurldecode(explode('?', $to, 2)[0]);
            }
            if ($res['status'] !== 200 || !str_contains($res['headers']['content-type'] ?? '', 'text/html')) {
                continue;
            }
            // Tous les liens que la page affiche : menus, listes, fil d'Ariane, « Lire en… », et ceux des textes.
            preg_match_all('~<a\s[^>]*href="(/[^"#?]*)~', $res['body'], $mm);
            foreach ($mm[1] as $href) {
                $href = rawurldecode(html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if (!preg_match('~^/(assets|media|_eclair|gestion)(/|$)|\.(xml|txt|md|ico|png|jpe?g|webp|svg|js)$~', $href) && !isset($seen[$href])) {
                    $todo[] = $href;
                }
            }
        }
        $index = $data('index');
        $orphans = array_column(array_filter($audit['orphans'], static fn (array $it): bool => $it['id'] !== ''), 'path');
        $missed = [];
        $phantom = [];
        foreach ($audit['contents'] as $it) {
            $crawled = isset($seen[$it['path']]) || isset($seen[rtrim($it['path'], '/')]);
            if (in_array($it['path'], $orphans, true)) {
                $crawled ? $phantom[] = $it['path'] : null;
            } elseif (!$crawled && empty($index[$it['id']]['noindex'])) {
                $missed[] = $it['path'];
            }
        }
        check('pages orphelines : aucune n’est atteinte par un parcours réel du site depuis l’accueil', $phantom === [] && in_array('/page-isolee', $orphans, true)
            && in_array('/tarifs-audit', $orphans, true), implode(' ', $phantom) . ' ; orphelines : ' . implode(' ', $orphans));
        check('…et chaque contenu indexable que l’audit dit atteignable l’est vraiment (traduction, sous-page, page parente, articles, pages des menus)', $missed === [] && count($seen) > 12
            && isset($seen['/about-us'], $seen['/blog/guide-des-liens-1'], $seen['/offres-audit']), implode(' ', $missed) . ' ; ' . count($seen) . ' pages parcourues');
        check('…dont la page parente d’une sous-page (fil d’Ariane) et la traduction (« Lire en… »), citées par aucun texte', !in_array('/offres-audit', $orphans, true)
            && !in_array('/about-us', $orphans, true) && in_array('/offres-audit', array_column($audit['unlinked'], 'path'), true) && !in_array('/about-us', array_column($audit['unlinked'], 'path'), true));
        check('écran : page orpheline, expression-clé en double et constats repliés affichés', str_contains($page['body'], 'id="orphans"') && str_contains($page['body'], 'Page isolée')
            && str_contains($page['body'], 'id="cannibalization"') && $audit['counts']['cannibalized'] === 1 && str_contains($page['body'], 'id="no_keyword"') && str_contains($page['body'], 'id="contents"'));

        // 3. Le tableau de bord ne lit que le résultat gardé.
        $kept = $stat();
        $dash = $c->req('GET', '/gestion/');
        check('tableau de bord : carte courte avec les nombres à corriger, sans recalcul', str_contains($dash['body'], 'data-audit-card') && str_contains($dash['body'], 'href="/gestion/audit#broken"')
            && str_contains($dash['body'], 'href="/gestion/audit#orphans"') && str_contains($dash['body'], '<span>Liens cassés</span><b>' . $audit['counts']['broken_links'] . '</b>')
            && !str_contains($dash['body'], 'Ton site a changé depuis') && $stat() === $kept);
        $again = $c->req('GET', '/gestion/audit');
        check('écran rouvert sans changement : résultat gardé, pas de nouveau calcul', $again['status'] === 200 && $stat() === $kept);
        $api(['id' => $isle['item']['id'], 'title' => 'Page isolée', 'type' => 'page', 'status' => 'published', 'seo' => ['keyword' => 'atelier de poterie'],
            'blocks' => $para('Voir <a href="/tarifs-audit">nos tarifs</a>.')]);
        $dash = $c->req('GET', '/gestion/');
        check('contenu modifié : le tableau de bord garde les anciens nombres, dit que le site a changé, et ne recalcule rien', str_contains($dash['body'], 'Ton site a changé depuis')
            && str_contains($dash['body'], '<span>Liens cassés</span><b>' . $audit['counts']['broken_links'] . '</b>') && $stat() === $kept);
        foreach (['/', '/blog/guide-des-liens-1', '/sitemap.xml'] as $path) {
            $v->req('GET', $path);
        }
        check('…les pages publiques non plus', $stat() === $kept);
        $page = $c->req('GET', '/gestion/audit');
        $after = $data('audit') + $data('audit-detail');
        $tarifsNow = array_column($after['orphans'], null, 'path')['/tarifs-audit'] ?? [];
        check('écran rouvert après le changement : analyse refaite (expression-clé changée ; page citée seulement par une orpheline : toujours orpheline, et l’écran le dit)',
            $stat() !== $kept && $after['counts']['cannibalized'] === 0 && ($tarifsNow['in'] ?? null) === 1 && in_array('/page-isolee', array_column($after['orphans'], 'path'), true)
            && !str_contains($page['body'], 'id="cannibalization"') && str_contains($page['body'], 'Citée seulement par des pages elles-mêmes orphelines.'), json_encode($after['counts']));

        // 4. Relance à la demande : formulaire protégé.
        $kept = $stat();
        sleep(1);
        $refused = $c->req('POST', '/gestion/audit', ['_csrf' => str_repeat('0', 64)]);
        check('relance sans jeton valide : refusée, rien de recalculé', $refused['status'] === 302 && $stat() === $kept);
        $done = $c->req('POST', '/gestion/audit', ['_csrf' => $csrf]);
        check('relance : analyse refaite, retour à l’écran', $done['status'] === 302 && str_ends_with($done['headers']['location'] ?? '', '/gestion/audit') && $stat() !== $kept
            && str_contains($c->req('GET', '/gestion/audit')['body'], 'Analyse refaite.'));

        // 5. Rédacteur (droit « content ») : accès à l'écran et à la carte, comme aux contenus.
        $users = $data('users');
        $users['ed1'] = ['id' => 'ed1', 'name' => 'Rédac Audit', 'email' => 'redac-audit@example.com', 'role' => 'editor', 'pass' => password_hash('Mot-de-passe-redac-1', PASSWORD_DEFAULT),
            'ver' => 1, 'created' => time(), 'slug' => 'redac-audit', 'lang' => 'fr', 'must_change' => false, 'totp' => ['on' => false, 'secret' => '', 'last' => 0, 'recovery' => []]];
        file_put_contents($copy . '/data/users.php', Store::GUARD . json_encode($users));
        $ed = client($port);
        $ed->login('redac-audit@example.com', 'Mot-de-passe-redac-1');
        $edPage = $ed->req('GET', '/gestion/audit');
        $edSettings = $ed->req('GET', '/gestion/settings');
        check('rédacteur : écran accessible (droit « content »), réglages toujours refusés', $edPage['status'] === 200 && str_contains($edPage['body'], 'id="orphans"') && $edSettings['status'] === 403,
            $edPage['status'] . ' ' . $edSettings['status'] . ' ' . ($edPage['headers']['location'] ?? ''));

        // 6. Site sans rien à corriger : message clair, pas de carte sur le tableau de bord.
        foreach ($data('index') as $e) {
            if (in_array($e['slug'], ['page-isolee', 'tarifs-audit', 'offres-audit', 'offres-audit/hiver', 'vieil-article'], true) || str_starts_with($e['slug'], 'guide-des-liens')) {
                $c->req('POST', '/gestion/api/delete', (string) json_encode(['id' => $e['id']]), ['Accept: application/json', 'Content-Type: application/json', 'X-CSRF-Token: ' . $csrf]);
            }
        }
        $page = $c->req('GET', '/gestion/audit');
        $clean = $data('audit');
        $dash = $c->req('GET', '/gestion/');
        check('rien à corriger : l’écran le dit, le tableau de bord n’affiche plus de carte', $page['status'] === 200 && $clean['counts']['broken_links'] === 0 && $clean['counts']['orphans'] === 0
            && $clean['counts']['cannibalized'] === 0 && str_contains($page['body'], 'data-audit-fine') && !str_contains($page['body'], 'id="broken"') && !str_contains($dash['body'], 'data-audit-card'),
            json_encode($clean['counts'] ?? null));
    } finally {
        proc_terminate($server);
        exec('rm -rf ' . escapeshellarg($copy));
    }
})($argv);
