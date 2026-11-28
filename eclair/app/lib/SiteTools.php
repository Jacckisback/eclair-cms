<?php
// SPDX-License-Identifier: AGPL-3.0-only
// Copyright (c) 2026 Thierry Gustin
declare(strict_types=1);

namespace Eclair;

defined('ECLAIR') || exit;

/**
 * Outils du connecteur MCP qui dépassent la rédaction : analyse des pages, apparence, menus, catégories et redirections.
 * Même règle que pour les contenus : lire, et PROPOSER. Une proposition attend dans l'administration, où une personne
 * qui en a le droit la voit dans le formulaire habituel, l'ajuste et l'enregistre : rien ne change sur le site avant ce clic.
 *
 * Chaque outil porte le droit de connexion qu'il exige (« » : rédaction, toujours accordée ; « design » : apparence ;
 * « site » : menus, catégories, redirections — choisis sur l'écran d'accord, voir Mcp::RIGHTS) et le droit du compte
 * (Auth::allows). Mcp ne montre et n'exécute que les outils permis.
 */
final class SiteTools
{
    /** Propositions en attente (hors sauvegardes, comme ai/proposals). */
    private const DIR = 'ai/site';
    private const KEEP_DAYS = 14;
    private const MAX_KEEP = 100;
    public const KINDS = ['design', 'menu', 'category', 'redirect'];

    /** Définitions : name, description, schema, scope (droit de connexion), right (droit du compte), read (lecture seule). */
    public static function definitions(): array
    {
        $str = static fn (string $d = ''): array => $d === '' ? ['type' => 'string'] : ['type' => 'string', 'description' => $d];
        $enum = static fn (array $values, string $d = ''): array => ['type' => 'string', 'enum' => array_values($values)] + ($d !== '' ? ['description' => $d] : []);
        $none = ['type' => 'object', 'properties' => new \stdClass()];
        $direction = ['base' => $str('Optional: id of a shipped direction (see get_design) to start from; the fields you send replace its values'),
            'name' => $str('Two or three evocative words, in the site language'),
            'idea' => $str('One sentence (at most 140 characters): the concrete reference this direction comes from')];
        foreach (['ground' => 'page background', 'surface' => 'bands and cards, a close tone of the ground', 'ink' => 'text', 'muted' => 'secondary text', 'accent' => 'buttons and links'] as $k => $d) {
            $direction[$k] = $str('#rrggbb: ' . $d);
        }
        $direction['display'] = $enum(array_merge(array_keys(Design::FONTS), Design::TEXT), 'Heading typeface');
        $direction['text'] = $enum(Design::TEXT, 'Body typeface (system fonts)');
        foreach (Design::CHOICES as $k => $values) {
            $direction[$k] = $enum($values);
        }
        return [
            [
                'name' => 'get_analysis', 'scope' => '', 'right' => 'content', 'read' => true,
                'description' => 'Éclair\'s own analysis. With an id: the SEO, GEO and Design scores of one page or article and every point to fix or improve, as the editor shows them. '
                    . 'Without id: the published contents with the lowest scores and the internal-link audit of the whole site (broken links, orphan pages, contents no text or menu links to, '
                    . 'key phrases targeted by several contents), to decide what to improve first. Scores are internal quality checks, not a promise of ranking or of being quoted by an AI.',
                'schema' => ['type' => 'object', 'properties' => ['id' => $str('Content id; leave out for the site overview')], 'additionalProperties' => false],
            ],
            [
                'name' => 'get_design', 'scope' => 'design', 'right' => 'settings', 'read' => true,
                'description' => 'The current look of the site (art direction or classic theme) and everything a new art direction may use: colours, heading typefaces, layouts, the shipped directions '
                    . 'and the method to follow. Call it before propose_design.',
                'schema' => $none,
            ],
            [
                'name' => 'propose_design', 'scope' => 'design', 'right' => 'settings', 'read' => false,
                'description' => 'Propose a new look for the whole site as an art direction: five colours, a heading typeface and layout choices, only among the values of get_design (never CSS). '
                    . 'Contrasts are corrected by the site (WCAG): the result returns the colours actually kept. Nothing changes on the site: the person opens review_url, sees the live preview '
                    . 'on their real pages, adjusts and saves. Send every colour unless you start from a "base".',
                'schema' => ['type' => 'object', 'properties' => $direction, 'additionalProperties' => false],
            ],
            [
                'name' => 'get_structure', 'scope' => 'site', 'right' => 'menus', 'read' => true,
                'description' => 'The structure of the site: header and footer menus, categories and redirects, with the ids to use in propose_menu.',
                'schema' => $none,
            ],
            [
                'name' => 'propose_menu', 'scope' => 'site', 'right' => 'menus', 'read' => false,
                'description' => 'Propose the complete list of links of one menu (it replaces the current list once the person saves it from review_url; nothing changes before). '
                    . 'Each item targets an existing content or category by its id, "blog", "shop", a path of the site or an https address.',
                'schema' => ['type' => 'object', 'properties' => [
                    'menu' => $enum(Menus::NAMES, 'main = header, footer = bottom of every page'),
                    'items' => ['type' => 'array', 'description' => 'In display order, 30 at most', 'items' => ['type' => 'object', 'properties' => [
                        'target' => $str('Content id or category id (get_site, get_structure), "blog", "shop", a path like /contact or an https:// address'),
                        'label' => $str('Text of the link; optional for a content, a category, the blog or the shop (their own title is used)'),
                    ], 'required' => ['target'], 'additionalProperties' => false]],
                ], 'required' => ['menu', 'items'], 'additionalProperties' => false],
            ],
            [
                'name' => 'propose_category', 'scope' => 'site', 'right' => 'categories', 'read' => false,
                'description' => 'Propose a new category of articles' . (Shop::enabled() ? ' or products' : '') . '. The person creates it from review_url; it does not exist before, so do not use it in create_draft yet.',
                'schema' => ['type' => 'object', 'properties' => [
                    'kind' => $enum(Shop::enabled() ? ['post', 'product'] : ['post'], 'post = articles' . (Shop::enabled() ? ', product = products of the shop' : '')),
                    'name' => $str('Name shown on the site, 80 characters at most'),
                    'description' => $str('Optional: two or three sentences shown at the top of the category page'),
                    'seo_title' => $str('Optional: title for search engines, 60 characters at most'),
                ], 'required' => ['name'], 'additionalProperties' => false],
            ],
            [
                'name' => 'propose_redirect', 'scope' => 'site', 'right' => 'redirects', 'read' => false,
                'description' => 'Propose a redirect from an address of the site that no longer exists to a page that does (the person adds it from review_url). Never from the address of a published page.',
                'schema' => ['type' => 'object', 'properties' => [
                    'from' => $str('Old path on this site, e.g. /old-page'),
                    'to' => $str('New path on this site (the path of an existing content), or an https:// address'),
                    'temporary' => ['type' => 'boolean', 'description' => 'true for a temporary redirect (302); default: permanent (301)'],
                ], 'required' => ['from', 'to'], 'additionalProperties' => false],
            ],
        ];
    }

    /**
     * Exécute un outil pour ce compte. Renvoie ['result' => données pour le modèle, 'error' => bool,
     * 'review' => adresse (administration) où la personne voit la proposition, 'log' => libellé pour le journal du connecteur].
     */
    public static function run(string $name, array $in, array $user, string $client = ''): array
    {
        Content::forget();
        Store::forget();
        try {
            return match ($name) {
                'get_analysis' => self::ok(self::analysis($in)),
                'get_design' => self::ok(self::design()),
                'propose_design' => self::proposeDesign($in, $user, $client),
                'get_structure' => self::ok(self::structure()),
                'propose_menu' => self::proposeMenu($in, $user, $client),
                'propose_category' => self::proposeCategory($in, $user, $client),
                'propose_redirect' => self::proposeRedirect($in, $user, $client),
                default => self::fail('Unknown tool "' . $name . '".'),
            };
        } catch (\RuntimeException $e) {
            return self::fail($e->getMessage());
        }
    }

    private static function ok(array $result): array
    {
        return ['result' => $result, 'error' => isset($result['error']), 'review' => '', 'log' => ''];
    }

    private static function fail(string $message): array
    {
        return ['result' => ['error' => $message], 'error' => true, 'review' => '', 'log' => ''];
    }

    /* ─────────────────────────────── Analyse ─────────────────────────────── */

    private static function analysis(array $in): array
    {
        $id = preg_replace('/[^a-z0-9]/', '', (string) ($in['id'] ?? '')) ?? '';
        if ($id !== '') {
            $item = Content::get($id);
            if (!$item) {
                return ['error' => 'No content with id "' . $id . '". Use search_content to find ids.'];
            }
            $a = Analyzer::run($item);
            $todo = ['seo' => [], 'geo' => [], 'design' => []];
            $good = 0;
            foreach ($a['checks'] as $c) {
                if ($c['status'] === 'good') {
                    $good++;
                } else {
                    $todo[$c['group']][] = ['level' => $c['status'] === 'bad' ? 'to fix' : 'to improve', 'point' => $c['label']];
                }
            }
            $entry = Content::entry($item);
            return ['id' => $id, 'type' => $item['type'], 'title' => $item['title'], 'path' => Content::path($entry),
                'status' => $item['status'] === 'draft' ? 'draft' : ((int) $item['date'] > time() ? 'scheduled' : 'published'),
                'words' => $a['words'], 'seo_score' => $a['seo'], 'geo_score' => $a['geo'], 'design_score' => $a['design'],
                'points_ok' => $good, 'to_do' => array_filter($todo)];
        }
        // Vue d'ensemble : contenus en ligne, les notes les plus basses d'abord (notes de l'index, calculées à l'enregistrement).
        $rows = [];
        $sum = ['seo' => 0, 'geo' => 0];
        foreach (Content::index() as $e) {
            if (!Content::visible($e) || !empty($e['noindex'])) {
                continue;
            }
            $seo = (int) ($e['score']['seo'] ?? 0);
            $geo = (int) ($e['score']['geo'] ?? 0);
            $sum['seo'] += $seo;
            $sum['geo'] += $geo;
            $rows[] = ['id' => $e['id'], 'type' => $e['type'], 'title' => $e['title'], 'path' => Content::path($e), 'seo_score' => $seo, 'geo_score' => $geo,
                'words' => (int) $e['words'], 'updated' => date('Y-m-d', (int) $e['updated'])];
        }
        $n = count($rows);
        usort($rows, static fn (array $a, array $b): int => ($a['seo_score'] + $a['geo_score']) <=> ($b['seo_score'] + $b['geo_score']) ?: strcmp($a['updated'], $b['updated']));
        return ['published' => $n, 'average_seo' => $n ? (int) round($sum['seo'] / $n) : 0, 'average_geo' => $n ? (int) round($sum['geo'] / $n) : 0,
            'weakest' => array_slice($rows, 0, 20),
            'internal_links' => self::links(),
            'next' => 'Call get_analysis with an id for the points to fix, then update_content or update_sections.'];
    }

    /**
     * Liens internes du site entier (SiteAudit) pour la vue d'ensemble : nombres exacts, et les premiers constats de chaque
     * liste. L'audit est borné en temps et gardé tant que le site ne change pas : le demander ici ne coûte qu'une lecture.
     */
    private static function links(): array
    {
        $a = SiteAudit::run();
        $short = static fn (array $rows, int $max = 10): array => array_map(static fn (array $r): array => array_filter([
            'id' => (string) ($r['id'] ?? ''), 'title' => (string) ($r['title'] ?? ''), 'path' => (string) ($r['path'] ?? ''), 'type' => (string) ($r['type'] ?? ''),
            'links_received' => (int) ($r['in'] ?? 0), 'links_given' => (int) ($r['out'] ?? 0),
            'broken' => array_map(static fn (array $l): string => $l['url'] . ' (' . $l['reason'] . ')', array_slice((array) ($r['links'] ?? []), 0, 5)),
            'menu' => (string) ($r['menu'] ?? ''),
        ], static fn (mixed $v): bool => $v !== '' && $v !== []), array_slice($rows, 0, $max));
        return [
            'analysed' => $a['analyzed'] . ' of ' . $a['total'] . ' published contents' . ($a['limited'] ? ' (the most recent ones only)' : ''),
            'counts' => $a['counts'],
            'broken_links' => $short($a['broken']),
            'orphan_pages' => $short($a['orphans']),
            'not_linked_from_any_text_or_menu' => $short($a['unlinked']),
            'same_key_phrase' => array_map(static fn (array $g): array => ['key_phrase' => (string) $g['keyword'], 'lang' => (string) $g['lang'], 'contents' => $short((array) $g['items'], 5)],
                array_slice($a['cannibalization'], 0, 10)),
            'how' => 'broken_links: fix the link with update_content (replace) or prepare a redirect. orphan_pages and not_linked: add a link from a related content (2 to 4 internal links per article) '
                . 'or propose a menu entry. same_key_phrase: give each content its own key phrase, or merge them.',
        ];
    }

    /* ─────────────────────────────── Apparence ─────────────────────────────── */

    private static function design(): array
    {
        $a = (array) Settings::get('appearance');
        $cur = !empty($a['direction']) ? Design::normalize($a['direction']) : null;
        $theme = Themes::active();
        $fonts = [];
        foreach (Design::FONTS as $id => [$family, , $kind, $for]) {
            $fonts[$id] = $family . ' (' . $kind . '): ' . $for;
        }
        $shipped = [];
        foreach (Design::DIRECTIONS as $id => $d) {
            $shipped[$id] = array_diff_key($d, ['name' => 1]);
        }
        $lang = Content::LANGS[(string) Settings::get('lang')] ?? 'French';
        return [
            'current' => ($cur ? ['style' => 'art direction', 'direction' => array_diff_key($cur, ['on_accent' => 1, 'link' => 1, 'scheme' => 1])]
                : ['style' => 'classic theme', 'theme' => (string) ($a['theme'] ?? 'eclair'), 'accent' => (string) ($a['accent'] ?? '')])
                + ['header' => (string) ($a['header'] ?? 'left'), 'dark_mode' => ($a['dark'] ?? 'auto') === 'auto' ? 'follows the visitor' : 'always light',
                    'logo' => Media::get((string) ($a['logo'] ?? '')) ? 'yes' : 'no']
                + ($theme ? ['site_theme' => $theme['name'] . ': a custom theme package is active; an art direction still sets its colours and typefaces only where the theme follows Éclair\'s variables'] : []),
            'heading_typefaces' => $fonts,
            'text_typefaces' => Design::TEXT,
            'choices' => Design::CHOICES,
            'shipped_directions' => $shipped,
            'how' => "Propose ONE direction with propose_design, unless the person asks for several (each call is a separate proposal). "
                . "The method below was written for three proposals at once: apply it to yours.\n"
                . Design::method() . Design::values('(the ids of "heading_typefaces")', $lang)
                . 'Read the site first (get_site, the home page with get_content): the direction must come from this business, not from a template.',
        ];
    }

    private static function proposeDesign(array $in, array $user, string $client): array
    {
        $base = (string) ($in['base'] ?? '');
        if ($base !== '' && !isset(Design::DIRECTIONS[$base])) {
            return self::fail('Unknown base "' . $base . '". Shipped directions: ' . implode(', ', array_keys(Design::DIRECTIONS)) . '.');
        }
        $asked = array_filter(array_intersect_key($in, array_flip(array_merge(['name', 'idea', 'ground', 'surface', 'ink', 'muted', 'accent', 'display', 'text'], array_keys(Design::CHOICES)))),
            static fn (mixed $v): bool => is_string($v) && trim($v) !== '');
        $wrong = [];
        foreach (['display' => array_merge(array_keys(Design::FONTS), Design::TEXT), 'text' => Design::TEXT] + Design::CHOICES as $k => $allowed) {
            if (isset($asked[$k]) && !in_array($asked[$k], $allowed, true)) {
                $wrong[] = $k . ' "' . mb_substr($asked[$k], 0, 40) . '" (allowed: ' . implode(', ', $allowed) . ')';
            }
        }
        foreach (['ground', 'surface', 'ink', 'muted', 'accent'] as $k) {
            if (isset($asked[$k]) && !preg_match('/^#[0-9a-f]{6}\z/i', $asked[$k])) {
                $wrong[] = $k . ' "' . mb_substr($asked[$k], 0, 40) . '" (a colour like #1a2b3c)';
            } elseif (!isset($asked[$k]) && $base === '') {
                $wrong[] = $k . ' (missing: send the five colours, or a "base")';
            }
        }
        if ($wrong) {
            return self::fail('Not proposed. Fix these values, taken from get_design: ' . implode('; ', $wrong) . '.');
        }
        $pid = random_id();
        $d = Design::normalize(['id' => 'ia-' . substr($pid, 0, 8)] + $asked + ($base !== '' ? Design::DIRECTIONS[$base] : []));
        if ($d === null) {
            return self::fail('Not proposed: the direction could not be read. Send the five colours as #rrggbb.');
        }
        $adjusted = [];
        foreach (['ground', 'surface', 'ink', 'muted', 'accent'] as $k) {
            $sent = strtolower((string) ($asked[$k] ?? ($base !== '' ? Design::DIRECTIONS[$base][$k] : '')));
            if ($sent !== $d[$k]) {
                $adjusted[$k] = $sent . ' → ' . $d[$k];
            }
        }
        self::store($pid, 'design', $d, $user, $client);
        $kept = array_diff_key($d, ['id' => 1, 'on_accent' => 1, 'link' => 1, 'scheme' => 1]);
        return ['result' => ['done' => 'Design proposal ready, NOT applied: give the person review_url. They see it on their real pages, adjust it and save to apply it.',
            'direction' => $kept] + ($adjusted ? ['colours_adjusted_for_contrast' => $adjusted] : []),
            'error' => false, 'review' => admin_url('settings?tab=appearance&proposal=' . $pid),
            'log' => $d['name'] !== '' ? $d['name'] : t('direction artistique')];
    }

    /* ───────────────────────── Menus, catégories, redirections ───────────────────────── */

    private static function structure(): array
    {
        $menus = [];
        foreach (Menus::NAMES as $name) {
            $menus[$name] = [];
            foreach (Menus::raw($name) as $item) {
                $menus[$name][] = array_filter(['type' => (string) ($item['type'] ?? ''), 'id' => (string) ($item['id'] ?? ''),
                    'label' => (string) ($item['label'] ?? ''), 'url' => (string) ($item['url'] ?? '')], static fn (string $v): bool => $v !== '');
            }
        }
        $counts = Categories::counts('post') + Categories::counts('product');
        $cats = [];
        foreach (Categories::all() as $c) {
            if ($c['kind'] !== 'product' || Shop::enabled()) {
                $cats[] = ['id' => $c['id'], 'kind' => $c['kind'], 'name' => $c['name'], 'path' => Categories::path($c), 'contents' => (int) ($counts[$c['id']] ?? 0)];
            }
        }
        $redirects = array_reverse(Redirects::listing());
        return [
            'menus' => $menus,
            'categories' => $cats,
            'blog' => Settings::get('blog.enabled') ? ['path' => Content::blogPath(), 'title' => (string) Settings::get('blog.title')] : 'disabled',
            'shop' => Shop::enabled() ? ['path' => Shop::path(), 'title' => Shop::title()] : 'closed',
            'redirects' => ['total' => count($redirects), 'latest' => array_map(static fn (array $r): array => ['from' => (string) $r['from'], 'to' => (string) $r['to'],
                'code' => (int) ($r['code'] ?? 301), 'used' => (int) ($r['hits'] ?? 0)], array_slice($redirects, 0, 30))],
            'how' => 'Menu items of type "content" and "category" carry the id of a page, article, product or category; "link" items carry a url. Content ids and paths: get_site and search_content.',
        ];
    }

    private static function proposeMenu(array $in, array $user, string $client): array
    {
        $name = (string) ($in['menu'] ?? '');
        if (!in_array($name, Menus::NAMES, true)) {
            return self::fail('Unknown menu: use "main" (header) or "footer".');
        }
        $index = Content::index();
        $items = [];
        $shown = [];
        $wrong = [];
        foreach (array_slice(array_values(array_filter(is_array($in['items'] ?? null) ? $in['items'] : [], 'is_array')), 0, 30) as $i) {
            $target = trim((string) ($i['target'] ?? ''));
            $label = Sanitize::text($i['label'] ?? '', 60);
            $id = preg_match('/^[a-z0-9]{1,32}$/', $target) ? $target : '';
            // Un chemin du site qui mène à un contenu devient un lien vers ce contenu : il suit son adresse si elle change.
            if ($id === '' && str_starts_with($target, '/') && !str_starts_with($target, '//') && ($found = Content::findByPath(Redirects::normalize($target)))) {
                $id = (string) $found['id'];
            }
            if ($target === 'blog' && Settings::get('blog.enabled')) {
                $items[] = ['type' => 'blog', 'id' => '', 'label' => $label, 'url' => ''];
                $shown[] = $label !== '' ? $label : (string) Settings::get('blog.title');
            } elseif ($target === 'shop' && Shop::enabled()) {
                $items[] = ['type' => 'shop', 'id' => '', 'label' => $label, 'url' => ''];
                $shown[] = $label !== '' ? $label : Shop::title();
            } elseif ($id !== '' && isset($index[$id])) {
                $items[] = ['type' => 'content', 'id' => $id, 'label' => $label, 'url' => ''];
                $shown[] = ($label !== '' ? $label : $index[$id]['title']) . (Content::visible($index[$id]) ? '' : ' (not published yet: hidden until it is)');
            } elseif ($id !== '' && ($cat = Categories::get($id)) && ($cat['kind'] !== 'product' || Shop::enabled())) {
                $items[] = ['type' => 'category', 'id' => $id, 'label' => $label, 'url' => ''];
                $shown[] = $label !== '' ? $label : $cat['name'];
            } elseif (preg_match('~^(https?://|/(?!/))~i', $target) && ($url = Sanitize::url($target)) !== '' && $label !== '') {
                $items[] = ['type' => 'link', 'id' => '', 'label' => $label, 'url' => $url];
                $shown[] = $label . ' → ' . $url;
            } else {
                $wrong[] = mb_substr($target, 0, 80);
            }
        }
        if ($wrong || !$items) {
            return self::fail($wrong ? 'Not proposed. These targets are unknown, or are links without a label: "' . implode('", "', $wrong)
                . '". Use a content or category id from get_site or get_structure, "blog", "shop", or a path or https address with a label.' : 'Not proposed: a menu needs at least one item.');
        }
        $pid = random_id();
        self::store($pid, 'menu', ['name' => $name, 'items' => $items], $user, $client);
        return ['result' => ['done' => 'Menu proposal ready, NOT applied: give the person review_url. They check the links and save to apply them.', 'menu' => $name, 'items' => $shown],
            'error' => false, 'review' => admin_url('menus?proposal=' . $pid),
            'log' => $name === 'main' ? t('Menu principal : {n} lien(s)', ['n' => count($items)]) : t('Menu du pied de page : {n} lien(s)', ['n' => count($items)])];
    }

    private static function proposeCategory(array $in, array $user, string $client): array
    {
        $kind = ($in['kind'] ?? '') === 'product' ? 'product' : 'post';
        if ($kind === 'product' && !Shop::enabled()) {
            return self::fail('The shop is closed: only article categories can be proposed.');
        }
        $name = Sanitize::text($in['name'] ?? '', 80);
        if ($name === '') {
            return self::fail('Not proposed: a category needs a name.');
        }
        foreach (Categories::of($kind) as $c) {
            if (mb_strtolower($c['name']) === mb_strtolower($name)) {
                return self::fail('This category already exists (id ' . $c['id'] . ', ' . Categories::path($c) . '): use it.');
            }
        }
        $pid = random_id();
        self::store($pid, 'category', ['kind' => $kind, 'name' => $name, 'description' => Sanitize::multiline($in['description'] ?? '', 1000),
            'seo_title' => Sanitize::text($in['seo_title'] ?? '', 120)], $user, $client);
        return ['result' => ['done' => 'Category proposal ready, NOT created: give the person review_url. They create it with one click; it has no id before that.', 'name' => $name, 'kind' => $kind],
            'error' => false, 'review' => admin_url('categories?kind=' . $kind . '&proposal=' . $pid), 'log' => $name];
    }

    private static function proposeRedirect(array $in, array $user, string $client): array
    {
        $from = Redirects::normalize((string) ($in['from'] ?? ''));
        $to = trim((string) ($in['to'] ?? ''));
        $external = preg_match('~^https?://~i', $to) === 1;
        $target = $external ? Sanitize::url($to) : Redirects::normalize($to);
        if ($from === '/' || $to === '' || $target === '' || (!$external && !str_starts_with($to, '/'))) {
            return self::fail('Not proposed: "from" is an old path of this site (not the home page), "to" a path of this site or an https:// address.');
        }
        // Une proposition ne part jamais d'une adresse réservée, même pour un administrateur : il l'ajoute lui-même s'il le veut.
        if (!Redirects::allowed($from, false) || mb_strlen($from) > Redirects::MAX_LENGTH || (!$external && mb_strlen($target) > Redirects::MAX_LENGTH)) {
            return self::fail('Not proposed: this address is reserved or too long.');
        }
        if ($from === $target) {
            return self::fail('Not proposed: both addresses are the same.');
        }
        $live = Content::findByPath($from);
        if ($live && Content::visible($live)) {
            return self::fail('Not proposed: a published content answers at ' . $from . ' ("' . $live['title'] . '"). Redirects are for addresses that no longer exist.');
        }
        $known = $external || $target === '/' || Content::findByPath($target) !== null || Redirects::find($target) !== null;
        $pid = random_id();
        $code = !empty($in['temporary']) ? 302 : 301;
        self::store($pid, 'redirect', ['from' => $from, 'to' => $target, 'code' => $code], $user, $client);
        return ['result' => ['done' => 'Redirect proposal ready, NOT added: give the person review_url. They add it with one click.', 'from' => $from, 'to' => $target, 'code' => $code]
            + ($known ? [] : ['warning' => 'No content was found at "' . $target . '": check this path (categories, the blog and the shop are fine).'])
            + (($old = Redirects::find($from)) ? ['replaces' => 'the existing redirect to ' . $old['to']] : []),
            'error' => false, 'review' => admin_url('redirects?proposal=' . $pid), 'log' => $from . ' → ' . $target];
    }

    /* ─────────────────────────────── Propositions ─────────────────────────────── */

    private static function store(string $pid, string $kind, array $data, array $user, string $client): void
    {
        $times = [];
        foreach (Store::names(self::DIR) as $name) {
            $times[$name] = (int) @filemtime(Store::file($name));
        }
        arsort($times);
        $kept = 0;
        foreach ($times as $name => $time) {
            if ($time < time() - self::KEEP_DAYS * 86400 || ++$kept >= self::MAX_KEEP) {
                Store::delete($name);
            }
        }
        Store::write(self::DIR . '/' . $pid, ['id' => $pid, 'kind' => $kind, 'user' => (string) $user['id'], 'client' => Sanitize::text($client, 60), 'data' => $data, 'created' => time()]);
    }

    /**
     * Proposition en attente, pour l'écran qui la présente (?proposal=…) : null si elle n'existe plus, n'est pas de ce type,
     * ou a plus de 14 jours. L'écran lui-même exige déjà le droit de modifier ce réglage.
     */
    public static function pending(string $kind, string $pid): ?array
    {
        $pid = preg_replace('/[^a-z0-9]/', '', $pid) ?? '';
        $p = $pid !== '' && strlen($pid) <= 32 ? Store::read(self::DIR . '/' . $pid) : null;
        if (!is_array($p) || ($p['kind'] ?? '') !== $kind || !is_array($p['data'] ?? null) || (int) ($p['created'] ?? 0) < time() - self::KEEP_DAYS * 86400) {
            return null;
        }
        return ['id' => $pid, 'client' => (string) ($p['client'] ?? ''), 'created' => (int) $p['created'], 'data' => $p['data']];
    }

    /** Proposition traitée (appliquée ou écartée) : elle disparaît. */
    public static function done(string $kind, string $pid): void
    {
        if (self::pending($kind, $pid) !== null) {
            Store::delete(self::DIR . '/' . (string) preg_replace('/[^a-z0-9]/', '', $pid));
        }
    }

    /** Nombre de propositions en attente (tableau de bord de l'assistant). */
    public static function waiting(): int
    {
        return count(Store::names(self::DIR));
    }
}
