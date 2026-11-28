<?php
// SPDX-License-Identifier: AGPL-3.0-only
// Copyright (c) 2026 Thierry Gustin
declare(strict_types=1);

namespace Eclair;

defined('ECLAIR') || exit;

/** Routeur et rendu du site public. Chaque page générée est mise en cache statique. */
final class Site
{
    /** Aperçu de l'apparence en cours (Réglages › Apparence) : rien n'est mis en cache. */
    private static bool $preview = false;
    /** Mode Visuel de l'éditeur : aperçu d'un contenu modifiable sur place, servi seulement par la route d'aperçu de l'administration. */
    private static bool $edit = false;

    /** Aperçu partagé par un lien à jeton : jamais en cache, page et en-têtes refermés par Share::seal(). */
    private static bool $shared = false;

    /**
     * Aperçu de l'apparence : la page demandée du site, rendue avec l'apparence essayée (Theme::preview),
     * jamais mise en cache, avec un petit script qui garde la navigation dans l'aperçu.
     */
    public static function preview(string $path): never
    {
        self::$preview = true;
        self::route($path);
    }

    /** Aperçu d'un contenu non publié, pour la personne qui présente un lien de partage valide (Share::handle, seul appelant). */
    public static function shared(array $entry, array $item): never
    {
        self::$shared = true;
        self::single($entry, true, $item);
    }

    public static function handle(string $path): never
    {
        if (!in_array(Req::method(), ['GET', 'HEAD'], true)) {
            Http::send('Method Not Allowed', 405, ['Allow: GET, HEAD', 'Content-Type: text/plain; charset=utf-8']);
        }
        Cache::checkExpiry();
        // Alias d'un ancien site (/?p=123…) : avant la canonicalisation (une seule redirection) et sans jamais l'accueil.
        if ($_GET !== []) {
            Aliases::handle($path);
        }
        // Adresse exacte d'un contenu repris d'un ancien site (/2024/03/article/, /page.html, accents) : servie telle quelle,
        // sans retirer le « / » final ni changer la casse ; seuls le domaine officiel et HTTPS restent imposés.
        $exact = $path !== '/' && !preg_match('~[\\\\\x00-\x1f\x7f]~', $path) ? Content::byRoute($path) : null;
        self::canonical($path, $exact !== null);
        if ($exact !== null) {
            self::single($exact);
        }

        switch ($path) {
            case '/robots.txt':
                self::file($path, Seo::robots(), 'text/plain; charset=utf-8');
            case '/sitemap.xml':
                self::file($path, Seo::sitemap(), 'application/xml; charset=utf-8');
            case '/llms.txt':
                if (Settings::get('geo.llms')) {
                    self::file($path, Seo::llms(false), 'text/plain; charset=utf-8', ['X-Robots-Tag: noindex']);
                }
                break;
            case '/llms-full.txt':
                if (Settings::get('geo.llms') && Settings::get('geo.llms_full')) {
                    self::file($path, Seo::llms(true), 'text/plain; charset=utf-8', ['X-Robots-Tag: noindex']);
                }
                break;
            case '/feed.xml':
                if (Settings::get('blog.enabled')) {
                    self::file($path, Seo::feed(), 'application/rss+xml; charset=utf-8', ['X-Robots-Tag: noindex, follow']);
                }
                break;
            case '/products.xml':
                if (Shop::enabled()) {
                    self::file($path, Shop::feed(), 'application/rss+xml; charset=utf-8', ['X-Robots-Tag: noindex']);
                }
                break;
            case '/ads.txt':
                $ads = Ads::txt();
                if ($ads !== null) {
                    self::file($path, $ads, 'text/plain; charset=utf-8');
                }
                break;
            case '/favicon.ico':
                $icon = ECLAIR_ROOT . '/media/site/icon-32.png';
                if (is_file($icon)) {
                    self::file($path, (string) file_get_contents($icon), 'image/png', ['Cache-Control: public, max-age=604800']);
                }
                break;
        }
        if (IndexNow::enabled() && $path === '/' . IndexNow::key() . '.txt') {
            self::file($path, IndexNow::key(), 'text/plain; charset=utf-8');
        }
        if (str_starts_with($path, '/assets/')) {
            self::legacyAsset($path);
        }
        if (str_ends_with($path, '.md') && Settings::get('geo.markdown')) {
            $target = substr($path, 0, -3);
            $entry = Content::findByPath($target === '/index' ? '/' : $target);
            if ($entry && !$entry['noindex'] && ($item = Content::get($entry['id'])) && Content::visible($item)) {
                self::file($path, Seo::markdown($item), 'text/markdown; charset=utf-8', [
                    'X-Robots-Tag: noindex',
                    'Link: <' . absolute_url(Content::path($entry)) . '>; rel="canonical"',
                ]);
            }
        }
        self::route($path);
    }

    /**
     * Actif personnalisé d'une installation 1.x (assets/site/…), rangé par la migration dans le thème « legacy » : servi à
     * son ancienne adresse, en lecture seule, pour les seuls types d'actifs permis (jamais de script serveur ni de HTML).
     */
    private static function legacyAsset(string $path): void
    {
        $rel = substr($path, 1);
        $file = Themes::assetsDir() . '/legacy/' . $rel;
        $type = Themes::ASSET_TYPES[strtolower(pathinfo($rel, PATHINFO_EXTENSION))] ?? null;
        if ($type === null || !Themes::safePath($rel) || !is_file($file) || is_link($file)) {
            return;
        }
        Http::send((string) Disk::read($file), 200, ['Content-Type: ' . $type . (str_starts_with($type, 'text/') ? '; charset=utf-8' : ''),
            'Cache-Control: public, max-age=86400', 'X-Content-Type-Options: nosniff']);
    }

    /** Une seule URL par contenu : protocole, domaine, slash final, majuscules, index.php. */
    private static function canonical(string $path, bool $exact = false): void
    {
        // Antislash ou caractère de contrôle : jamais une adresse légitime, et un piège à redirection.
        if (preg_match('~[\\\\\x00-\x1f\x7f]~', $path)) {
            self::notFound();
        }
        $query = Req::queryString();
        $suffix = $query !== '' ? '?' . $query : '';
        $clean = $path;
        if ($exact) {
            // Adresse exacte : rien n'est réécrit dans le chemin.
        } elseif ($clean === '/index.php' || str_starts_with($clean, '/index.php/')) {
            $clean = substr($clean, 10) ?: '/';
        }
        if (!$exact) {
            $clean = (string) preg_replace('~/{2,}~', '/', $clean);
            if ($clean !== '/' && str_ends_with($clean, '/')) {
                $clean = rtrim($clean, '/') ?: '/';
            }
            if (preg_match('/[A-Z]/', $clean)) {
                $clean = strtolower($clean);
            }
            // Adresse exacte qui se termine par « / » (WordPress), demandée sans : une seule redirection vers elle.
            if ($clean !== '/' && ($slashed = Content::byRoute($clean . '/')) !== null) {
                $clean = (string) $slashed['route'];
            }
        }
        // Domaine officiel : seulement si l'adresse enregistrée a été vérifiée (elle mène bien à ce site).
        $url = rtrim((string) Settings::get('url'), '/');
        if (Settings::get('security.canonical') && Settings::verified()) {
            $p = parse_url($url) ?: [];
            $host = strtolower(($p['host'] ?? '') . (isset($p['port']) ? ':' . $p['port'] : ''));
            if ($host !== '' && (Req::host() !== $host || (Security::httpsOnly() && !Req::isHttps()))) {
                Http::redirect($url . $clean . $suffix, 301);
            }
        }
        if (Security::httpsOnly() && !Req::isHttps()) {
            Http::redirect('https://' . Req::host() . Req::base() . $clean . $suffix, 301);
        }
        if ($clean !== $path) {
            // Ancienne adresse redirigée, demandée avec son « / » final ou en majuscules (liens d'un ancien site) : une seule
            // redirection, directement vers la cible, au lieu de deux à la suite.
            if (!$exact && $suffix === '' && Content::findByPath($clean) === null && ($redirect = Redirects::lookup($clean)) !== null) {
                Redirects::hit($clean);
                $to = $redirect['to'];
                Http::redirect(str_starts_with($to, '/') ? path_to($to) : $to, (int) $redirect['code']);
            }
            Http::redirect(path_to($clean) . $suffix, 301);
        }
    }

    private static function route(string $path): never
    {
        $words = Theme::words();
        $home = (string) Settings::get('home');
        $homeEntry = $home !== '' ? Content::find($home) : null;
        $blogOn = (bool) Settings::get('blog.enabled');
        $blog = Content::blogPath();

        if ($path === '/') {
            if ($homeEntry !== null && Content::visible($homeEntry)) {
                self::single($homeEntry);
            }
            self::listing('blog', 1);
        }
        if ($homeEntry !== null && '/' . $homeEntry['slug'] === $path) {
            Http::redirect(path_to('/'), 301);
        }
        if ($path === '/' . $words['search'] && Settings::get('search')) {
            self::search();
        }
        if ($blogOn && ($path === $blog || str_starts_with($path, $blog . '/'))) {
            $rest = substr($path, strlen($blog));
            $page = preg_quote($words['page'], '~');
            if ($rest === '') {
                if ($home === '') {
                    Http::redirect(path_to('/'), 301);
                }
                self::listing('blog', 1);
            }
            // Numéros de page sans zéro en tête (« /page/01 » n'existe pas) : un seul rendu, une seule entrée de cache par page.
            if (preg_match('~^/' . $page . '/([1-9]\d{0,5})$~', $rest, $m)) {
                self::listing('blog', (int) $m[1]);
            }
            if (preg_match('~^/' . preg_quote($words['author'], '~') . '/([a-z0-9-]+)(?:/' . $page . '/([1-9]\d{0,5}))?$~', $rest, $m)) {
                $user = Users::findBySlug($m[1]);
                // Page d'auteur seulement pour une personne qui a publié (comme le plan du site) : les autres comptes restent invisibles.
                if ($user && Content::page('post', ['author' => $user['id']])[1] > 0) {
                    self::listing('author', (int) ($m[2] ?? 1), Users::profile($user));
                }
            }
            if (preg_match('~^/([a-z0-9-]+)(?:/' . $page . '/([1-9]\d{0,5}))?$~', $rest, $m)) {
                $cat = Categories::bySlug($m[1], 'post');
                if ($cat) {
                    self::listing('category', (int) ($m[2] ?? 1), $cat);
                }
            }
        }
        if (Shop::enabled() && ($path === Shop::path() || str_starts_with($path, Shop::path() . '/'))) {
            $rest = substr($path, strlen(Shop::path()));
            $page = preg_quote($words['page'], '~');
            if ($rest === '') {
                self::catalog(1);
            }
            if (preg_match('~^/' . $page . '/([1-9]\d{0,5})$~', $rest, $m)) {
                self::catalog((int) $m[1]);
            }
            if (preg_match('~^/([a-z0-9-]+)(?:/' . $page . '/([1-9]\d{0,5}))?$~', $rest, $m) && ($cat = Categories::bySlug($m[1], 'product'))) {
                self::catalog((int) ($m[2] ?? 1), $cat);
            }
        }
        $entry = Content::findByPath($path);
        if ($entry) {
            self::single($entry);
        }
        // Recherche par empreinte, sans verrou : jamais pour /_eclair/, /__eclair/ ni les validations de domaine (/.well-known/).
        $redirect = Redirects::lookup($path);
        if ($redirect) {
            Redirects::hit($path);
            $to = $redirect['to'];
            Http::redirect(str_starts_with($to, '/') ? path_to($to) : $to, (int) $redirect['code']);
        }
        self::notFound();
    }

    /* ───────────────────────────── Page / article ───────────────────────────── */

    public static function single(array $entry, bool $preview = false, ?array $item = null, bool $edit = false): never
    {
        self::$edit = $edit && $preview;
        $item ??= Content::get($entry['id']);
        // L'index n'est qu'un résumé : hors aperçu, la version enregistrée doit elle-même être en ligne (jamais un brouillon,
        // même enregistré pendant le rendu ou derrière une entrée d'index périmée).
        if (!$item || (!$preview && !Content::visible($item))) {
            self::notFound();
        }
        if ($item['type'] === 'product') {
            self::product($entry, $item, $preview);
        }
        $lang = $item['lang'];
        $path = Content::path($entry);
        $isPost = $item['type'] === 'post';
        $blocks = $item['blocks'];
        Theme::withBlocks($blocks);
        $author = Users::profile(Users::find($item['author']));
        $category = $isPost ? Categories::get($item['category']) : null;
        $featured = $isPost ? Media::get($item['image']) : null;
        $h1InContent = ($blocks[0]['type'] ?? '') === 'hero' && $item['options']['hide_title'];
        // Publicité (Ads) : blocs d'annonces entre les blocs du texte, scripts AdSense et nonce de la politique de sécurité.
        $ads = Ads::wanted($item, $preview || self::$preview || self::$edit);
        $places = $ads ? Ads::places($blocks) : [];
        // Sans annonces automatiques ni bloc à placer (article court), la page reste sans code AdSense.
        $ads = $ads && ($places || Settings::get('ads.auto'));
        $nonce = $ads ? Ads::nonce() : '';
        $units = $ads ? array_fill_keys($places, Ads::unit($lang, $nonce)) : [];
        $html = Affiliate::mark(Blocks::html($blocks, ['lang' => $lang, 'h1' => $h1InContent, 'eager' => !$featured, 'page' => $item['id'], 'edit' => self::$edit,
            'after' => $units]), $blocks, $lang);
        $toc = Blocks::toc($blocks, $lang);
        $tocMode = $item['options']['toc'];
        $showToc = $tocMode === 'on' ? (bool) $toc : ($tocMode === 'auto' && $isPost && count($toc) >= 3);

        $crumbs = [['name' => (string) Settings::get('name'), 'path' => '/']];
        if ($isPost) {
            if (Settings::get('home') !== '') {
                $crumbs[] = ['name' => (string) Settings::get('blog.title'), 'path' => Content::blogPath()];
            }
            if ($category) {
                $crumbs[] = ['name' => $category['name'], 'path' => Categories::path($category)];
            }
        } else {
            $segments = explode('/', $item['slug']);
            for ($i = 1; $i < count($segments); $i++) {
                $parent = Content::findByPath('/' . implode('/', array_slice($segments, 0, $i)));
                if ($parent) {
                    $crumbs[] = ['name' => $parent['title'], 'path' => Content::path($parent)];
                }
            }
        }
        if ($path !== '/') {
            $crumbs[] = ['name' => $item['title'], 'path' => $path];
        }

        $related = [];
        if ($isPost) {
            $related = $category ? Content::latest(3, $category['id'], $item['id']) : [];
            if (count($related) < 3) {
                $ids = array_column($related, 'id');
                foreach (Content::latest(6, '', $item['id']) as $p) {
                    if (count($related) < 3 && !in_array($p['id'], $ids, true)) {
                        $related[] = $p;
                    }
                }
            }
        }
        $translations = $preview ? [] : Content::translations($entry);
        $words = word_count(Blocks::text($blocks));
        $description = $item['seo']['description'] !== '' ? $item['seo']['description'] : excerpt($item['summary'] ?: (Blocks::intro($blocks) ?: Blocks::text($blocks)), 158);

        $ogMedia = $featured ?? Media::get($item['image']) ?? Media::get((string) (Blocks::media($blocks)[0] ?? '')) ?? Media::get((string) Settings::get('seo.image'));
        $image = $ogMedia ? Media::og($ogMedia) + ['alt' => (string) $ogMedia['alt']] : null;

        $head = Seo::head([
            'kind' => 'item',
            'item' => $item,
            'lang' => $lang,
            'title' => Seo::title($item),
            'og_title' => $item['title'],
            'description' => $description,
            'canonical' => $item['seo']['canonical'] !== '' ? $item['seo']['canonical'] : absolute_url($path),
            'noindex' => $item['seo']['noindex'] || $preview,
            'image' => $image,
            // Grande image d'origine (1200 px de large au moins), non recadrée : celle que Google Discover recommande.
            'large' => $featured && (int) $featured['w'] >= Media::LARGE ? Media::url($featured) : '',
            'type' => $isPost ? 'article' : 'website',
            'published' => $item['date'],
            'modified' => max((int) $item['date'], (int) $item['updated']),
            'breadcrumbs' => $crumbs,
            'alternates' => array_map(fn ($t) => Content::path($t), $translations),
            'author' => $isPost ? $author : null,
            'category' => $category,
            'faq' => Blocks::faq($blocks),
            'markdown' => $item['seo']['noindex'] ? '' : Seo::mdPath($path),
            'words' => $words,
        ]);
        if ($ads) {
            $head .= "\n" . Ads::head($nonce);
        }
        $page = Theme::render('single', [
            'lang' => $lang,
            'head' => $head,
            'css' => Theme::css(),
            'current' => $path,
            'id' => $item['id'],
            'class' => trim(($isPost ? 'is-post' : 'is-page') . ($item['options']['wide'] ? ' is-wide' : '')),
            'item' => $item,
            'html' => $html,
            'toc' => $showToc ? $toc : [],
            'author' => $author,
            'category' => $category,
            'crumbs' => $crumbs,
            'related' => $related,
            'translations' => $translations,
            'featured' => $featured,
            'words' => $words,
            'h1_in_content' => $h1InContent,
            'edit' => self::$edit,
            'nonce' => $nonce,
        ]);
        self::html($page, 200, $preview ? null : $path, $nonce);
    }

    /* ─────────────────────────────── Boutique ─────────────────────────────── */

    /** Fiche produit : galerie, prix, variantes, bouton de paiement, réassurance, puis la description. */
    private static function product(array $entry, array $item, bool $preview): never
    {
        Theme::withShop();
        $lang = $item['lang'];
        $path = Content::path($entry);
        $p = $item['product'];
        $category = Categories::get($item['category']);
        $images = Shop::images($item);
        $blocks = $item['blocks'];
        Theme::withBlocks($blocks);
        $html = Affiliate::mark(Blocks::html($blocks, ['lang' => $lang, 'h1' => false, 'eager' => !$images, 'page' => $item['id'], 'edit' => self::$edit]), $blocks, $lang);
        $crumbs = [['name' => (string) Settings::get('name'), 'path' => '/'], ['name' => Shop::title($lang), 'path' => Shop::path()]];
        if ($category) {
            $crumbs[] = ['name' => $category['name'], 'path' => Categories::path($category)];
        }
        $crumbs[] = ['name' => $item['title'], 'path' => $path];

        // Offres prêtes à afficher : libellé, prix formaté, adresse du bouton (vide si indisponible).
        $offers = [];
        foreach (Shop::offers($item) as $i => $o) {
            $buy = $o['availability'] !== 'out_of_stock' && $o['link'] !== '' && $o['price'] !== '';
            $offers[] = $o + [
                'money' => Shop::money($o['price'], $lang),
                'href' => $buy ? Shop::buyUrl($o['link'], $item['slug'] . ($p['variants'] ? '-' . ($i + 1) : '')) : '',
                'state' => $o['availability'] === 'out_of_stock' ? Theme::t('out_of_stock', $lang) : ($buy ? '' : Theme::t('unavailable', $lang)),
            ];
        }
        $info = [];
        $links = array_filter(array_column(Shop::offers($item), 'link'));
        $by = array_unique(array_map([Shop::class, 'provider'], $links));
        $info[] = ['🔒', count($by) === 1 && reset($by) !== '' ? Theme::t('secure_by', $lang, ['name' => reset($by)]) : Theme::t('secure_payment', $lang)];
        if (!$p['digital']) {
            $shipping = (array) Settings::get('shop.shipping');
            $cost = Shop::amount($shipping['price'] ?? '');
            $free = Shop::amount($shipping['free_from'] ?? '');
            if ($cost !== '') {
                $line = (float) $cost > 0 ? Theme::t('shipping_cost', $lang, ['price' => Shop::money($cost, $lang)]) . ($free !== '' ? ' · ' . Theme::t('free_from', $lang, ['price' => Shop::money($free, $lang)]) : '')
                    : Theme::t('shipping_free', $lang);
                $info[] = ['🚚', $line . ' · ' . Theme::t('delivery_days', $lang, ['min' => (int) ($shipping['days_min'] ?? 2), 'max' => max((int) ($shipping['days_min'] ?? 2), (int) ($shipping['days_max'] ?? 5))])];
            }
            $days = (int) Settings::get('shop.returns.days');
            if ($days > 0) {
                $info[] = ['↩️', Theme::t(Settings::get('shop.returns.free') ? 'free_returns' : 'returns', $lang, ['n' => $days])];
            }
        }
        $legal = array_values(array_filter([
            ($t = Shop::pageLink('terms')) ? ['name' => Theme::t('terms', $lang), 'path' => Content::path($t)] : null,
            ($d = Shop::pageLink('delivery')) ? ['name' => Theme::t('delivery', $lang), 'path' => Content::path($d)] : null,
        ]));

        $related = array_values(array_filter(Content::published('product'), fn ($e) => $e['id'] !== $item['id'] && $category && $e['category'] === $category['id']));
        foreach (Content::published('product') as $e) {
            if (count($related) < 4 && $e['id'] !== $item['id'] && !in_array($e, $related, true)) {
                $related[] = $e;
            }
        }
        $translations = $preview ? [] : Content::translations($entry);
        $description = $item['seo']['description'] !== '' ? $item['seo']['description'] : excerpt($item['summary'] ?: (Blocks::intro($blocks) ?: Blocks::text($blocks)), 158);
        $og = $images[0] ?? Media::get((string) Settings::get('seo.image'));
        $canonical = $item['seo']['canonical'] !== '' ? $item['seo']['canonical'] : absolute_url($path);
        $head = Seo::head([
            'kind' => 'item',
            'item' => $item,
            'lang' => $lang,
            'title' => Seo::title($item),
            'og_title' => $item['title'],
            'description' => $description,
            'canonical' => $canonical,
            'noindex' => $item['seo']['noindex'] || $preview,
            'image' => $og ? Media::og($og) + ['alt' => (string) $og['alt']] : null,
            'type' => 'product',
            'price' => $entry['price'] ?? '',
            'published' => $item['date'],
            'modified' => max((int) $item['date'], (int) $item['updated']),
            'breadcrumbs' => $crumbs,
            'alternates' => array_map(fn ($t) => Content::path($t), $translations),
            'faq' => Blocks::faq($blocks),
            'markdown' => $item['seo']['noindex'] ? '' : Seo::mdPath($path),
            'product' => Shop::schema($item, absolute_url($path), array_map(fn ($m) => absolute_url(Media::url($m)), $images), $description, $category),
        ]);
        $page = Theme::render('product', [
            'lang' => $lang,
            'head' => $head,
            'css' => Theme::css(),
            'current' => $path,
            'id' => $item['id'],
            'class' => 'is-product',
            'item' => $item,
            'entry' => $entry,
            'html' => $html,
            'images' => $images,
            'offers' => $offers,
            'info' => $info,
            'legal' => $legal,
            'category' => $category,
            'crumbs' => $crumbs,
            'related' => array_slice($related, 0, 4),
            'translations' => $translations,
        ]);
        self::html($page, 200, $preview ? null : $path);
    }

    /** Catalogue : tous les produits, ou ceux d'une catégorie. */
    private static function catalog(int $page, ?array $category = null): never
    {
        $lang = (string) Settings::get('lang');
        $words = Theme::words();
        $products = array_values(Content::published('product'));
        $shop = Shop::path();
        $crumbs = [['name' => (string) Settings::get('name'), 'path' => '/'], ['name' => Shop::title($lang), 'path' => $shop]];
        if ($category) {
            $products = array_values(array_filter($products, fn ($e) => $e['category'] === $category['id']));
            $base = Categories::path($category);
            $title = $category['name'];
            $seoTitle = $category['seo_title'] !== '' ? $category['seo_title'] : Seo::format($title);
            $description = $category['description'];
            $crumbs[] = ['name' => $title, 'path' => $base];
        } else {
            $base = $shop;
            $title = Shop::title($lang);
            $seoTitle = Seo::format($title);
            $description = (string) Settings::get('shop.description');
        }
        $per = max(1, (int) Settings::get('shop.per_page', 12));
        $pages = max(1, (int) ceil(count($products) / $per));
        if ($page < 1 || $page > $pages) {
            self::notFound();
        }
        $pagePath = fn (int $n): string => $n <= 1 ? $base : $base . '/' . $words['page'] . '/' . $n;
        $path = $pagePath($page);
        $entries = array_slice($products, ($page - 1) * $per, $per);
        if ($page > 1) {
            $seoTitle .= ' · ' . Theme::t('page_n', $lang, ['n' => $page]);
        }
        $counts = Categories::counts('product');
        $chips = [];
        foreach (Categories::of('product') as $c) {
            if (!empty($counts[$c['id']])) {
                $chips[] = ['name' => $c['name'], 'path' => Categories::path($c), 'current' => $category && $category['id'] === $c['id']];
            }
        }
        if ($chips) {
            array_unshift($chips, ['name' => Theme::t('all', $lang), 'path' => $shop, 'current' => !$category]);
        }
        $og = Media::get((string) ($entries[0]['image'] ?? '')) ?? Media::get((string) Settings::get('seo.image'));
        $head = Seo::head([
            'kind' => 'shop',
            'lang' => $lang,
            'title' => $seoTitle,
            'og_title' => $title,
            'description' => excerpt($description, 158),
            'canonical' => absolute_url($path),
            'image' => $og ? Media::og($og) + ['alt' => (string) $og['alt']] : null,
            'type' => 'website',
            'breadcrumbs' => $crumbs,
            'prev' => $page > 1 ? $pagePath($page - 1) : null,
            'next' => $page < $pages ? $pagePath($page + 1) : null,
        ]);
        $html = Theme::render('list', [
            'lang' => $lang,
            'head' => $head,
            'css' => Theme::css(),
            'current' => $base,
            'class' => 'is-list is-shop',
            'title' => $title,
            'description' => $description,
            'entries' => $entries,
            'products' => true,
            'chips' => $chips,
            'crumbs' => $crumbs,
            'page' => $page,
            'pages' => $pages,
            'prev' => $page > 1 ? $pagePath($page - 1) : null,
            'next' => $page < $pages ? $pagePath($page + 1) : null,
            'query' => null,
            'empty' => Theme::t('no_products', $lang),
        ]);
        self::html($html, 200, $path);
    }

    /* ─────────────────────────────── Listes ─────────────────────────────── */

    private static function listing(string $kind, int $page, ?array $subject = null): never
    {
        $lang = (string) Settings::get('lang');
        $words = Theme::words();
        $blog = Content::blogPath();
        $isHome = $kind === 'blog' && Settings::get('home') === '';
        $where = [];
        $crumbs = [['name' => (string) Settings::get('name'), 'path' => '/']];
        $blogCrumb = Settings::get('home') !== '' ? ['name' => (string) Settings::get('blog.title'), 'path' => $blog] : null;

        if ($kind === 'category') {
            $where = ['category' => $subject['id']];
            $base = Categories::path($subject);
            $title = $subject['name'];
            $seoTitle = $subject['seo_title'] !== '' ? $subject['seo_title'] : Seo::format($title);
            $description = $subject['description'];
            $crumbs = array_merge($crumbs, array_filter([$blogCrumb]), [['name' => $title, 'path' => $base]]);
        } elseif ($kind === 'author') {
            $where = ['author' => $subject['id']];
            $base = Theme::authorPath($subject);
            $title = $subject['name'];
            $seoTitle = Seo::format(Theme::t('posts_by', $lang, ['name' => $subject['name']]));
            $description = trim($subject['job'] . ($subject['job'] !== '' && $subject['bio'] !== '' ? "\n" : '') . $subject['bio']);
            $crumbs = array_merge($crumbs, array_filter([$blogCrumb]), [['name' => $title, 'path' => $base]]);
        } else {
            $base = $isHome ? '/' : $blog;
            $title = $isHome ? (string) Settings::get('name') : (string) Settings::get('blog.title');
            $tagline = (string) Settings::get('tagline');
            $seoTitle = $isHome ? ($tagline !== '' ? $title . ' · ' . $tagline : $title) : Seo::format($title);
            $description = (string) ($isHome ? (Settings::get('description') ?: Settings::get('tagline')) : Settings::get('blog.description'));
            if (!$isHome) {
                $crumbs[] = ['name' => $title, 'path' => $base];
            }
        }
        $per = max(1, (int) Settings::get('blog.per_page', 9));
        // Seuls les articles de la page demandée sont relus : le reste n'est que compté (index léger).
        $pages = max(1, (int) ceil(Content::page('post', $where)[1] / $per));
        if ($page < 1 || $page > $pages) {
            self::notFound();
        }
        $pageBase = $kind === 'blog' ? $blog : $base;
        $pagePath = fn (int $n): string => $n <= 1 ? $base : $pageBase . '/' . $words['page'] . '/' . $n;
        if ($page === 1 && Req::path() !== $base && Req::path() === $pageBase . '/' . $words['page'] . '/1') {
            Http::redirect(path_to($base), 301);
        }
        $path = $pagePath($page);
        [$entries] = Content::page('post', $where, ($page - 1) * $per, $per);
        if ($page > 1) {
            $seoTitle .= ' · ' . Theme::t('page_n', $lang, ['n' => $page]);
        }
        $first = $entries[0] ?? null;
        $ogMedia = $kind === 'author' ? Media::get($subject['avatar']) : null;
        $ogMedia ??= Media::get((string) Settings::get('seo.image')) ?? ($first ? Media::get($first['image']) : null);
        $head = Seo::head([
            'kind' => $isHome ? 'home' : $kind,
            'lang' => $lang,
            'title' => $seoTitle,
            'og_title' => $title,
            'description' => excerpt($description, 158),
            'canonical' => absolute_url($path),
            'image' => $ogMedia ? Media::og($ogMedia) + ['alt' => (string) $ogMedia['alt']] : null,
            'type' => $kind === 'author' ? 'profile' : 'website',
            'breadcrumbs' => $crumbs,
            'author' => $kind === 'author' ? $subject : null,
            'prev' => $page > 1 ? $pagePath($page - 1) : null,
            'next' => $page < $pages ? $pagePath($page + 1) : null,
        ]);
        $html = Theme::render('list', [
            'lang' => $lang,
            'head' => $head,
            'css' => Theme::css(),
            'current' => $base,
            'class' => 'is-list',
            'title' => $title,
            'description' => $description,
            'entries' => $entries,
            'crumbs' => $crumbs,
            'page' => $page,
            'pages' => $pages,
            'prev' => $page > 1 ? $pagePath($page - 1) : null,
            'next' => $page < $pages ? $pagePath($page + 1) : null,
            'query' => null,
            'empty' => '',
        ]);
        self::html($html, 200, $path);
    }

    private static function search(): never
    {
        $lang = (string) Settings::get('lang');
        $query = Sanitize::text(Req::query('q'), 100);
        $results = $query !== '' ? Content::search($query) : [];
        $title = Theme::t('search', $lang);
        $head = Seo::head([
            'kind' => 'search',
            'lang' => $lang,
            'title' => Seo::format($query !== '' ? $title . ' : ' . $query : $title),
            'description' => '',
            'canonical' => absolute_url('/' . Theme::words()['search']),
            'noindex' => true,
            'breadcrumbs' => [],
        ]);
        $html = Theme::render('list', [
            'lang' => $lang,
            'head' => $head,
            'css' => Theme::css(),
            'current' => '/' . Theme::words()['search'],
            'class' => 'is-search',
            'title' => $title,
            'description' => '',
            'entries' => $results,
            'crumbs' => [],
            'page' => 1,
            'pages' => 1,
            'prev' => null,
            'next' => null,
            'query' => $query,
            'empty' => $query !== '' ? Theme::t('no_results', $lang) : '',
        ]);
        self::html($html, 200, null);
    }

    public static function notFound(): never
    {
        $lang = (string) Settings::get('lang');
        $head = Seo::head([
            'kind' => '404',
            'lang' => $lang,
            'title' => Seo::format(Theme::t('not_found', $lang)),
            'description' => '',
            'canonical' => absolute_url(Req::path()),
            'noindex' => true,
            'breadcrumbs' => [],
        ]);
        self::html(Theme::render('404', ['lang' => $lang, 'head' => $head, 'css' => Theme::css(), 'current' => '', 'class' => 'is-404']), 404, null);
    }

    /** Petite page de message (confirmation d'envoi sans JavaScript…). */
    public static function message(string $title, string $text, int $status = 200): never
    {
        $lang = (string) Settings::get('lang');
        $head = Seo::head(['kind' => 'message', 'lang' => $lang, 'title' => Seo::format($title), 'description' => '',
            'canonical' => absolute_url('/'), 'noindex' => true, 'breadcrumbs' => []]);
        // Lien retour vers la page d'origine seulement si elle est sur ce site (schéma, hôte et port identiques).
        $back = Req::header('Referer');
        $ref = parse_url($back) ?: [];
        $here = parse_url(Req::origin()) ?: [];
        $same = isset($ref['scheme'], $ref['host']) && strtolower($ref['scheme']) === ($here['scheme'] ?? '')
            && strtolower($ref['host']) === strtolower($here['host'] ?? '') && ($ref['port'] ?? null) === ($here['port'] ?? null)
            && !preg_match('~[\\\\\x00-\x1f]~', $back);
        $content = '<section class="notfound wrap"><h1>' . e($title) . '</h1><p>' . e($text) . '</p><p><a class="btn btn-secondary" href="'
            . e($same ? $back : path_to('/')) . '">← ' . e(Theme::t('back_home', $lang)) . '</a></p></section>';
        $html = Theme::partial('layout', ['lang' => $lang, 'head' => $head, 'css' => Theme::css(), 'current' => '', 'class' => 'is-message', 'content' => $content]);
        self::html($html, $status, null);
    }

    /**
     * Page publique d'une capacité ($page : title, content, description) : rendue dans le thème du site, avec l'en-tête
     * SEO (titre, canonical, robots, données structurées) et les en-têtes de sécurité du noyau. La capacité fournit le
     * contenu, jamais les métadonnées : une seule balise canonical, des données structurées cohérentes.
     */
    public static function extension(string $path, array $page, bool $cache): never
    {
        $lang = (string) Settings::get('lang');
        $title = mb_substr((string) ($page['title'] ?? ''), 0, 150);
        $head = Seo::head(['kind' => 'extension', 'lang' => $lang, 'title' => Seo::format($title), 'description' => mb_substr((string) ($page['description'] ?? ''), 0, 300),
            'canonical' => absolute_url($path), 'noindex' => !empty($page['noindex']), 'breadcrumbs' => []]);
        $content = '<section class="wrap ext-page">' . (string) $page['content'] . '</section>';
        $html = Theme::render('extension', ['lang' => $lang, 'head' => $head, 'css' => Theme::css(), 'current' => $path, 'class' => 'is-extension', 'content' => $content, 'inner' => $content]);
        self::html($html, 200, $cache ? $path : null);
    }

    /* ─────────────────────────────── Sortie ─────────────────────────────── */

    /**
     * Envoie une page HTML ; si $cachePath est fourni, la page est mise en cache statique. $nonce : page avec publicité,
     * dont la politique de sécurité autorise les scripts qui portent ce jeton (gardé avec la page en cache).
     */
    private static function html(string $html, int $status, ?string $cachePath, string $nonce = ''): never
    {
        if (self::$preview) {
            $cachePath = null;
            $html = str_replace('</body>', '<script src="' . e(asset('admin/theme-preview.js')) . '" data-base="' . e(Req::base()) . '" defer></script></body>', $html);
        }
        if (self::$edit) {
            // Mode Visuel : ses deux fichiers à la place de theme-preview.js ; jamais en cache ni indexé.
            $cachePath = null;
            $html = str_replace(['</head>', '</body>'], ['<link rel="stylesheet" href="' . e(asset('admin/visual.css')) . '"></head>',
                '<script src="' . e(asset('admin/visual.js')) . '" defer></script></body>'], $html);
        }
        if (self::$shared) {
            $cachePath = null;
        }
        $headers = array_merge(
            ['Content-Type: text/html; charset=utf-8', 'Cache-Control: ' . ($cachePath !== null ? 'public, max-age=0, must-revalidate' : 'no-store')],
            Security::headers('site', Theme::hash(Theme::css()), $nonce, ($rules = Theme::speculationRules()) !== '' ? Theme::hash($rules) : ''),
            self::$edit ? ['X-Robots-Tag: noindex, nofollow'] : []
        );
        if (self::$shared) {
            // Aperçu partagé : bandeau, robots écartés, aucune adresse d'origine transmise (le jeton reste dans l'adresse).
            [$html, $headers] = Share::seal($html, $headers);
        }
        if ($status === 200 && $cachePath !== null) {
            Cache::put($cachePath, $html, $headers);
        }
        self::send($html, $status, $headers);
    }

    /** Fichiers texte générés (robots.txt, sitemap, llms.txt, flux, Markdown). */
    private static function file(string $path, string $body, string $type, array $extra = []): never
    {
        $headers = array_merge(['Content-Type: ' . $type, 'Cache-Control: public, max-age=0, must-revalidate'], Security::headers('text'), $extra);
        Cache::put($path, $body, $headers);
        self::send($body, 200, $headers);
    }

    private static function send(string $body, int $status, array $headers): never
    {
        $tag = substr(md5($body), 0, 16);
        $headers[] = 'ETag: "' . $tag . '"';
        // Même comparaison que le chemin rapide d'index.php : validateur identique, affaibli (W/) ou suffixé par la compression.
        if ($status === 200 && preg_match('~(?:^|[\s,])(?:W/)?"' . $tag . '(?:[-;][a-z]{2,8})?"\s*(?:,|$)~', Req::header('If-None-Match'))) {
            Http::send('', 304, $headers);
        }
        Http::send($body, $status, $headers);
    }
}
