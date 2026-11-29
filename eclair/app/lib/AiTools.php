<?php
// SPDX-License-Identifier: AGPL-3.0-only
// Copyright (c) 2026 Thierry Gustin
declare(strict_types=1);

namespace Eclair;

defined('ECLAIR') || exit;

/**
 * Outils de l'assistant IA. Ce que l'IA peut faire est volontairement borné : chercher et lire les contenus,
 * créer des BROUILLONS, modifier un brouillon (annulable) ou PROPOSER une modification d'un contenu publié
 * (appliquée d'un clic par la personne), chercher et créer des images. Elle ne publie, ne supprime et ne règle rien.
 */
final class AiTools
{
    private const MAX_DRAFTS = 4;
    private const MAX_IMAGES = 3;
    private const MAX_UPDATES = 8;
    /** Opérations de mise en page par appel de update_sections. */
    private const MAX_OPERATIONS = 20;
    private const KEEP_DAYS = 14; // annulations et propositions en attente
    /** Annulations et propositions gardées au plus (les plus récentes) : leur dossier reste petit et vite parcouru. */
    private const MAX_KEEP = 1000;
    /**
     * Brouillons que l'IA (assistant, connecteur MCP, « Crée ta page avec l'IA ») peut trouver sur le site avant de cesser
     * d'en créer : la personne publie ou supprime les siens d'abord. Elle ne publie ni ne supprime rien elle-même : une boucle
     * ne peut donc jamais remplir le site (Content::MAX_ITEMS) au point d'empêcher l'équipe de créer ses contenus.
     */
    public const MAX_SITE_DRAFTS = 500;

    /** Dossiers déjà nettoyés pendant cette requête : un tour qui enchaîne les modifications ne les parcourt qu'une fois. */
    private static array $pruned = [];

    /** Définitions envoyées au modèle (schémas JSON). */
    public static function definitions(): array
    {
        $str = static fn (string $d = ''): array => $d === '' ? ['type' => 'string'] : ['type' => 'string', 'description' => $d];
        $qa = ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['question' => $str(), 'answer' => $str('2-4 sentences, Markdown allowed')],
            'required' => ['question', 'answer'], 'additionalProperties' => false]];
        $person = ['type' => 'object', 'properties' => [
            'name' => $str(), 'role' => $str('Job title'), 'bio' => $str('1-3 sentences, only facts given by the user or the site'),
            'photo' => $str('media id of the portrait (optional)'), 'link' => $str('Profile URL, e.g. LinkedIn (optional)'),
        ], 'required' => ['name'], 'additionalProperties' => false];
        $shop = Shop::enabled();
        $availability = ['type' => 'string', 'enum' => array_keys(Shop::AVAILABILITY)];
        $product = ['type' => 'object', 'description' => 'Products only. Use ONLY values given by the user: never invent a price, a discount, a payment link, a brand or a code; leave them out instead.', 'properties' => [
            'price' => $str('Price given by the user, e.g. "29.90"'),
            'compare' => $str('Former price, only if the user mentions a discount'),
            'availability' => $availability,
            'link' => $str('Payment link given by the user (Stripe, PayPal or Revolut Business)'),
            'brand' => $str(), 'sku' => $str('Reference'), 'gtin' => $str('Barcode (EAN, UPC)'),
            'condition' => ['type' => 'string', 'enum' => array_keys(Shop::CONDITIONS)],
            'digital' => ['type' => 'boolean', 'description' => 'Digital product or service: nothing to ship'],
            'gallery' => ['type' => 'array', 'items' => $str(), 'description' => 'media ids of the extra photos (the main photo goes in "image")'],
            'variants' => ['type' => 'array', 'description' => 'Sizes, colours… with their price and payment link when given',
                'items' => ['type' => 'object', 'properties' => ['label' => $str(), 'price' => $str(), 'link' => $str(), 'availability' => $availability], 'required' => ['label'], 'additionalProperties' => false]],
        ], 'additionalProperties' => false];
        $tools = [
            [
                'name' => 'search_content',
                'description' => 'Search the site\'s pages, articles and products by keywords (title and text). With an empty query, lists the most recent content. Use it to avoid duplicates, to find the content to change (for example the team page) and to choose internal links.',
                'schema' => ['type' => 'object', 'properties' => [
                    'query' => $str('Keywords; empty to list recent content'),
                    'type' => ['type' => 'string', 'enum' => ['any', 'post', 'page', 'product']],
                ], 'additionalProperties' => false],
            ],
            [
                'name' => 'get_content',
                'description' => 'Read one page or article: metadata and full text as Markdown (images appear as media:ID, special blocks in [brackets]).',
                'schema' => ['type' => 'object', 'properties' => ['id' => $str()], 'required' => ['id'], 'additionalProperties' => false],
            ],
            [
                'name' => 'create_draft',
                'description' => 'Create a new ' . ($shop ? 'article, page or product' : 'article or page') . ' as a DRAFT (never published: the user publishes it). Returns its id and its SEO/GEO scores out of 100.',
                'schema' => ['type' => 'object', 'properties' => [
                    'type' => ['type' => 'string', 'enum' => $shop ? ['post', 'page', 'product'] : ['post', 'page'], 'description' => 'post = blog article, page = site page' . ($shop ? ', product = product sheet of the shop' : '')],
                    'title' => $str('Title shown on the page (H1)'),
                    'body' => $str('Content in Markdown, without the title and without the FAQ (optional when sections are given; it then follows them)'),
                    'sections' => ['type' => 'array', 'items' => self::sectionSchema(), 'description' => 'Page layout made of sections (landing pages, home, services, about…), in order. '
                        . 'A first "hero" becomes the H1 and replaces the title on the page.'],
                    'summary' => $str('« L’essentiel »: 2-3 sentences, 25-90 words, a direct answer AI engines can quote'),
                    'keyword' => $str('Main key phrase (2-4 words)'),
                    'seo_title' => $str('Max 60 characters'),
                    'seo_description' => $str('120-155 characters'),
                    'slug' => $str('Short URL slug (optional)'),
                    'category' => $str('Category id from the context, of the same kind as the content (articles or products, optional)'),
                    'image' => $str('media id of the featured image, or of the main photo of a product (optional)'),
                    'faq' => $qa,
                    'team' => ['type' => 'array', 'items' => $person, 'description' => 'Team members block (pages, optional)'],
                    'lang' => $str('Content language code if different from the site language (optional)'),
                    'translation_of' => $str('Optional: id of the content of the same type that this draft translates into "lang". Both are then linked as translations of each other (hreflang once published)'),
                ] + ($shop ? ['product' => $product] : []), 'required' => ['type', 'title'], 'additionalProperties' => false],
            ],
            [
                'name' => 'update_content',
                'description' => 'Change an existing page or article. Send only what changes. A draft is updated directly (the user can undo); for published content the changes become a proposal the user previews and applies in one click; the content open in the editor is changed in the editor.',
                'schema' => ['type' => 'object', 'properties' => [
                    'id' => $str(),
                    'note' => $str('What you change, in the user\'s language, under 12 words'),
                    'title' => $str(),
                    'summary' => $str('« L’essentiel »'),
                    'keyword' => $str(),
                    'seo_title' => $str(),
                    'seo_description' => $str(),
                    'image' => $str('media id of the new featured image'),
                    'replace' => ['type' => 'array', 'description' => 'Rewrite passages: exact text copied from get_content, and its replacement (Markdown inline allowed)',
                        'items' => ['type' => 'object', 'properties' => ['find' => $str(), 'replace' => $str()], 'required' => ['find', 'replace'], 'additionalProperties' => false]],
                    'append' => $str('New Markdown section(s) to add'),
                    'after_heading' => $str('Exact text of the heading after whose section "append" is inserted (default: end of content)'),
                    'faq' => $qa,
                    'team_member' => $person,
                ] + ($shop ? ['product' => ['description' => 'Products only: fields to change (price, availability, payment link…), only with values given by the user'] + $product] : []), 'required' => ['id', 'note'], 'additionalProperties' => false],
            ],
            [
                'name' => 'update_sections',
                'description' => 'Change the layout of an existing page or article, section by section: replace, insert, move or remove a section (banner, features, FAQ, button, paragraph…). '
                    . 'Positions are those of the "sections" list returned by get_content; operations apply in order, each one to the result of the previous one, and the result returns the new list. '
                    . 'Same rule as update_content: a draft is updated directly (the user can undo), published content gets a proposal. To rewrite a sentence, use update_content instead.',
                'schema' => ['type' => 'object', 'properties' => [
                    'id' => $str(),
                    'note' => $str('What you change, in the user\'s language, under 12 words'),
                    'operations' => ['type' => 'array', 'description' => 'At most ' . self::MAX_OPERATIONS . ' operations', 'items' => ['type' => 'object', 'properties' => [
                        'action' => ['type' => 'string', 'enum' => ['replace', 'insert', 'move', 'remove']],
                        'position' => ['type' => 'integer', 'description' => 'Position of the section, starting at 1. insert: the position the new section takes (0 or beyond the last one: at the end)'],
                        'to' => ['type' => 'integer', 'description' => 'move only: the position the section takes'],
                        'section' => ['description' => 'replace and insert: the new section'] + self::sectionSchema(),
                    ], 'required' => ['action', 'position'], 'additionalProperties' => false]],
                ], 'required' => ['id', 'note', 'operations'], 'additionalProperties' => false],
            ],
            [
                'name' => 'find_media',
                'description' => 'Search the media library by file name or description. Returns media ids usable in content (images, portraits).',
                'schema' => ['type' => 'object', 'properties' => ['query' => $str('Keywords; empty for the latest images')], 'additionalProperties' => false],
            ],
        ];
        // Site repris de WordPress : le bilan du dernier import, pour finir la migration contenu par contenu.
        if (Store::exists('ext/wordpress/pjob') && Extensions::enabled('wordpress')) {
            $tools[] = [
                'name' => 'get_migration',
                'description' => 'After a WordPress migration: what was imported, the old addresses that no longer answer, the contents imported as drafts and what is left to finish by hand (shortcodes left as text, forms, widgets, files not taken over), with the reason for each. Use it when the user asks to check or finish the migration.',
                'schema' => ['type' => 'object', 'properties' => new \stdClass()],
            ];
        }
        if (Ai::imager() !== '') {
            $tools[] = [
                'name' => 'generate_image',
                'description' => 'Create an image with the image AI and add it to the media library. Takes 10 to 60 seconds and costs about $'
                    . number_format(Ai::IMAGES[Ai::imager()][2], 2) . '. Returns its media id.',
                'schema' => ['type' => 'object', 'properties' => [
                    'prompt' => $str('Detailed visual description in English, 40-90 words'),
                    'alt' => $str('Alternative text in the content language, under 125 characters'),
                    'format' => ['type' => 'string', 'enum' => ['landscape', 'square', 'portrait']],
                    'name' => $str('Short file name, 2-5 words'),
                ], 'required' => ['prompt', 'alt'], 'additionalProperties' => false],
            ];
        }
        return $tools;
    }

    /** Libellé affiché pendant l'exécution d'un outil. */
    public static function status(string $name): string
    {
        return match ($name) {
            'search_content' => t('Recherche dans le site…'),
            'get_migration' => t('Lecture du bilan de migration…'),
            'get_content' => t('Lecture du contenu…'),
            'create_draft' => t('Rédaction du brouillon…'),
            'update_content', 'update_sections' => t('Préparation des modifications…'),
            'find_media' => t('Recherche dans la médiathèque…'),
            'generate_image' => t('Création de l’image (10 à 60 secondes)…'),
            default => t('Travail en cours…'),
        };
    }

    /**
     * Exécute un outil. $ctx : user, editing (contenu ouvert dans l'éditeur : id + item), turn (compteurs du tour).
     * Renvoie ['result' => données pour le modèle, 'card' => carte à afficher ou null, 'error' => bool].
     */
    public static function run(string $name, array $in, array &$ctx): array
    {
        // Chaque outil part des données enregistrées, pas de celles gardées depuis le début de la demande : un contenu publié
        // ou dépublié entre-temps (par la personne, dans un autre onglet) est vu tel qu'il est.
        Content::forget();
        Store::forget();
        try {
            return match ($name) {
                'search_content' => ['result' => self::search($in), 'card' => null, 'error' => false],
                'get_migration' => ['result' => Extensions::invoke('wordpress', 'migration') ?? ['error' => 'No finished WordPress import on this site.'], 'card' => null, 'error' => false],
                'get_content' => self::read($in, $ctx),
                'create_draft' => self::create($in, $ctx),
                'update_content' => self::update(array_diff_key($in, ['operations' => 1]), $ctx),
                'update_sections' => self::update(['id' => $in['id'] ?? '', 'note' => $in['note'] ?? '', 'operations' => is_array($in['operations'] ?? null) ? $in['operations'] : []], $ctx),
                'find_media' => ['result' => self::findMedia((string) ($in['query'] ?? '')), 'card' => null, 'error' => false],
                'generate_image' => self::image($in, $ctx),
                default => self::fail('Unknown tool "' . $name . '". Available: search_content, get_content, create_draft, update_content, update_sections, find_media'
                    . (Ai::imager() !== '' ? ', generate_image' : '') . '.'),
            };
        } catch (\RuntimeException $e) {
            return self::fail($e->getMessage());
        }
    }

    private static function fail(string $message): array
    {
        return ['result' => ['error' => $message], 'card' => null, 'error' => true];
    }

    /* ─────────────────────────────── Lecture ─────────────────────────────── */

    private static function search(array $in): array
    {
        $type = in_array($in['type'] ?? '', ['post', 'page', 'product'], true) ? $in['type'] : '';
        $terms = Content::terms((string) ($in['query'] ?? ''));
        // Texte des contenus publiés seulement (Content::save) : un brouillon est trouvé par son titre, son adresse et son extrait.
        $texts = Store::read('search', []);
        $found = [];
        foreach (Content::index() as $id => $e) {
            if ($type !== '' && $e['type'] !== $type) {
                continue;
            }
            $score = 1;
            if ($terms) {
                $hay = mb_strtolower($e['title'] . ' ' . $e['slug'] . ' ' . $e['excerpt']);
                $body = mb_strtolower((string) ($texts[$id] ?? ''));
                $score = 0;
                foreach ($terms as $w) {
                    $score += (str_contains($hay, $w) ? 5 : 0) + min(3, substr_count($body, $w));
                }
            }
            if ($score > 0) {
                $found[] = [$score, $e];
            }
        }
        usort($found, fn ($a, $b) => $b[0] <=> $a[0] ?: $b[1]['updated'] <=> $a[1]['updated']);
        return ['results' => array_map(fn ($f) => self::summary($f[1]), array_slice($found, 0, 15))];
    }

    private static function summary(array $e): array
    {
        return [
            'id' => $e['id'], 'type' => $e['type'], 'title' => $e['title'], 'status' => self::state($e),
            'path' => Content::path($e), 'lang' => $e['lang'], 'words' => $e['words'], 'excerpt' => excerpt($e['excerpt'], 160),
        ];
    }

    private static function state(array $e): string
    {
        return $e['status'] === 'draft' ? 'draft' : ((int) $e['date'] > time() ? 'scheduled' : 'published');
    }

    private static function read(array $in, array $ctx): array
    {
        $id = preg_replace('/[^a-z0-9]/', '', (string) ($in['id'] ?? '')) ?? '';
        $item = ($ctx['editing']['id'] ?? '') === $id && $id !== '' ? $ctx['editing']['item'] : Content::get($id);
        if (!$item) {
            return self::fail('No content with id "' . $id . '". Use search_content to find ids.');
        }
        $entry = Content::entry($item + ['score' => ['seo' => 0, 'geo' => 0]]);
        return ['result' => [
            'id' => $item['id'] ?: $id, 'type' => $item['type'], 'status' => $item['id'] === '' ? 'draft' : self::state($entry),
            'title' => $item['title'], 'path' => Content::path($entry), 'lang' => $item['lang'], 'category' => $item['category'],
            'summary' => $item['summary'], 'keyword' => $item['seo']['keyword'], 'seo_title' => $item['seo']['title'],
            'seo_description' => $item['seo']['description'], 'image' => $item['image'],
            'markdown' => mb_substr(Markdown::fromBlocks($item['blocks']), 0, 24000),
            'sections' => self::outline($item['blocks']),
        ] + (isset($item['product']) ? ['product' => $item['product']] : []), 'card' => null, 'error' => false];
    }

    /** Plan d'un contenu pour update_sections : « position. type : début du texte », une ligne par bloc (200 au plus). */
    public static function outline(array $blocks): array
    {
        $out = [];
        foreach (array_slice(array_values($blocks), 0, 200) as $i => $b) {
            $text = match ($b['type'] ?? '') {
                'list' => implode(' · ', array_map('strval', (array) ($b['items'] ?? []))),
                'faq' => ($b['title'] ?? '') . ' ' . implode(' · ', array_column((array) ($b['items'] ?? []), 'q')),
                'features' => ($b['title'] ?? '') . ' ' . implode(' · ', array_column((array) ($b['items'] ?? []), 'title')),
                'team', 'testimonials', 'pricing' => ($b['title'] ?? '') . ' ' . implode(' · ', array_column((array) ($b['items'] ?? []), 'name')),
                'steps' => ($b['title'] ?? '') . ' ' . implode(' · ', array_column((array) ($b['items'] ?? []), 'title')),
                'stats' => ($b['title'] ?? '') . ' ' . implode(' · ', array_map(static fn (array $i): string => $i['value'] . ' ' . $i['label'], (array) ($b['items'] ?? []))),
                'gallery' => ($b['title'] ?? '') . ' (' . count((array) ($b['items'] ?? [])) . ')',
                'image' => (string) ($b['alt'] ?? ''),
                'button' => ($b['text'] ?? '') . ' → ' . ($b['url'] ?? ''),
                'video' => (string) ($b['url'] ?? ''),
                default => (string) ($b['title'] ?? '') . ' ' . (is_string($b['text'] ?? null) ? $b['text'] : ''),
            };
            $text = excerpt(plain($text), 70);
            $out[] = ($i + 1) . '. ' . ($b['type'] ?? '?') . ($b['type'] === 'heading' ? ' ' . (int) ($b['level'] ?? 2) : '') . ($text !== '' ? ': ' . $text : '');
        }
        return $out;
    }

    private static function findMedia(string $query): array
    {
        $terms = Content::terms($query); // sans doublon, 8 au plus : chacun parcourt toute la médiathèque
        $out = [];
        foreach (Media::all() as $m) {
            $hay = mb_strtolower($m['name'] . ' ' . $m['alt'] . ' ' . basename((string) $m['file']));
            if (!$terms || array_filter($terms, fn ($w) => str_contains($hay, $w))) {
                $out[] = ['id' => $m['id'], 'name' => $m['name'], 'alt' => $m['alt'], 'width' => $m['w'], 'height' => $m['h'], 'added' => date('Y-m-d', (int) $m['created'])];
            }
            if (count($out) >= 12) {
                break;
            }
        }
        return ['media' => $out, 'total_in_library' => count(Media::all())];
    }

    /* ───────────────────────────── Brouillons ───────────────────────────── */

    private static function create(array $in, array &$ctx): array
    {
        if (++$ctx['turn']['drafts'] > self::MAX_DRAFTS) {
            return self::fail('Limit reached: at most ' . self::MAX_DRAFTS . ' drafts per request. Tell the user and stop.');
        }
        $item = self::draft($in, $ctx['user']);
        if (is_string($item)) {
            return self::fail($item);
        }
        $analysis = Analyzer::run($item);
        $todo = array_values(array_map(fn ($c) => $c['label'], array_filter($analysis['checks'], fn ($c) => $c['status'] === 'bad')));
        return [
            'result' => [
                'id' => $item['id'], 'status' => 'draft (not published)', 'words' => $analysis['words'],
                'seo_score' => $analysis['seo'], 'geo_score' => $analysis['geo'], 'weak_points' => array_slice($todo, 0, 5),
            ],
            'card' => self::draftCard($item),
            'error' => false,
        ];
    }

    /**
     * Enregistre un brouillon : outil create_draft (assistant, connecteur MCP) et « Crée ta page avec l'IA ».
     * Renvoie le contenu enregistré, ou l'erreur à transmettre au modèle.
     */
    public static function draft(array $in, array $user): array|string
    {
        $type = in_array($in['type'] ?? '', ['page', 'product'], true) ? $in['type'] : 'post';
        if ($type === 'product' && !Shop::enabled()) {
            return 'The shop is closed: no product can be created. Tell the user to open it in Settings › Shop first.';
        }
        if (self::draftsFull()) {
            return 'Limit reached: the site already holds ' . self::MAX_SITE_DRAFTS . ' drafts. Tell the user to publish or delete some of them first, and stop.';
        }
        $title = Sanitize::text($in['title'] ?? '', 200);
        $layout = self::sections($in['sections'] ?? null);
        $blocks = array_merge($layout, Markdown::toBlocks(is_string($in['body'] ?? null) ? $in['body'] : ''));
        if ($title === '' || !$blocks) {
            return 'A draft needs a title and content: a Markdown body or sections.';
        }
        // Le titre est déjà le H1 : un « # Titre » répété en tête de texte est retiré.
        if ($blocks[0]['type'] === 'heading' && mb_strtolower(plain($blocks[0]['text'])) === mb_strtolower($title)) {
            array_shift($blocks);
        }
        if (!empty($in['team']) && is_array($in['team'])) {
            $blocks[] = ['type' => 'team', 'title' => '', 'items' => array_map([self::class, 'person'], array_filter($in['team'], 'is_array'))];
        }
        if (!empty($in['faq']) && is_array($in['faq'])) {
            $blocks[] = ['type' => 'faq', 'title' => '', 'items' => self::faqItems($in['faq'])];
        }
        $category = (string) ($in['category'] ?? '');
        $lang = (string) ($in['lang'] ?? '');
        $image = (string) ($in['image'] ?? '');
        // Traduction d'un contenu existant : même type, autre langue ; les deux sont reliés (hreflang une fois en ligne).
        $of = preg_replace('/[^a-z0-9]/', '', (string) ($in['translation_of'] ?? '')) ?? '';
        if ($of !== '') {
            $original = Content::brief($of);
            if (!$original || $original['type'] !== $type) {
                return 'translation_of: no ' . $type . ' with id "' . $of . '". Use search_content to find the id of the content to translate.';
            }
            if (!isset(Content::LANGS[$lang]) || $lang === $original['lang']) {
                return 'translation_of: set "lang" to the language of this translation (' . implode(', ', array_keys(Content::LANGS)) . '), different from the original (' . $original['lang'] . ').';
            }
            // Brouillons compris (Content::translations ne connaît que les traductions en ligne).
            foreach ($original['tgroup'] !== '' ? Content::index() : [] as $other) {
                if ($other['tgroup'] === $original['tgroup'] && $other['lang'] === $lang) {
                    return 'This content already has a translation in "' . $lang . '" (id ' . $other['id'] . '): change that one with update_content.';
                }
            }
        }
        $saved = Content::save([
            'type' => $type,
            'status' => 'draft',
            'title' => $title,
            'slug' => (string) ($in['slug'] ?? ''),
            'lang' => isset(Content::LANGS[$lang]) ? $lang : Settings::get('lang'),
            'blocks' => $blocks,
            'summary' => (string) ($in['summary'] ?? ''),
            'image' => Media::get($image) ? $image : '',
            'category' => $type !== 'page' && (Categories::get($category)['kind'] ?? '') === $type ? $category : '',
            'author' => $user['id'],
            'seo' => ['title' => (string) ($in['seo_title'] ?? ''), 'description' => (string) ($in['seo_description'] ?? ''), 'keyword' => (string) ($in['keyword'] ?? '')],
            // Mise en page ouverte par un bandeau : son titre devient le seul H1.
            'options' => ['toc' => 'auto', 'hide_title' => ($layout[0]['type'] ?? '') === 'hero' && $blocks[0] === $layout[0]],
            'product' => $type === 'product' && is_array($in['product'] ?? null) ? $in['product'] : [],
        ], $user);
        if ($of !== '') {
            Content::linkTranslation($saved['id'], $of);
            $saved = Content::get($saved['id']) ?? $saved;
        }
        return $saved;
    }

    /** Le site a-t-il atteint le nombre de brouillons au-delà duquel l'IA n'en crée plus (MAX_SITE_DRAFTS) ? */
    public static function draftsFull(): bool
    {
        return count(array_filter(Content::index(), fn (array $e): bool => $e['status'] === 'draft')) >= self::MAX_SITE_DRAFTS;
    }

    /**
     * Schéma compact d'une section de mise en page, le même pour tous les types (accepté tel quel par Claude et ChatGPT,
     * réponses structurées strictes comprises) : les champs inutiles restent vides.
     */
    public static function sectionSchema(): array
    {
        $str = static fn (string $d = ''): array => $d === '' ? ['type' => 'string'] : ['type' => 'string', 'description' => $d];
        $obj = static fn (array $props, string $d = ''): array => ['type' => 'object', 'properties' => $props, 'required' => array_keys($props), 'additionalProperties' => false]
            + ($d !== '' ? ['description' => $d] : []);
        $types = array_merge(['hero', 'features', 'heading', 'paragraph', 'list', 'callout', 'quote', 'faq', 'button', 'team', 'testimonials', 'pricing', 'steps', 'stats',
            'contact', 'posts', 'video', 'divider'], Shop::enabled() ? ['products'] : [], Media::all() ? ['image', 'gallery'] : []);
        return $obj([
            'type' => ['type' => 'string', 'enum' => $types],
            'title' => $str('hero, features, faq, team, testimonials, pricing, gallery, steps, stats, posts, products, contact: section title (optional for the showcase sections); heading: its text; '
                . 'callout: its title (optional); quote: its author (optional); image: alternative text'),
            'text' => $str('Markdown inline (**bold**, *italic*, [link](/path)). paragraph, callout and quote: the text; hero: the lead sentence; image and video: the caption'),
            'style' => $str('heading: "2" or "3"; list: "ul" or "ol"; callout: tip, info, warning, success or note; button: primary or secondary; else empty'),
            'items' => ['type' => 'array', 'description' => 'features: title, text, icon (one emoji); faq: title = question, text = answer; list: text; team: title = name, role, text = short bio; '
                . 'testimonials (only real ones given by the user, never invented): text = the quote, title = name, role = job or company; '
                . 'pricing (only prices given by the user): title = offer name, value = price ("49 €"), role = period ("/ month"), text = one sentence, points = what is included, button and url, icon = "★" on the one offer to highlight; '
                . 'steps: title, text; stats (only true figures): value = the figure ("1 200"), title = its label; gallery: value = media id received from the site, title = alternative text, text = caption',
                'items' => $obj(['title' => $str(), 'text' => $str(), 'icon' => $str(), 'role' => $str(), 'value' => $str(), 'points' => ['type' => 'array', 'items' => $str()],
                    'button' => $str(), 'url' => $str()])],
            'button' => $str('hero, button, contact: button label'),
            'url' => $str('hero, button: link, the path of an existing page (e.g. /contact); video: address of a YouTube or Vimeo video given by the user'),
            'button2' => $str('hero: second button label'),
            'url2' => $str('hero: second button link'),
            'media' => $str('hero, image: media id received from the site, never invented; else empty'),
        ], 'One section of the page');
    }

    /**
     * Sections (venues du modèle) → blocs. Tout repasse par Blocks::normalize : image inconnue, lien dangereux,
     * HTML non permis ou bloc vide sont écartés. Le texte est du Markdown en ligne : les balises éventuelles sont retirées.
     */
    public static function sections(mixed $sections): array
    {
        $plain = static fn (mixed $v): string => is_string($v) ? trim(strip_tags((string) preg_replace('~<(script|style)\b.*?</\1\s*>~is', '', $v))) : '';
        $md = static fn (mixed $v): string => Markdown::inline($plain($v));
        $out = [];
        foreach (is_array($sections) ? array_slice($sections, 0, 40) : [] as $s) {
            if (!is_array($s)) {
                continue;
            }
            $f = static fn (string $k): string => $plain($s[$k] ?? '');
            $media = Media::get($f('media')) ? $f('media') : '';
            $items = array_values(array_filter(is_array($s['items'] ?? null) ? array_slice($s['items'], 0, 24) : [], 'is_array'));
            $each = static fn (callable $fn): array => array_map($fn, $items);
            $out[] = match ($f('type')) {
                'hero' => ['type' => 'hero', 'title' => $f('title'), 'text' => $md($s['text'] ?? ''), 'button' => $f('button'), 'url' => $f('url'),
                    'button2' => $f('button2'), 'url2' => $f('url2'), 'media' => $media],
                'features' => ['type' => 'features', 'title' => $f('title'),
                    'items' => $each(fn ($i) => ['icon' => $plain($i['icon'] ?? ''), 'title' => $plain($i['title'] ?? ''), 'text' => $md($i['text'] ?? '')])],
                'heading' => ['type' => 'heading', 'level' => $f('style') === '3' ? 3 : 2, 'text' => $md(($s['title'] ?? '') ?: ($s['text'] ?? ''))],
                'paragraph' => ['type' => 'paragraph', 'text' => $md($s['text'] ?? '')],
                'list' => ['type' => 'list', 'style' => $f('style'), 'items' => $each(fn ($i) => $md(($i['text'] ?? '') ?: ($i['title'] ?? '')))],
                'callout' => ['type' => 'callout', 'variant' => $f('style'), 'title' => $f('title'), 'text' => $md($s['text'] ?? '')],
                'quote' => ['type' => 'quote', 'text' => $md($s['text'] ?? ''), 'cite' => $f('title')],
                'video' => ['type' => 'video', 'url' => $f('url'), 'caption' => $f('text')],
                'divider' => ['type' => 'divider'],
                'faq' => ['type' => 'faq', 'title' => $f('title'), 'items' => $each(fn ($i) => ['q' => $plain($i['title'] ?? ''), 'a' => $md($i['text'] ?? '')])],
                'button' => ['type' => 'button', 'text' => $f('button') ?: $f('title'), 'url' => $f('url'), 'style' => $f('style'), 'align' => 'center'],
                'team' => ['type' => 'team', 'title' => $f('title'), 'items' => $each(fn ($i) => ['name' => $plain($i['title'] ?? ''), 'role' => $plain($i['role'] ?? ''), 'bio' => $md($i['text'] ?? '')])],
                // Blocs de vitrine : chaque élément repasse par Blocks::normalize (texte borné, lien vérifié, média connu seulement).
                'testimonials' => ['type' => 'testimonials', 'title' => $f('title'),
                    'items' => $each(fn ($i) => ['text' => $md($i['text'] ?? ''), 'name' => $plain($i['title'] ?? ''), 'role' => $plain($i['role'] ?? '')])],
                'pricing' => ['type' => 'pricing', 'title' => $f('title'), 'items' => $each(fn ($i) => ['name' => $plain($i['title'] ?? ''), 'price' => $plain($i['value'] ?? ''),
                    'period' => $plain($i['role'] ?? ''), 'text' => $md($i['text'] ?? ''), 'features' => array_map($plain, array_slice(is_array($i['points'] ?? null) ? $i['points'] : [], 0, 12)),
                    'button' => $plain($i['button'] ?? ''), 'url' => $plain($i['url'] ?? ''), 'featured' => str_contains($plain($i['icon'] ?? ''), '★')])],
                'steps' => ['type' => 'steps', 'title' => $f('title'), 'items' => $each(fn ($i) => ['title' => $plain($i['title'] ?? ''), 'text' => $md($i['text'] ?? '')])],
                'stats' => ['type' => 'stats', 'title' => $f('title'), 'items' => $each(fn ($i) => ['value' => $plain($i['value'] ?? ''), 'label' => $plain($i['title'] ?? '')])],
                'gallery' => ['type' => 'gallery', 'title' => $f('title'), 'items' => array_values(array_filter($each(fn ($i) => ['media' => $plain($i['value'] ?? ''),
                    'alt' => $plain($i['title'] ?? ''), 'caption' => $md($i['text'] ?? '')]), static fn (array $g): bool => Media::get($g['media']) !== null))],
                'contact' => ['type' => 'contact', 'title' => $f('title'), 'button' => $f('button')],
                'posts' => ['type' => 'posts', 'title' => $f('title')],
                'products' => Shop::enabled() ? ['type' => 'products', 'title' => $f('title')] : [],
                'image' => ['type' => 'image', 'media' => $media, 'alt' => $f('title'), 'caption' => $md($s['text'] ?? ''), 'size' => 'wide'],
                default => [],
            };
        }
        return Blocks::normalize($out);
    }

    /** Carte « brouillon » affichée dans la conversation. */
    public static function draftCard(array $item): array
    {
        $entry = Content::entry($item);
        $m = Media::get($item['image']);
        return [
            'kind' => 'draft', 'id' => $item['id'], 'type' => $item['type'], 'title' => $item['title'], 'state' => self::state($entry),
            'words' => $entry['words'], 'seo' => $item['score']['seo'] ?? 0, 'geo' => $item['score']['geo'] ?? 0,
            'thumb' => $m ? path_to(Media::thumb($m)) : '', 'edit' => admin_url('edit/' . $item['id']), 'preview' => admin_url('preview/' . $item['id']),
        ];
    }

    private static function person(array $p): array
    {
        $photo = preg_replace('/[^a-z0-9]/', '', (string) ($p['photo'] ?? '')) ?? '';
        return [
            'name' => (string) ($p['name'] ?? ''),
            'role' => (string) ($p['role'] ?? ''),
            'bio' => Markdown::inline((string) ($p['bio'] ?? '')),
            'media' => Media::get($photo) ? $photo : '',
            'link' => (string) ($p['link'] ?? ''),
        ];
    }

    private static function faqItems(array $faq): array
    {
        $out = [];
        foreach (array_slice($faq, 0, 12) as $q) {
            if (is_array($q) && trim((string) ($q['question'] ?? '')) !== '' && trim((string) ($q['answer'] ?? '')) !== '') {
                $out[] = ['q' => (string) $q['question'], 'a' => Markdown::inline((string) $q['answer'])];
            }
        }
        return $out;
    }

    /* ───────────────────────────── Modifications ───────────────────────────── */

    private static function update(array $in, array &$ctx): array
    {
        if (++$ctx['turn']['updates'] > self::MAX_UPDATES) {
            return self::fail('Limit reached: at most ' . self::MAX_UPDATES . ' changes per request. Tell the user and stop.');
        }
        $id = preg_replace('/[^a-z0-9]/', '', (string) ($in['id'] ?? '')) ?? '';
        $editing = ($ctx['editing']['id'] ?? null) === $id ? $ctx['editing']['item'] : null;
        // Contenu publié déjà modifié dans ce tour : la nouvelle modification complète la même proposition.
        // Si la personne l'a déjà appliquée ou ignorée entre-temps, une nouvelle proposition repart du contenu actuel.
        $pid = (string) ($ctx['turn']['proposals'][$id] ?? '');
        $proposal = $pid !== '' ? Store::read('ai/proposals/' . $pid) : null;
        $pid = is_array($proposal) ? $pid : '';
        $item = $editing ?? (is_array($proposal) ? $proposal['data'] : Content::get($id));
        if (!$item) {
            return self::fail('No content with id "' . $id . '". Use search_content to find ids.');
        }
        [$changed, $labels, $missing, $problems] = self::apply($item, $in);
        if ($problems) {
            return self::fail('Nothing changed. ' . implode(' ', $problems) . ' Current sections: ' . implode(' | ', self::outline($item['blocks'])));
        }
        if (!$labels) {
            return self::fail($missing ? 'Nothing changed: these passages were not found word for word in the visible text, or they cover only part of a link or of a formatted phrase: "'
                . implode('", "', $missing) . '". Copy the exact text from get_content, including whole links and whole bold or italic phrases.'
                : 'Nothing to change: send at least one field to modify.');
        }
        $note = Sanitize::text($in['note'] ?? '', 120);
        $warn = ($missing ? ['not_found' => $missing] : []) + (isset($in['operations']) ? ['sections' => self::outline($changed['blocks'])] : []);
        $built = Content::build($changed, $ctx['user'], $item['id'] !== '' ? Content::get($item['id']) : null);
        $scores = ['seo_score' => $built['score']['seo'], 'geo_score' => $built['score']['geo']];
        // Plusieurs modifications du même contenu dans un tour : une seule carte, qui les récapitule toutes.
        $merge = static function (string $key) use (&$ctx, $labels, $note): array {
            $prev = $ctx['turn']['cards'][$key] ?? ['changes' => [], 'notes' => []];
            $merged = ['changes' => array_values(array_unique(array_merge($prev['changes'], $labels))),
                'notes' => array_values(array_unique(array_filter(array_merge($prev['notes'], [$note]))))];
            $ctx['turn']['cards'][$key] = $merged;
            return ['changes' => $merged['changes'], 'note' => implode(' · ', $merged['notes'])];
        };

        // Contenu ouvert dans l'éditeur : la modification s'applique dans l'éditeur (la personne enregistre).
        if ($editing !== null) {
            // Les modifications suivantes du tour (et get_content) partent de cette version.
            $ctx['editing']['item'] = ['id' => $item['id']] + $built;
            $media = [];
            foreach (array_filter(array_merge([$built['image']], $built['product']['gallery'] ?? [], Blocks::media($built['blocks']))) as $mid) {
                if ($m = Media::get($mid)) {
                    $media[$mid] = AdminMedia::export($m);
                }
            }
            $patch = ['title' => $built['title'], 'summary' => $built['summary'], 'image' => $built['image'], 'seo' => $built['seo'], 'blocks' => $built['blocks']]
                + (isset($built['product']) ? ['product' => $built['product']] : []);
            return ['result' => ['done' => 'Applied in the editor; the user saves it.'] + $scores + $warn,
                'card' => ['kind' => 'editor', 'id' => $id, 'title' => $built['title'], 'note' => $note, 'changes' => $labels, 'patch' => $patch, 'media' => $media],
                'error' => false];
        }
        $entry = Content::index()[$id] ?? null; // titre de la carte seulement
        // Modification directe seulement d'un brouillon : décidée sur la version lue ici (jamais sur une proposition de ce tour,
        // ni sur un index gardé depuis le début de la demande), et écrite seulement si le contenu enregistré est encore exactement
        // ce brouillon (vérifié sous verrou). Publié entre-temps, il reçoit une proposition : l'IA ne change jamais ce qui est en ligne.
        if (!is_array($proposal) && $item['status'] === 'draft') {
            $changed['status'] = 'draft';
            $read = self::fingerprint($item);
            try {
                $saved = Content::save($changed, $ctx['user'], static fn (?array $stored): bool => $stored !== null
                    && $stored['status'] === 'draft' && self::fingerprint($stored) === $read);
            } catch (\UnexpectedValueException) {
                return self::fail('This content changed since you read it (it may have been published or edited meanwhile): read it again with get_content, then retry.');
            }
            // Une seule annulation par brouillon et par tour : elle rétablit la version d'avant la demande.
            $token = (string) ($ctx['turn']['undo'][$id] ?? '');
            $undo = $token !== '' ? Store::read('ai/undo/' . $token) : null;
            if (is_array($undo)) {
                Store::write('ai/undo/' . $token, ['after' => self::fingerprint($saved)] + $undo);
            } else {
                $token = self::snapshot($item, $saved, $ctx['user']['id']);
                unset($ctx['turn']['cards']['u-' . $id]); // modification précédente annulée entre-temps : nouveau récapitulatif
            }
            $ctx['turn']['undo'][$id] = $token;
            return ['result' => ['done' => 'Draft updated (the user can undo).'] + $scores + $warn,
                'card' => ['kind' => 'updated', 'key' => 'u-' . $id, 'id' => $id, 'title' => $saved['title'], 'undo' => $token,
                    'edit' => admin_url('edit/' . $id), 'preview' => admin_url('preview/' . $id)] + $merge('u-' . $id),
                'error' => false];
        }
        if ($pid === '') {
            self::prune('ai/proposals');
            $pid = random_id();
        }
        $ctx['turn']['proposals'][$id] = $pid;
        $card = ['kind' => 'proposal', 'key' => 'p-' . $pid, 'pid' => $pid, 'id' => $id, 'title' => (string) ($entry['title'] ?? $item['title'])] + $merge('p-' . $pid);
        Store::write('ai/proposals/' . $pid, [
            'id' => $pid, 'user' => $ctx['user']['id'], 'content' => $id, 'base' => is_array($proposal) ? (int) $proposal['base'] : (int) $item['updated'],
            // Empreinte de la version de base : une modification faite dans la même seconde rend aussi la proposition périmée.
            'fp' => is_array($proposal) ? (string) ($proposal['fp'] ?? '') : self::fingerprint($item),
            'data' => $changed, 'note' => $card['note'], 'changes' => $card['changes'], 'created' => time(),
        ]);
        return ['result' => ['done' => 'Proposal ready: the user previews and applies it with one click (not applied yet).'] + $scores + $warn,
            'card' => $card,
            'error' => false];
    }

    /** Copie d'un contenu avant modification par l'IA (pour « Annuler »), valable tant que le contenu n'a pas changé depuis. */
    public static function snapshot(array $before, array $after, string $userId): string
    {
        self::prune('ai/undo');
        $token = random_id();
        Store::write('ai/undo/' . $token, ['user' => $userId, 'item' => $before, 'after' => self::fingerprint($after), 'created' => time()]);
        return $token;
    }

    /**
     * Une proposition est-elle périmée (contenu supprimé ou modifié depuis) ? La date de mise à jour (à la seconde près) et,
     * pour les propositions qui la portent, l'empreinte de la version de base : une modification de la même seconde est vue.
     */
    public static function stale(array $proposal, ?array $current): bool
    {
        return $current === null || (int) $current['updated'] !== (int) ($proposal['base'] ?? -1)
            || ((string) ($proposal['fp'] ?? '') !== '' && self::fingerprint($current) !== $proposal['fp']);
    }

    /** L'annulation est-elle encore possible (version gardée, et contenu inchangé depuis la modification) ? */
    public static function undoable(string $token): bool
    {
        $u = preg_match('/^[a-z0-9]{1,32}$/', $token) ? Store::read('ai/undo/' . $token) : null;
        $current = is_array($u) ? Content::get((string) ($u['item']['id'] ?? '')) : null;
        return $current !== null && self::fingerprint($current) === ($u['after'] ?? '');
    }

    /** Empreinte d'un contenu, hors date de mise à jour : elle change dès que quelqu'un modifie quoi que ce soit. */
    public static function fingerprint(array $item): string
    {
        unset($item['updated'], $item['score']);
        ksort($item);
        return md5((string) json_encode($item, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * Supprime les annulations et propositions de plus de 14 jours, et les plus anciennes au-delà de MAX_KEEP.
     * Une fois par requête et par dossier : une rafale de modifications ne reparcourt pas tout le dossier à chaque écriture.
     */
    private static function prune(string $dir): void
    {
        if (isset(self::$pruned[$dir])) {
            return;
        }
        self::$pruned[$dir] = true;
        $times = [];
        foreach (Store::names($dir) as $name) {
            $times[$name] = (int) @filemtime(Store::file($name));
        }
        arsort($times);
        $kept = 0;
        foreach ($times as $name => $time) {
            if ($time < time() - self::KEEP_DAYS * 86400 || ++$kept > self::MAX_KEEP) {
                Store::delete($name);
            }
        }
    }

    /**
     * Applique les changements demandés à une copie du contenu.
     * Renvoie [données à enregistrer, libellés des changements, passages introuvables].
     */
    public static function apply(array $item, array $in): array
    {
        $labels = [];
        $missing = [];
        $set = static function (string $field, string $value) use (&$item): bool {
            $parts = explode('.', $field);
            $ref = &$item;
            foreach ($parts as $p) {
                $ref = &$ref[$p];
            }
            $changed = (string) $ref !== $value;
            $ref = $value;
            return $changed;
        };
        if (isset($in['title']) && trim((string) $in['title']) !== '' && $set('title', Sanitize::text($in['title'], 200))) {
            $labels[] = t('Titre');
        }
        if (isset($in['summary']) && trim((string) $in['summary']) !== '' && $set('summary', Sanitize::multiline($in['summary'], 800))) {
            $labels[] = t('L’essentiel');
        }
        $seo = false;
        foreach (['keyword' => 'seo.keyword', 'seo_title' => 'seo.title', 'seo_description' => 'seo.description'] as $k => $field) {
            if (isset($in[$k]) && trim((string) $in[$k]) !== '') {
                $seo = $set($field, Sanitize::text($in[$k], $k === 'seo_description' ? 320 : 120)) || $seo;
            }
        }
        if ($seo) {
            $labels[] = t('Référencement (titre SEO, description, expression-clé)');
        }
        if (!empty($in['image']) && Media::get((string) $in['image']) && $set('image', (string) $in['image'])) {
            $labels[] = t('Image à la une');
        }
        $blocks = $item['blocks'];
        if (!empty($in['replace']) && is_array($in['replace'])) {
            $done = 0;
            foreach (array_slice($in['replace'], 0, 30) as $r) {
                $find = trim((string) ($r['find'] ?? ''));
                if ($find === '') {
                    continue;
                }
                if (self::replace($blocks, $find, (string) ($r['replace'] ?? ''))) {
                    $done++;
                } else {
                    $missing[] = mb_substr($find, 0, 80);
                }
            }
            if ($done > 0) {
                $labels[] = t('{n} passage(s) réécrit(s)', ['n' => $done]);
            }
        }
        if (trim((string) ($in['append'] ?? '')) !== '') {
            $new = Markdown::toBlocks((string) $in['append']);
            if ($new) {
                array_splice($blocks, self::insertAt($blocks, (string) ($in['after_heading'] ?? '')), 0, $new);
                $labels[] = t('Nouvelle section ajoutée');
            }
        }
        if (!empty($in['faq']) && is_array($in['faq']) && ($faq = self::faqItems($in['faq']))) {
            $at = array_search('faq', array_column($blocks, 'type'), true);
            if ($at === false) {
                array_splice($blocks, self::insertAt($blocks, ''), 0, [['type' => 'faq', 'title' => '', 'items' => $faq]]);
            } else {
                $known = array_map(fn ($q) => mb_strtolower($q['q']), $blocks[$at]['items']);
                foreach ($faq as $q) {
                    if (!in_array(mb_strtolower($q['q']), $known, true)) {
                        $blocks[$at]['items'][] = $q;
                    }
                }
            }
            $labels[] = t('{n} question(s) ajoutée(s) à la FAQ', ['n' => count($faq)]);
        }
        if (!empty($in['team_member']) && is_array($in['team_member']) && trim((string) ($in['team_member']['name'] ?? '')) !== '') {
            $person = self::person($in['team_member']);
            $at = array_search('team', array_column($blocks, 'type'), true);
            if ($at === false) {
                array_splice($blocks, self::insertAt($blocks, ''), 0, [['type' => 'team', 'title' => '', 'items' => [$person]]]);
            } else {
                $found = false;
                foreach ($blocks[$at]['items'] as $k => $p) {
                    if (mb_strtolower($p['name']) === mb_strtolower($person['name'])) {
                        $blocks[$at]['items'][$k] = array_filter($person, fn ($v) => $v !== '') + $p;
                        $found = true;
                    }
                }
                if (!$found) {
                    $blocks[$at]['items'][] = $person;
                }
            }
            $labels[] = t('Nouveau membre dans l’équipe : {name}', ['name' => Sanitize::text($person['name'], 120)]);
        }
        if (!empty($in['product']) && is_array($in['product']) && isset($item['product'])) {
            $p = Shop::normalize(array_replace($item['product'], array_intersect_key($in['product'], $item['product'])));
            if ($p !== $item['product']) {
                $item['product'] = $p;
                $labels[] = t('Fiche produit (prix, disponibilité, paiement…)');
            }
        }
        $problems = [];
        if (!empty($in['operations']) && is_array($in['operations'])) {
            [$blocks, $done, $problems] = self::layout($blocks, $in['operations']);
            foreach ($problems ? [] : array_filter($done) as $k => $count) {
                $labels[] = match ($k) {
                    'replace' => t('{n} section(s) remplacée(s)', ['n' => $count]),
                    'insert' => t('{n} section(s) ajoutée(s)', ['n' => $count]),
                    'move' => t('{n} section(s) déplacée(s)', ['n' => $count]),
                    default => t('{n} section(s) retirée(s)', ['n' => $count]),
                };
            }
            // Le bandeau en tête de page porte le H1 : si la tête change, le titre de la page réapparaît ou s'efface avec elle.
            if (!$problems && isset($item['options']['hide_title'])) {
                $was = ($item['blocks'][0]['type'] ?? '') === 'hero';
                $now = ($blocks[0]['type'] ?? '') === 'hero';
                if ($was !== $now) {
                    $item['options']['hide_title'] = $now;
                }
            }
        }
        $item['blocks'] = Blocks::normalize($blocks);
        // Données au format de l'éditeur : la date existante est conservée telle quelle.
        $item['date'] = '';
        return [$item, $labels, $missing, $problems];
    }

    /**
     * Opérations de mise en page (update_sections), appliquées dans l'ordre à la liste des blocs. Tout ou rien : à la première
     * opération impossible, rien n'est gardé. Renvoie [blocs, nombre par action, problèmes expliqués au modèle].
     */
    private static function layout(array $blocks, array $operations): array
    {
        $blocks = array_values($blocks);
        $done = ['replace' => 0, 'insert' => 0, 'move' => 0, 'remove' => 0];
        $n = 0;
        foreach (array_slice($operations, 0, self::MAX_OPERATIONS) as $op) {
            $n++;
            $action = is_array($op) ? (string) ($op['action'] ?? '') : '';
            $count = count($blocks);
            $at = is_array($op) && is_numeric($op['position'] ?? null) ? (int) $op['position'] : -1;
            $new = null;
            if (in_array($action, ['replace', 'insert'], true)) {
                $new = self::sections([is_array($op['section'] ?? null) ? $op['section'] : []])[0] ?? null;
                if ($new === null) {
                    return [$blocks, $done, ['Operation ' . $n . ' (' . $action . '): the section is empty or invalid (unknown type, missing text, unknown image or unsafe link).']];
                }
            }
            if ($action === 'insert') {
                array_splice($blocks, $at < 1 || $at > $count ? $count : $at - 1, 0, [$new]);
            } elseif (!isset($done[$action]) || $at < 1 || $at > $count) {
                return [$blocks, $done, [isset($done[$action]) ? 'Operation ' . $n . ' (' . $action . '): there is no section at position ' . $at . ' (1 to ' . $count . ').'
                    : 'Operation ' . $n . ': unknown action; use replace, insert, move or remove.']];
            } elseif ($action === 'replace') {
                $blocks[$at - 1] = $new;
            } elseif ($action === 'remove') {
                array_splice($blocks, $at - 1, 1);
            } else {
                $to = is_numeric($op['to'] ?? null) ? max(1, min($count, (int) $op['to'])) : 0;
                if ($to === 0 || $to === $at) {
                    return [$blocks, $done, ['Operation ' . $n . ' (move): "to" must be another position, from 1 to ' . $count . '.']];
                }
                $moved = array_splice($blocks, $at - 1, 1);
                array_splice($blocks, $to - 1, 0, $moved);
            }
            $done[$action]++;
        }
        if ($blocks === []) {
            return [$blocks, $done, ['A content cannot be left without any section.']];
        }
        return [$blocks, $done, []];
    }

    /**
     * Remplace un passage dans le texte enrichi des blocs (première occurrence). La recherche porte sur le texte
     * visible, jamais sur les balises ni sur les adresses des liens, et la mise en forme autour du passage est conservée.
     */
    private static function replace(array &$blocks, string $find, string $with): bool
    {
        // Le modèle copie le passage depuis le Markdown de get_content : seul son texte visible est cherché.
        // S'il a repris la mise en forme (**gras**, [lien](…)), les éléments qu'il couvre entièrement sont remplacés avec.
        $found = Markdown::inline($find);
        $needle = trim(html_entity_decode(strip_tags($found), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($needle === '') {
            return false;
        }
        $formatted = str_contains($found, '<');
        $html = Markdown::inline($with);
        $swap = static function (string &$field) use ($needle, $html, $formatted): bool {
            $new = self::swapText($field, $needle, $html, $formatted);
            if ($new === null) {
                return false;
            }
            $field = $new;
            return true;
        };
        foreach ($blocks as &$b) {
            if (in_array($b['type'], ['paragraph', 'heading', 'quote', 'callout'], true) && $swap($b['text'])) {
                return true;
            }
            if ($b['type'] === 'list') {
                foreach ($b['items'] as &$li) {
                    if ($swap($li)) {
                        return true;
                    }
                }
                unset($li);
            }
            if ($b['type'] === 'faq') {
                foreach ($b['items'] as &$qa) {
                    if ($swap($qa['a'])) {
                        return true;
                    }
                }
                unset($qa);
            }
            if (in_array($b['type'], ['features', 'team', 'testimonials', 'pricing', 'steps', 'gallery'], true)) {
                $key = ['team' => 'bio', 'gallery' => 'caption'][$b['type']] ?? 'text';
                foreach ($b['items'] as &$it) {
                    if ($swap($it[$key])) {
                        return true;
                    }
                }
                unset($it);
            }
        }
        unset($b);
        return false;
    }

    /**
     * Remplace $needle (texte visible, espaces souples) par le HTML $replacement dans un champ de texte enrichi.
     * Un passage qui couvre des éléments entiers (lien, gras…) les remplace ; un passage qui n'en couvre
     * qu'une partie n'est pas touché, pour ne pas abîmer la mise en forme. Un passage qui correspond exactement
     * au texte d'un élément reste dans l'élément, sauf si le modèle a repris sa mise en forme ($formatted).
     * Renvoie null si rien n'est remplacé.
     */
    private static function swapText(string $field, string $needle, string $replacement, bool $formatted = false): ?string
    {
        if ($field === '') {
            return null;
        }
        $doc = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"?><!DOCTYPE html><html><body><div id="eclair-old">' . $field . '</div><div id="eclair-new">' . $replacement . '</div></body></html>', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $root = $doc->getElementById('eclair-old');
        $new = $doc->getElementById('eclair-new');
        if (!$root || !$new) {
            return null;
        }
        // Texte visible et position de chacun de ses morceaux (un <br> compte comme un saut de ligne).
        $parts = [];
        $text = '';
        $walk = static function (\DOMNode $node) use (&$walk, &$parts, &$text): void {
            foreach ($node->childNodes as $child) {
                if ($child instanceof \DOMText || ($child instanceof \DOMElement && strtolower($child->nodeName) === 'br')) {
                    $t = $child instanceof \DOMText ? $child->data : "\n";
                    $parts[] = [$child, strlen($text), strlen($text) + strlen($t)];
                    $text .= $t;
                } elseif ($child instanceof \DOMElement) {
                    $walk($child);
                }
            }
        };
        $walk($root);
        $space = '[\s\x{00A0}\x{202F}]+';
        $words = preg_split('/' . $space . '/u', $needle) ?: [];
        $pattern = implode($space, array_map(static fn (string $w): string => strtr(preg_quote($w, '/'), ["'" => "['’]", '’' => "['’]"]), $words));
        if (!preg_match('/' . $pattern . '/u', $text, $m, PREG_OFFSET_CAPTURE)) {
            return null;
        }
        $s = (int) $m[0][1];
        $e = $s + strlen($m[0][0]);
        $first = $last = null;
        foreach ($parts as $i => $part) {
            if ($first === null && $s < $part[2]) {
                $first = $i;
            }
            if ($e <= $part[2]) {
                $last = $i;
                break;
            }
        }
        if ($first === null || $last === null) {
            return null;
        }
        [$startNode, $startAt] = $parts[$first];
        [$endNode, $endAt] = $parts[$last];
        $ancestors = static function (\DOMNode $n) use ($root): array {
            $out = [];
            for ($p = $n->parentNode; $p !== null && !$p->isSameNode($root); $p = $p->parentNode) {
                $out[] = $p;
            }
            return $out;
        };
        $within = static fn (\DOMNode $x, array $list): bool => array_filter($list, fn (\DOMNode $y): bool => $y->isSameNode($x)) !== [];
        // Début ou fin du texte visible d'un élément.
        $edge = static function (\DOMNode $x, bool $end) use ($parts): int {
            $at = -1;
            foreach ($parts as [$node, $a, $b]) {
                for ($p = $node; $p !== null; $p = $p->parentNode) {
                    if ($p->isSameNode($x)) {
                        if (!$end) {
                            return $a;
                        }
                        $at = $b;
                        break;
                    }
                }
            }
            return $at;
        };
        $up = $ancestors($startNode);
        $down = $ancestors($endNode);
        foreach ($up as $x) {
            if (!$within($x, $down) && $edge($x, false) !== $s) {
                return null; // le passage commence au milieu d'un lien ou d'un texte en gras
            }
        }
        foreach ($down as $x) {
            if (!$within($x, $up) && $edge($x, true) !== $e) {
                return null; // … ou s'y termine
            }
        }
        $common = $root;
        foreach ($up as $x) {
            if ($within($x, $down)) {
                $common = $x;
                break;
            }
        }
        while ($formatted && !$common->isSameNode($root) && $edge($common, false) === $s && $edge($common, true) === $e) {
            $common = $common->parentNode;
        }
        $top = static function (\DOMNode $n) use ($common): \DOMNode {
            while (!$n->parentNode->isSameNode($common)) {
                $n = $n->parentNode;
            }
            return $n;
        };
        $from = $top($startNode);
        $to = $top($endNode);
        $before = $from instanceof \DOMText ? substr($from->data, 0, $s - $startAt) : '';
        $after = $to instanceof \DOMText ? substr($to->data, $e - $endAt) : '';
        // Pas de lien dans un lien : dans un <a>, les liens du texte de remplacement deviennent du texte simple.
        for ($p = $common; $p !== null && !$p->isSameNode($root); $p = $p->parentNode) {
            if (strtolower($p->nodeName) === 'a') {
                foreach (iterator_to_array($new->getElementsByTagName('a')) as $a) {
                    while ($a->firstChild) {
                        $a->parentNode->insertBefore($a->firstChild, $a);
                    }
                    $a->parentNode->removeChild($a);
                }
                break;
            }
        }
        $gone = [];
        for ($n = $from; $n !== null; $n = $n->nextSibling) {
            $gone[] = $n;
            if ($n->isSameNode($to)) {
                break;
            }
        }
        if ($before !== '') {
            $common->insertBefore($doc->createTextNode($before), $from);
        }
        while ($new->firstChild) {
            $common->insertBefore($new->firstChild, $from);
        }
        if ($after !== '') {
            $common->insertBefore($doc->createTextNode($after), $from);
        }
        foreach ($gone as $n) {
            $common->removeChild($n);
        }
        return Sanitize::inline((string) $doc->saveHTML($root));
    }

    /** Position d'insertion : après la section d'un intertitre donné, sinon en fin (avant formulaire et derniers articles). */
    private static function insertAt(array $blocks, string $heading): int
    {
        $heading = mb_strtolower(trim($heading, " #\t"));
        if ($heading !== '') {
            foreach ($blocks as $i => $b) {
                if ($b['type'] === 'heading' && mb_strtolower(plain($b['text'])) === $heading) {
                    for ($j = $i + 1; $j < count($blocks); $j++) {
                        if (($blocks[$j]['type'] === 'heading' && $blocks[$j]['level'] <= $b['level']) || in_array($blocks[$j]['type'], ['faq', 'contact', 'posts'], true)) {
                            return $j;
                        }
                    }
                    return count($blocks);
                }
            }
        }
        $at = count($blocks);
        while ($at > 0 && in_array($blocks[$at - 1]['type'], ['contact', 'posts', 'button'], true)) {
            $at--;
        }
        return $at;
    }

    /* ─────────────────────────────── Images ─────────────────────────────── */

    private static function image(array $in, array &$ctx): array
    {
        if (Ai::imager() === '') {
            return self::fail('Image generation is not configured.');
        }
        if (++$ctx['turn']['images'] > self::MAX_IMAGES) {
            return self::fail('Limit reached: at most ' . self::MAX_IMAGES . ' images per request.');
        }
        $m = AiImage::generate((string) ($in['prompt'] ?? ''), (string) ($in['format'] ?? 'landscape'), (string) ($in['name'] ?? ''), (string) ($in['alt'] ?? ''), $ctx['user']);
        return [
            'result' => ['media_id' => $m['id'], 'alt' => $m['alt'], 'width' => $m['w'], 'height' => $m['h']],
            'card' => ['kind' => 'image', 'media' => AdminMedia::export($m)],
            'error' => false,
        ];
    }
}
