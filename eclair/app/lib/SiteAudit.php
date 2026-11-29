<?php
// SPDX-License-Identifier: AGPL-3.0-only
// Copyright (c) 2026 Thierry Gustin
declare(strict_types=1);

namespace Eclair;

defined('ECLAIR') || exit;

/**
 * Audit du site entier (maillage interne), en complément de l'analyse page par page (Analyzer) : pages orphelines, liens
 * internes cassés, expressions-clés en double, et nombre de liens reçus et donnés par chaque contenu.
 *
 * Jamais calculé sur le chemin des pages publiques ni à l'affichage du tableau de bord : run() calcule à la demande (écran
 * « Liens internes », connecteur) et garde le résultat (data/audit.php et data/audit-detail.php) tant que ni l'index des
 * contenus, ni les menus, les redirections, les anciennes adresses, les catégories, la médiathèque ou les réglages n'ont
 * changé, que le cache des pages n'a pas été vidé (il l'est à chaque modification du site), et qu'aucun contenu programmé
 * n'est paru depuis. summary() ne lit que ce résultat gardé.
 *
 * Seuls les contenus EN LIGNE (publiés, date passée, boutique ouverte pour un produit) sont analysés, lus un par un du plus
 * récent au plus ancien : MAX_ITEMS au plus, et MAX_SECONDS au plus. Au-delà, « limited » vaut true et « analyzed » dit
 * combien l'ont été : les constats ne portent alors que sur eux, et les liens écrits dans les contenus plus anciens ne
 * sont pas comptés.
 *
 * Ce qui compte comme atteignable (une page est ORPHELINE quand on ne peut pas y arriver en partant de l'accueil ou d'un
 * menu et en suivant les liens que le site affiche) :
 *   - l'accueil, et tout ce que citent les menus (principal et pied de page) ;
 *   - les liens écrits dans les contenus en ligne (texte, boutons, images cliquables), y compris ceux qui passent par une
 *     redirection ou une ancienne adresse à paramètres (/?p=123) ;
 *   - les listes automatiques : le blog liste tous les articles (ses catégories et ses pages d'auteur aussi), la boutique
 *     tous les produits ; un article mène au blog et un produit à la boutique (fil d'Ariane) ; les blocs « Derniers
 *     articles » et « Produits » mènent à leur liste ;
 *   - les liens que le thème ajoute : traductions d'un même groupe (« Lire en… »), page parente d'une sous-page (fil
 *     d'Ariane), page de confidentialité sous un formulaire de contact, conditions de vente et livraison d'une fiche produit.
 * Un contenu atteignable seulement par ces liens automatiques, que ni un texte ni un menu ne cite, n'est pas orphelin :
 * il est rangé à part (« unlinked »). Un groupe de traductions compte pour un : si l'une est citée, aucune n'y figure.
 * Une liste (blog, boutique) que rien ne cite est signalée une fois parmi les orphelins (type « blog » ou « shop »),
 * au lieu de chacun de ses contenus. Les contenus exclus des moteurs (noindex, ou adresse canonique vers une autre page)
 * ne sont jamais signalés comme orphelins, non cités, sans expression-clé ou en double ; leurs liens cassés le sont.
 *
 * Forme du tableau renvoyé par run() (stable : toute évolution incompatible change « version ») :
 *
 *   [
 *     'version'   => 1,
 *     'generated' => 1764345600,     // date du calcul (horodatage Unix)
 *     'cached'    => false,          // true : résultat gardé, relu sans calcul
 *     'ms'        => 42,             // durée du calcul, en millisecondes
 *     'total'     => 128,            // contenus en ligne
 *     'analyzed'  => 128,            // contenus lus (les plus récents)
 *     'limited'   => false,          // true : analyse limitée aux « analyzed » contenus les plus récents
 *     'counts'    => [               // nombres exacts, même quand une liste est coupée à MAX_LIST éléments
 *       'broken'       => 2,         // contenus et menus qui portent au moins un lien cassé
 *       'broken_links' => 3,         // liens cassés, au total
 *       'orphans'      => 1,         // pages orphelines (listes non citées comprises)
 *       'unlinked'     => 4,         // contenus cités par aucun texte ni menu
 *       'cannibalized' => 1,         // expressions-clés visées par plusieurs contenus
 *       'no_keyword'   => 7,         // contenus sans expression-clé
 *       'no_outgoing'  => 3,         // articles et longues pages sans lien vers une autre page du site
 *     ],
 *     'broken' => [                  // les menus d'abord, puis les contenus du plus récent au plus ancien
 *       ['id' => 'a1b2c3d4e5', 'title' => 'Titre', 'path' => '/blog/titre', 'type' => 'post', 'lang' => 'fr',
 *        'in' => 2, 'out' => 5, 'count' => 1,   // count : liens cassés de cette source (« links » en détaille MAX_LINKS au plus)
 *        'links' => [['url' => '/ancien#plan', 'reason' => 'not_found', 'target' => '']]],
 *     ],                             // url : le lien tel qu'il est écrit ; reason : not_found, draft, scheduled ou shop_closed ;
 *                                    // target : id du contenu hors ligne visé (brouillon, programmé, produit), sinon ''
 *                                    // menu : type « menu », id, title et path vides, et « menu » => 'main' ou 'footer'
 *     'orphans'  => [['id' => …, 'title' => …, 'path' => …, 'type' => 'page', 'lang' => 'fr', 'in' => 0, 'out' => 1]],
 *                                    // liste non citée : type « blog » ou « shop », id vide, « count » => contenus listés
 *     'unlinked' => [ …même forme… ],
 *     'cannibalization' => [         // l'expression la plus partagée d'abord ; dans chacune, le contenu le plus cité d'abord
 *       ['keyword' => 'chaussure de running', 'lang' => 'fr', 'count' => 2, 'items' => [ …même forme, MAX_GROUP au plus… ]],
 *     ],                             // keyword : l'expression telle que l'un des contenus l'écrit
 *     'no_keyword'  => [ …même forme… ],
 *     'no_outgoing' => [ …même forme… ],
 *     'contents' => [                // chaque contenu analysé, du plus récent au plus ancien
 *       ['id' => …, 'title' => …, 'path' => …, 'type' => …, 'lang' => …, 'in' => 2, 'out' => 5],
 *     ],
 *   ]
 *
 * « path » est l'adresse publique sans le dossier d'installation (absolute_url($path) donne l'adresse complète) ; l'éditeur
 * d'un contenu est à admin_url('edit/' . $id). « in » : nombre d'AUTRES contenus analysés dont le texte mène à celui-ci ;
 * « out » : nombre d'autres pages du site (contenus et listes) vers lesquelles son texte mène. Les liens automatiques du
 * thème ne sont comptés ni dans l'un ni dans l'autre.
 *
 * summary() renvoie null (rien de gardé) ou ['generated', 'stale', 'total', 'analyzed', 'limited', 'counts'] : les mêmes
 * clés que run(), plus « stale » (true : le site a changé depuis ce calcul, que run() referait).
 *
 * Limites connues : les liens automatiques sont ceux du thème de base (un thème du site qui en ajoute ou en retire n'est
 * pas lu) ; un lien n'est vu que dans les champs de liens des blocs (url, url2, link) et dans leur texte enrichi ; l'ancre
 * d'un lien (#…) n'est pas vérifiée ; un fichier retiré du serveur hors d'Éclair ne périme pas le résultat gardé
 * (run(true) le refait).
 */
final class SiteAudit
{
    public const VERSION = 1;
    /** Contenus lus au plus par une analyse, les plus récents d'abord (le plafond d'un site : Content::MAX_ITEMS). */
    public const MAX_ITEMS = 10_000;
    /** Durée maximale de la lecture des contenus (secondes) : au-delà, l'analyse s'arrête là et se dit limitée. */
    public const MAX_SECONDS = 20.0;
    /** Éléments gardés par liste de constats (les nombres de « counts » restent exacts). */
    public const MAX_LIST = 200;
    /** Liens cassés détaillés par contenu, et contenus détaillés par expression-clé en double. */
    public const MAX_LINKS = 10;
    public const MAX_GROUP = 20;

    /** Résultat gardé : l'en-tête (dates, nombres : tout ce que lit le tableau de bord), et à part les listes de constats et de contenus. */
    private const HEAD = 'audit';
    private const DETAIL = 'audit-detail';
    private const LISTS = ['broken', 'orphans', 'unlinked', 'cannibalization', 'no_keyword', 'no_outgoing', 'contents'];
    /** Fichiers de données dont dépend le résultat (data/<nom>.php) : s'ils changent, l'analyse est à refaire. */
    private const DEPENDS = ['index', 'menus', 'redirects', 'aliases', 'categories', 'media', 'site', 'ext-public'];
    /** Résolutions d'adresses gardées pendant une analyse (une même adresse revient souvent). */
    private const MEMO = 10_000;
    /** Slugs de la page de confidentialité que le formulaire de contact cite (Blocks::contactHtml). */
    private const PRIVACY = ['politique-de-confidentialite', 'confidentialite', 'politica-de-privacidad', 'privacy-policy', 'privacy'];
    private const N_TITLE = 0, N_PATH = 1, N_TYPE = 2, N_LANG = 3, N_TGROUP = 4, N_CATEGORY = 5, N_AUTHOR = 6, N_NOINDEX = 7, N_SLUG = 8;

    /* Plan du site, le temps d'une analyse (vidé à la fin). */
    /** Contenus en ligne, du plus récent au plus ancien : id → [titre, adresse, type, langue, groupe, catégorie, auteur, noindex, slug]. */
    private static array $nodes = [];
    /** Adresse → id d'un contenu en ligne ; adresses exactes (anciens sites) ; adresse d'un contenu hors ligne → [id, raison]. */
    private static array $paths = [];
    private static array $routes = [];
    private static array $hidden = [];
    private static array $redirects = [];
    private static array $extRoutes = [];
    /** Membres en ligne et indexables de chaque groupe de traductions (ceux que le thème propose : « Lire en… »). */
    private static array $groups = [];
    private static array $catSlug = ['post' => [], 'product' => []];
    private static array $byCat = [];
    private static array $byAuthor = [];
    private static ?array $authors = null;
    private static array $memo = [];
    private static string $home = '';
    private static string $privacy = '';
    private static string $blog = '';
    private static string $shop = '';
    private static bool $blogOn = false;
    private static bool $shopOn = false;
    private static bool $blogList = false;
    private static int $posts = 0;
    private static int $products = 0;
    private static string $host = '';
    private static ?int $port = null;
    private static string $base = '';

    /**
     * Résultat de l'audit (forme décrite en tête de classe) : celui qui est gardé s'il est encore valable, sinon recalculé
     * et gardé. $refresh : toujours recalculer. $limit et $seconds : plafonds plus bas que MAX_ITEMS et MAX_SECONDS.
     */
    public static function run(bool $refresh = false, ?int $limit = null, ?float $seconds = null): array
    {
        $limit = max(1, min(self::MAX_ITEMS, $limit ?? self::MAX_ITEMS));
        $seconds = max(0.0, min(self::MAX_SECONDS, $seconds ?? self::MAX_SECONDS));
        if (!$refresh) {
            $head = Store::read(self::HEAD);
            if (self::usable($head) && self::fresh($head) && $head['limit'] === $limit) {
                $detail = Store::read(self::DETAIL);
                // Rendu à l'appelant, pas gardé une seconde fois pour la suite de la requête.
                Store::drop(self::DETAIL);
                if (is_array($detail) && ($detail['key'] ?? null) === $head['key'] && !array_diff_key(array_flip(self::LISTS), $detail)) {
                    return self::result($head, $detail, true);
                }
            }
        }
        return self::compute($limit, $seconds);
    }

    /**
     * Résultat gardé, sans aucun calcul (tableau de bord) : null si le site n'a jamais été analysé, sinon
     * ['generated', 'stale', 'total', 'analyzed', 'limited', 'counts'] (« stale » : le site a changé depuis).
     */
    public static function summary(): ?array
    {
        $head = Store::read(self::HEAD);
        if (!self::usable($head)) {
            return null;
        }
        return ['generated' => $head['generated'], 'stale' => !self::fresh($head), 'total' => $head['total'], 'analyzed' => $head['analyzed'],
            'limited' => $head['limited'], 'counts' => $head['counts']];
    }

    /** Oublie le résultat gardé : la prochaine analyse repart de zéro. */
    public static function forget(): void
    {
        Store::delete(self::HEAD);
        Store::delete(self::DETAIL);
    }

    /**
     * Expression-clé ramenée à sa forme de comparaison : minuscules, sans accents, espaces et ponctuation réduits à un
     * espace, pluriels simples retirés (« s » ou « x » final d'un mot de plus de trois lettres). « Chaussures de Running »
     * et « chaussure  de running » visent la même expression.
     */
    public static function keyword(string $keyword, string $lang = 'fr'): string
    {
        $slug = slugify($keyword, $lang, 400);
        if ($slug === '') {
            // Autre alphabet (aucune lettre latine) : comparaison du texte lui-même, en minuscules.
            return trim((string) preg_replace('/\s+/u', ' ', mb_strtolower($keyword)));
        }
        $words = [];
        foreach (explode('-', $slug) as $word) {
            $words[] = strlen($word) > 3 && ($word[-1] === 's' || $word[-1] === 'x') ? substr($word, 0, -1) : $word;
        }
        return implode(' ', $words);
    }

    /* ─────────────────────────────── Résultat gardé ─────────────────────────────── */

    private static function usable(mixed $head): bool
    {
        return is_array($head) && ($head['version'] ?? 0) === self::VERSION && is_array($head['counts'] ?? null) && is_string($head['stamp'] ?? null)
            && is_string($head['key'] ?? null) && is_int($head['generated'] ?? null) && is_int($head['limit'] ?? null) && is_int($head['total'] ?? null)
            && is_int($head['analyzed'] ?? null) && is_bool($head['limited'] ?? null) && is_int($head['ms'] ?? null);
    }

    /** Le site est-il encore celui qui a été analysé ? Mêmes fichiers de données, et aucun contenu programmé paru depuis. */
    private static function fresh(array $head): bool
    {
        return $head['stamp'] === self::stamp() && ((int) ($head['until'] ?? 0) === 0 || time() < (int) $head['until']);
    }

    /**
     * Empreinte de ce dont dépend l'analyse : numéro de fichier, taille et date de chaque fichier de données (comme
     * Redirects), et la génération du cache des pages, tirée au hasard à chaque modification du site (Cache::purge) : deux
     * enregistrements dans la même seconde, à taille égale, ne passent ainsi jamais pour « rien n'a changé ».
     */
    private static function stamp(): string
    {
        $parts = [(string) @file_get_contents(ECLAIR_ROOT . '/cache/runtime.php')];
        foreach (self::DEPENDS as $name) {
            $file = Store::file($name);
            clearstatcache(true, $file);
            $st = @stat($file);
            $parts[] = $st === false ? '-' : $st['ino'] . '.' . $st['size'] . '.' . $st['mtime'];
        }
        return md5(implode('|', $parts));
    }

    private static function result(array $head, array $detail, bool $cached): array
    {
        $out = ['version' => self::VERSION, 'generated' => $head['generated'], 'cached' => $cached];
        foreach (['ms', 'total', 'analyzed', 'limited', 'counts'] as $key) {
            $out[$key] = $head[$key];
        }
        foreach (self::LISTS as $key) {
            $out[$key] = $detail[$key];
        }
        return $out;
    }

    /* ─────────────────────────────────── Calcul ─────────────────────────────────── */

    private static function compute(int $limit, float $seconds): array
    {
        $t0 = microtime(true);
        extend_time(120);
        // Empreinte prise avant la lecture : un changement fait pendant le calcul rend ce résultat périmé, jamais l'inverse.
        $stamp = self::stamp();
        $until = Content::nextScheduled();
        try {
            self::map();
            $read = self::read($limit, $seconds, $t0);
            [$roots, $menus, $menuBroken] = self::menus();
            [$reached, $lists] = self::reach($roots, $read['adj']);
            unset($read['adj']);
            [$counts, $detail] = self::findings($read, $reached, $lists, $menus, $menuBroken);
            $detail['contents'] = [];
            foreach ($read['meta'] as $id => $m) {
                $detail['contents'][] = self::item((string) $id, $read['in'][$id] ?? 0, $m >> 1);
            }
            $head = ['version' => self::VERSION, 'generated' => time(), 'ms' => 0, 'total' => count(self::$nodes), 'analyzed' => count($read['meta']),
                'limited' => $read['limited'], 'counts' => $counts, 'stamp' => $stamp, 'until' => $until, 'key' => bin2hex(random_bytes(6)), 'limit' => $limit];
        } finally {
            self::reset();
        }
        unset($read, $reached);
        $head['ms'] = (int) round((microtime(true) - $t0) * 1000);
        // Fichiers dérivés : ne pas pouvoir les écrire (disque plein, droits) ne fait jamais échouer l'analyse. Le détail
        // d'abord : l'en-tête ne désigne jamais un détail qui n'est pas encore écrit.
        try {
            Store::write(self::DETAIL, ['key' => $head['key']] + $detail);
            Store::drop(self::DETAIL);
            Store::write(self::HEAD, $head);
        } catch (\Throwable $e) {
            Log::error($e);
        }
        return self::result($head, $detail, false);
    }

    private static function reset(): void
    {
        self::$nodes = self::$paths = self::$routes = self::$hidden = self::$redirects = self::$extRoutes = self::$groups = self::$byCat = self::$byAuthor = self::$memo = [];
        self::$catSlug = ['post' => [], 'product' => []];
        self::$authors = null;
        self::$home = self::$privacy = '';
        self::$posts = self::$products = 0;
    }

    /** Plan du site : où mène chaque adresse, sans lire un seul contenu (index léger, catégories, redirections, réglages). */
    private static function map(): void
    {
        self::reset();
        $homeId = (string) Settings::get('home');
        self::$blogOn = (bool) Settings::get('blog.enabled');
        self::$shopOn = Shop::enabled();
        self::$blog = Content::blogPath();
        self::$shop = Shop::path();
        foreach (Content::online() as $e) {
            $id = (string) $e['id'];
            $path = Content::path($e);
            self::$nodes[$id] = [(string) $e['title'], $path, (string) $e['type'], (string) $e['lang'], (string) $e['tgroup'], (string) $e['category'], (string) $e['author'],
                (bool) $e['noindex'], (string) $e['slug']];
            self::$paths[$path] ??= $id;
            if (($e['route'] ?? '') !== '' && $id !== $homeId) {
                self::$routes[(string) $e['route']] ??= $id;
            }
            if ($e['tgroup'] !== '' && !$e['noindex']) {
                self::$groups[$e['tgroup']][] = $id;
            }
            if ($e['type'] === 'post') {
                self::$posts++;
                self::$byAuthor[$e['author']] = (self::$byAuthor[$e['author']] ?? 0) + 1;
            } elseif ($e['type'] === 'product') {
                self::$products++;
            } elseif ($id === $homeId) {
                self::$home = $id;
            } elseif (self::$privacy === '' && in_array($e['slug'], self::PRIVACY, true)) {
                self::$privacy = $id;
            }
            if ($e['type'] !== 'page' && $e['category'] !== '') {
                self::$byCat[$e['category']] = (self::$byCat[$e['category']] ?? 0) + 1;
            }
        }
        // Sans page d'accueil en ligne, l'accueil est la liste des articles (Site::route).
        self::$blogList = self::$blogOn || self::$home === '';
        // Contenus hors ligne : un lien qui y mène est cassé, et l'écran dit pourquoi (brouillon, programmé, boutique fermée).
        $now = time();
        foreach (Content::each() as $e) {
            if (!isset(self::$nodes[$e['id']])) {
                $reason = $e['status'] !== 'published' ? 'draft' : ((int) $e['date'] > $now ? 'scheduled' : 'shop_closed');
                self::$hidden[Content::path($e)] ??= [(string) $e['id'], $reason];
            }
        }
        foreach (Categories::all() as $cat) {
            if ($cat['kind'] === 'product' ? self::$shopOn : self::$blogOn) {
                self::$catSlug[$cat['kind']][(string) $cat['slug']] = (string) $cat['id'];
            }
        }
        foreach (Redirects::all() as $r) {
            if (is_array($r) && is_string($r['from'] ?? null) && is_string($r['to'] ?? null) && (!Redirects::reserved($r['from']) || !empty($r['admin']))) {
                self::$redirects[$r['from']] = $r['to'];
            }
        }
        foreach ((array) Store::read('ext-public', []) as $path) {
            self::$extRoutes[(string) $path] = true;
        }
        $url = parse_url((string) Settings::get('url')) ?: [];
        self::$host = self::bare((string) ($url['host'] ?? ''));
        self::$port = self::port($url);
        self::$base = rtrim((string) ($url['path'] ?? ''), '/');
    }

    /**
     * Lecture des contenus en ligne, un par un, du plus récent au plus ancien : liens de chacun, expression-clé. Rien n'est
     * gardé d'un contenu au suivant que le strict nécessaire, sous sa forme la plus compacte (10 000 contenus tiennent en
     * mémoire) : « meta » (nombre de pages citées × 2, + 1 s'il est indexable), « in » (nombre de contenus qui le citent),
     * « adj » (ce vers quoi il mène, identifiants séparés par un espace, « : » devant une liste), « keywords » (expression
     * → identifiant, ou identifiants dès qu'ils sont plusieurs), et le détail des MAX_LIST premiers contenus aux liens cassés.
     */
    private static function read(int $limit, float $seconds, float $t0): array
    {
        $r = ['meta' => [], 'in' => [], 'adj' => [], 'broken' => [], 'brokenSources' => 0, 'brokenLinks' => 0, 'keywords' => [], 'raw' => [], 'noKeyword' => [],
            'noOutgoing' => [], 'limited' => false];
        foreach (self::$nodes as $id => $node) {
            $id = (string) $id;
            if (count($r['meta']) >= $limit || ($r['meta'] !== [] && microtime(true) - $t0 > $seconds)) {
                $r['limited'] = true;
                break;
            }
            $item = Content::peek($id);
            // L'index n'est qu'un résumé : un contenu dont le fichier manque ou n'est pas en ligne n'est pas analysé.
            if (!is_array($item) || !is_array($item['blocks'] ?? null) || !Content::visible($item)) {
                continue;
            }
            $from = $node[self::N_PATH];
            $blocks = [];
            $auto = [];
            foreach ($item['blocks'] as $b) {
                $type = is_array($b) ? (string) ($b['type'] ?? '') : '';
                // Jamais affichés comme des liens : le code cité, et les blocs gardés d'une fonction absente.
                if ($type === '' || $type === 'code' || !empty($b['preserved'])) {
                    continue;
                }
                if ($type === 'hero') {
                    // Un bouton de bannière sans texte n'est pas affiché.
                    $b['url'] = ($b['button'] ?? '') !== '' ? ($b['url'] ?? '') : '';
                    $b['url2'] = ($b['button2'] ?? '') !== '' ? ($b['url2'] ?? '') : '';
                } elseif ($type === 'posts' && self::$blogOn && self::$posts > 0) {
                    $auto[':blog'] = true;
                } elseif ($type === 'products' && self::$shopOn && self::$products > 0) {
                    $auto[':shop'] = true;
                } elseif ($type === 'contact' && self::$privacy !== '') {
                    $auto[self::$privacy] = true;
                }
                $blocks[] = $b;
            }
            $targets = [];
            $broken = [];
            foreach (Blocks::links($blocks) as $url) {
                $to = self::resolve((string) $url, $from);
                if ($to[0] === 'n') {
                    if ((string) $to[1] !== $id) {
                        $targets[$to[1]] = true;
                    }
                } elseif ($to[0] === 'h') {
                    $targets[':' . $to[1]] = true;
                } elseif ($to[0] === 'b') {
                    $broken[(string) $url] ??= ['url' => mb_substr((string) $url, 0, 300), 'reason' => $to[1], 'target' => (string) $to[2]];
                }
            }
            foreach ($targets as $key => $unused) {
                if (is_int($key) || $key[0] !== ':') {
                    $r['in'][$key] = ($r['in'][$key] ?? 0) + 1;
                }
            }
            if ($targets || $auto) {
                $r['adj'][$id] = implode(' ', array_keys($targets + $auto));
            }
            if ($broken) {
                $r['brokenLinks'] += count($broken);
                if (++$r['brokenSources'] <= self::MAX_LIST) {
                    $r['broken'][$id] = [count($broken), array_slice(array_values($broken), 0, self::MAX_LINKS)];
                }
            }
            // Exclu des moteurs (noindex, ou adresse canonique vers une autre page) : ni orphelin, ni doublon, ni à compléter.
            $canonical = trim((string) ($item['seo']['canonical'] ?? ''));
            $indexable = empty($item['seo']['noindex']) && !$node[self::N_NOINDEX]
                && ($canonical === '' || (($c = self::resolve($canonical, $from))[0] === 'n' && (string) $c[1] === $id));
            $r['meta'][$id] = count($targets) * 2 + ($indexable ? 1 : 0);
            if (!$indexable) {
                continue;
            }
            $keyword = trim((string) ($item['seo']['keyword'] ?? ''));
            if ($keyword === '') {
                $r['noKeyword'][] = $id;
            } else {
                $key = $node[self::N_LANG] . "\n" . self::keyword($keyword, $node[self::N_LANG]);
                if (!isset($r['keywords'][$key])) {
                    $r['keywords'][$key] = $id;
                } else {
                    $r['keywords'][$key] = array_merge((array) $r['keywords'][$key], [$id]);
                    $r['raw'][$key] ??= $keyword;
                }
            }
            // Même règle que l'analyse d'une page : un article, ou une page de plus de 300 mots, devrait mener ailleurs.
            if (!$targets && !$auto && ($node[self::N_TYPE] === 'post' || ($node[self::N_TYPE] === 'page' && self::words($blocks) > 300))) {
                $r['noOutgoing'][] = $id;
            }
        }
        return $r;
    }

    /** Nombre de mots d'un contenu ; 0 si ses blocs sont incomplets (fichier écrit à la main) plutôt qu'une analyse interrompue. */
    private static function words(array $blocks): int
    {
        try {
            return word_count(Blocks::text($blocks));
        } catch (\Throwable) {
            return 0;
        }
    }

    /** Menus : [points de départ de la navigation, contenus cités par un menu, liens de menu cassés (menu → liens)]. */
    private static function menus(): array
    {
        $roots = [self::$home !== '' ? self::$home : ':blog'];
        $cited = [];
        $broken = [];
        foreach (Menus::NAMES as $name) {
            foreach (Menus::items($name) as $entry) {
                if (($entry['path'] ?? '') === '') {
                    continue; // autre site
                }
                $to = self::resolve((string) $entry['path'], '/');
                if ($to[0] === 'n') {
                    $roots[] = $to[1];
                    $cited[$to[1]] = true;
                } elseif ($to[0] === 'h') {
                    $roots[] = ':' . $to[1];
                } elseif ($to[0] === 'b') {
                    $broken[$name][(string) $entry['path']] ??= ['url' => mb_substr((string) $entry['path'], 0, 300), 'reason' => $to[1], 'target' => (string) $to[2]];
                }
            }
        }
        return [$roots, $cited, $broken];
    }

    /**
     * Parcours du site depuis l'accueil et les menus, en suivant les liens des textes et ceux que le thème ajoute :
     * [contenus atteints (id → true), listes que rien ne cite (blog, shop)].
     */
    private static function reach(array $roots, array $adj): array
    {
        $reached = [];
        $hubs = [];
        $queue = [];
        $push = static function (int|string $key) use (&$reached, &$hubs, &$queue): void {
            if (is_string($key) && $key !== '' && $key[0] === ':') {
                // Une catégorie ou une page d'auteur mène à ses contenus, donc à leur liste (fil d'Ariane) : blog ou boutique.
                $hub = match (true) {
                    $key === ':blog' => self::$blogList ? 'blog' : '',
                    $key === ':shop' => self::$shopOn ? 'shop' : '',
                    str_starts_with($key, ':a:') => (self::$byAuthor[substr($key, 3)] ?? 0) > 0 ? 'blog' : '',
                    default => (self::$byCat[substr($key, 3)] ?? 0) > 0 ? (in_array(substr($key, 3), self::$catSlug['product'], true) ? 'shop' : 'blog') : '',
                };
                if ($hub !== '' && !isset($hubs[$hub])) {
                    $hubs[$hub] = true;
                    $queue[] = ':' . $hub;
                }
            } elseif (!isset($reached[$key]) && isset(self::$nodes[$key])) {
                $reached[$key] = true;
                $queue[] = $key;
            }
        };
        $terms = self::$shopOn ? array_filter([Shop::pageLink('terms')['id'] ?? null, Shop::pageLink('delivery')['id'] ?? null]) : [];
        $drain = static function () use (&$queue, $push, $adj, $terms): void {
            while ($queue) {
                $key = array_pop($queue);
                if (is_string($key) && $key[0] === ':') {
                    $type = $key === ':blog' ? 'post' : 'product';
                    foreach (self::$nodes as $id => $node) {
                        if ($node[self::N_TYPE] === $type) {
                            $push($id);
                        }
                    }
                    continue;
                }
                $node = self::$nodes[$key];
                foreach (isset($adj[$key]) ? explode(' ', $adj[$key]) : [] as $to) {
                    $push($to);
                }
                if ($node[self::N_TYPE] === 'post') {
                    if (self::$blogOn) {
                        $push(':blog');
                    }
                } elseif ($node[self::N_TYPE] === 'product') {
                    $push(':shop');
                    foreach ($terms as $id) {
                        $push($id);
                    }
                } else {
                    // Sous-page : le fil d'Ariane mène à ses pages parentes.
                    $segments = explode('/', $node[self::N_SLUG]);
                    for ($i = 1; $i < count($segments); $i++) {
                        $parent = self::$paths['/' . implode('/', array_slice($segments, 0, $i))] ?? null;
                        if ($parent !== null) {
                            $push($parent);
                        }
                    }
                }
                $group = $node[self::N_TGROUP] !== '' ? (self::$groups[$node[self::N_TGROUP]] ?? []) : [];
                foreach (count($group) > 1 ? $group : [] as $id) {
                    $push($id);
                }
            }
        };
        foreach ($roots as $root) {
            $push($root);
        }
        $drain();
        // Une liste que rien ne cite est signalée une fois ; ses contenus, eux, sont comptés comme listés.
        $lists = [];
        foreach (['blog' => self::$blogOn && self::$posts > 0, 'shop' => self::$shopOn && self::$products > 0] as $hub => $exists) {
            if ($exists && !isset($hubs[$hub])) {
                $lists[] = $hub;
                $push(':' . $hub);
                $drain();
            }
        }
        return [$reached, $lists];
    }

    /** [Nombres exacts, constats] à partir de ce qui a été lu et atteint ; chaque liste est coupée à MAX_LIST éléments. */
    private static function findings(array $read, array $reached, array $lists, array $menus, array $menuBroken): array
    {
        $in = $read['in'];
        $meta = $read['meta'];
        $item = static fn (int|string $id): array => self::item((string) $id, $in[$id] ?? 0, $meta[$id] >> 1);
        $cited = static fn (int|string $id): bool => (string) $id === self::$home || isset($menus[$id]) || ($in[$id] ?? 0) > 0;
        $counts = ['broken' => $read['brokenSources'] + count($menuBroken), 'broken_links' => $read['brokenLinks'], 'orphans' => 0, 'unlinked' => 0, 'cannibalized' => 0,
            'no_keyword' => count($read['noKeyword']), 'no_outgoing' => count($read['noOutgoing'])];
        $out = ['broken' => [], 'orphans' => [], 'unlinked' => [], 'cannibalization' => [], 'no_keyword' => [], 'no_outgoing' => []];

        foreach ($menuBroken as $name => $links) {
            $counts['broken_links'] += count($links);
            $out['broken'][] = ['id' => '', 'title' => '', 'path' => '', 'type' => 'menu', 'lang' => (string) Settings::get('lang'), 'in' => 0, 'out' => 0, 'menu' => (string) $name,
                'count' => count($links), 'links' => array_slice(array_values($links), 0, self::MAX_LINKS)];
        }
        foreach ($read['broken'] as $id => [$count, $links]) {
            if (count($out['broken']) < self::MAX_LIST) {
                $out['broken'][] = $item($id) + ['count' => $count, 'links' => $links];
            }
        }
        foreach ($lists as $hub) {
            $counts['orphans']++;
            $out['orphans'][] = ['id' => '', 'title' => $hub === 'blog' ? (string) Settings::get('blog.title') : Shop::title(), 'path' => $hub === 'blog' ? self::$blog : self::$shop,
                'type' => $hub, 'lang' => (string) Settings::get('lang'), 'in' => 0, 'out' => 0, 'count' => $hub === 'blog' ? self::$posts : self::$products];
        }
        foreach ($meta as $id => $m) {
            if (($m & 1) === 0) {
                continue; // exclu des moteurs
            }
            if (!isset($reached[$id])) {
                $counts['orphans']++;
                if (count($out['orphans']) < self::MAX_LIST) {
                    $out['orphans'][] = $item($id);
                }
                continue;
            }
            if ($cited($id)) {
                continue;
            }
            // Traductions : si l'une des langues est citée, les autres le sont par elle (« Lire en… »).
            $group = self::$nodes[$id][self::N_TGROUP];
            foreach ($group !== '' ? (self::$groups[$group] ?? []) : [] as $other) {
                if ($cited($other)) {
                    continue 2;
                }
            }
            $counts['unlinked']++;
            if (count($out['unlinked']) < self::MAX_LIST) {
                $out['unlinked'][] = $item($id);
            }
        }
        // Même expression-clé, même langue : une concurrence, sauf entre les membres d'un même groupe de traductions.
        $groups = [];
        foreach ($read['keywords'] as $key => $ids) {
            if (!is_array($ids)) {
                continue; // un seul contenu vise cette expression
            }
            $units = [];
            foreach ($ids as $id) {
                $group = self::$nodes[$id][self::N_TGROUP];
                $units[$group !== '' ? 'g' . $group : 'i' . $id] = true;
            }
            if (count($units) > 1) {
                $groups[$key] = $ids;
            }
        }
        $counts['cannibalized'] = count($groups);
        uasort($groups, static fn (array $a, array $b): int => count($b) <=> count($a));
        foreach (array_slice($groups, 0, self::MAX_LIST, true) as $key => $ids) {
            // Le contenu le plus cité d'abord : c'est le plus souvent la page à garder comme principale.
            usort($ids, static fn (int|string $a, int|string $b): int => ($in[$b] ?? 0) <=> ($in[$a] ?? 0));
            $out['cannibalization'][] = ['keyword' => (string) $read['raw'][$key], 'lang' => explode("\n", (string) $key, 2)[0], 'count' => count($ids),
                'items' => array_map($item, array_slice($ids, 0, self::MAX_GROUP))];
        }
        $out['no_keyword'] = array_map($item, array_slice($read['noKeyword'], 0, self::MAX_LIST));
        $out['no_outgoing'] = array_map($item, array_slice($read['noOutgoing'], 0, self::MAX_LIST));
        return [$counts, $out];
    }

    private static function item(string $id, int $in, int $out): array
    {
        $n = self::$nodes[$id];
        return ['id' => $id, 'title' => $n[self::N_TITLE], 'path' => $n[self::N_PATH], 'type' => $n[self::N_TYPE], 'lang' => $n[self::N_LANG], 'in' => $in, 'out' => $out];
    }

    /* ───────────────────────────── Où mène une adresse ───────────────────────────── */

    /**
     * Où mène un lien écrit dans le contenu d'adresse $from :
     *   ['x']               pas une adresse du site : autre site, e-mail, téléphone, ancre de la page elle-même
     *   ['n', id]           un contenu en ligne (directement, ou par une redirection, une ancienne adresse, un « / » final…)
     *   ['h', clé]          une liste automatique : blog, shop, c:<catégorie>, a:<auteur>
     *   ['k']               une autre adresse du site qui répond : flux, plan du site, fichier, recherche, version .md…
     *   ['b', raison, id]   une adresse du site qui ne répond pas (raison : not_found, draft, scheduled, shop_closed)
     */
    private static function resolve(string $url, string $from): array
    {
        $url = trim($url);
        if ($url === '' || $url[0] === '#') {
            return ['x'];
        }
        // Adresse relative (« page », « ../page ») : le navigateur la lit à partir du dossier de la page qui la porte.
        $dir = $url[0] !== '/' && !preg_match('~^[a-z][a-z0-9+.\-]*:~i', $url) ? substr($from, 0, (int) strrpos($from, '/') + 1) : '';
        $key = $dir . ' ' . $url;
        if (!isset(self::$memo[$key])) {
            if (count(self::$memo) >= self::MEMO) {
                self::$memo = [];
            }
            self::$memo[$key] = self::locate($url, $dir);
        }
        return self::$memo[$key];
    }

    private static function locate(string $url, string $dir): array
    {
        if (str_starts_with($url, '//')) {
            $url = 'http:' . $url;
        }
        if (preg_match('~^https?://~i', $url)) {
            $p = parse_url($url);
            if (!is_array($p) || self::$host === '' || self::bare((string) ($p['host'] ?? '')) !== self::$host || self::port($p) !== self::$port) {
                return ['x'];
            }
            $path = (string) ($p['path'] ?? '/');
            $query = (string) ($p['query'] ?? '');
            // Site installé dans un sous-dossier : le reste du domaine est un autre site.
            if (self::$base !== '') {
                if ($path !== self::$base && !str_starts_with($path, self::$base . '/')) {
                    return ['x'];
                }
                $path = substr($path, strlen(self::$base));
            }
        } elseif ($dir === '' && $url[0] !== '/') {
            return ['x']; // mailto:, tel:
        } else {
            [$path, $query] = array_pad(explode('?', explode('#', $url, 2)[0], 2), 2, '');
            if ($path === '') {
                return ['x']; // « ?page=2 » : la page elle-même
            }
            if ($path[0] !== '/') {
                $path = self::join($dir, $path);
            }
        }
        $path = rawurldecode($path === '' ? '/' : $path);
        // Antislash ou caractère de contrôle : jamais une adresse servie (Site::canonical).
        if (preg_match('~[\\\\\x00-\x1f\x7f]~', $path)) {
            return ['b', 'not_found', ''];
        }
        // Ancienne adresse à paramètres (/?p=123) : elle mène à sa page, ou nulle part si elle est inconnue (Aliases::handle).
        if ($query !== '' && ($path === '/' || $path === '/index.php')) {
            parse_str($query, $params);
            $alias = Aliases::key($params);
            if ($alias !== '') {
                $target = str_ends_with($alias, ':?') ? null : Aliases::resolve($alias);
                return $target === null ? ['b', 'not_found', ''] : self::route(self::pathOf($target), 1);
            }
        }
        return self::route($path, 0);
    }

    /** Ce que le site répond à un chemin, dans l'ordre de Site::handle et Site::route. */
    private static function route(string $path, int $depth): array
    {
        if (isset(self::$routes[$path])) {
            return ['n', self::$routes[$path]];
        }
        $raw = $path;
        // Une seule adresse par page (Site::canonical) : index.php, « / » en double ou final et majuscules sont redirigés.
        if ($path === '/index.php' || str_starts_with($path, '/index.php/')) {
            $path = substr($path, 10) ?: '/';
        }
        $path = (string) preg_replace('~/{2,}~', '/', $path);
        if ($path !== '/' && str_ends_with($path, '/')) {
            $path = rtrim($path, '/') ?: '/';
        }
        if (preg_match('/[A-Z]/', $path)) {
            $path = strtolower($path);
        }
        if ($path === '/') {
            return self::$home !== '' ? ['n', self::$home] : ['h', 'blog'];
        }
        if (isset(self::$routes[$path . '/'])) {
            return ['n', self::$routes[$path . '/']];
        }
        $served = match ($path) {
            '/robots.txt', '/sitemap.xml' => true,
            '/llms.txt' => (bool) Settings::get('geo.llms'),
            '/llms-full.txt' => Settings::get('geo.llms') && Settings::get('geo.llms_full'),
            '/feed.xml' => self::$blogOn,
            '/products.xml' => self::$shopOn,
            '/ads.txt' => Ads::txt() !== null,
            '/favicon.ico' => is_file(ECLAIR_ROOT . '/media/site/icon-32.png'),
            default => IndexNow::enabled() && $path === '/' . IndexNow::key() . '.txt',
        };
        if ($served) {
            return ['k'];
        }
        // Version Markdown d'un contenu (GEO).
        if (str_ends_with($path, '.md') && Settings::get('geo.markdown')) {
            $target = substr($path, 0, -3);
            $id = self::$paths[$target === '/index' ? '/' : $target] ?? null;
            if ($id !== null && !self::$nodes[$id][self::N_NOINDEX]) {
                return ['k'];
            }
        }
        // Administration et adresses techniques : hors du site public, jamais vérifiées.
        $admin = '/' . Settings::get('admin_path', 'admin');
        if ($path === $admin || str_starts_with($path, $admin . '/') || preg_match('~^/(_eclair|__eclair|\.well-known)/~', $path)) {
            return ['k'];
        }
        if (self::$home !== '' && $path === '/' . self::$nodes[self::$home][self::N_SLUG]) {
            return ['n', self::$home];
        }
        if ($path === '/' . Theme::words()['search'] && Settings::get('search')) {
            return ['k'];
        }
        foreach (['post' => [self::$blogOn, self::$blog], 'product' => [self::$shopOn, self::$shop]] as $kind => [$on, $root]) {
            if ($on && ($path === $root || str_starts_with($path, $root . '/'))) {
                $hub = self::listing(substr($path, strlen($root)), $kind);
                if ($hub !== null) {
                    return $hub === '' ? ['b', 'not_found', ''] : ['h', $hub];
                }
            }
        }
        if (isset(self::$paths[$path])) {
            return ['n', self::$paths[$path]];
        }
        if (self::file($raw)) {
            return ['k'];
        }
        if (isset(self::$redirects[$path])) {
            $to = self::$redirects[$path];
            // Vers un autre site : le lien répond. Vers une page du site : il vaut ce que vaut sa cible.
            return str_starts_with($to, '/') && $depth < 3 ? self::route(self::pathOf($to), $depth + 1) : ['k'];
        }
        if (isset(self::$extRoutes[$path])) {
            return ['k'];
        }
        $hidden = self::$hidden[$path] ?? self::$hidden[$path . '/'] ?? null;
        return $hidden !== null ? ['b', $hidden[1], $hidden[0]] : ['b', 'not_found', ''];
    }

    /**
     * Liste automatique servie sous l'adresse du blog ou de la boutique ($rest : la suite du chemin) : sa clé (blog, shop,
     * c:<catégorie>, a:<auteur>), '' si la page demandée dépasse la dernière (page introuvable), null si ce n'est pas une liste.
     */
    private static function listing(string $rest, string $kind): ?string
    {
        $words = Theme::words();
        $page = preg_quote($words['page'], '~');
        $per = max(1, (int) ($kind === 'post' ? Settings::get('blog.per_page', 9) : Settings::get('shop.per_page', 12)));
        $fits = static fn (int $count, string $n): bool => $n === '' || (int) $n <= max(1, (int) ceil($count / $per));
        $all = $kind === 'post' ? self::$posts : self::$products;
        $hub = $kind === 'post' ? 'blog' : 'shop';
        if ($rest === '') {
            return $hub;
        }
        if (preg_match('~^/' . $page . '/([1-9]\d{0,5})$~', $rest, $m)) {
            return $fits($all, $m[1]) ? $hub : '';
        }
        if ($kind === 'post' && preg_match('~^/' . preg_quote($words['author'], '~') . '/([a-z0-9-]+)(?:/' . $page . '/([1-9]\d{0,5}))?$~', $rest, $m)) {
            if (self::$authors === null) {
                self::$authors = [];
                foreach (Users::all() as $user) {
                    self::$authors[(string) ($user['slug'] ?? '')] = (string) $user['id'];
                }
            }
            $uid = self::$authors[$m[1]] ?? '';
            // Page d'auteur seulement pour une personne qui a publié (Site::route).
            if ($uid !== '' && (self::$byAuthor[$uid] ?? 0) > 0) {
                return $fits(self::$byAuthor[$uid], $m[2] ?? '') ? 'a:' . $uid : '';
            }
        }
        if (preg_match('~^/([a-z0-9-]+)(?:/' . $page . '/([1-9]\d{0,5}))?$~', $rest, $m) && isset(self::$catSlug[$kind][$m[1]])) {
            $cid = self::$catSlug[$kind][$m[1]];
            return $fits(self::$byCat[$cid] ?? 0, $m[2] ?? '') ? 'c:' . $cid : '';
        }
        return null;
    }

    /**
     * Fichier que le serveur web sert tel quel (médiathèque, actifs, fichier déposé à la racine) : présent, hors des
     * dossiers internes, des fichiers cachés et des scripts, comme le veulent les règles du .htaccess.
     */
    private static function file(string $path): bool
    {
        if (!str_contains(basename($path), '.') || str_contains($path, '/../') || preg_match('~^/(app|data|cache)(/|$)|^/site/(themes|extensions)(/|$)|(^|/)\.|\.(php\d?|phtml|phar|inc)$~i', $path)) {
            return false;
        }
        return is_file(ECLAIR_ROOT . $path) || (str_starts_with($path, '/assets/') && is_file(Themes::assetsDir() . '/legacy' . $path));
    }

    /** Chemin d'une adresse interne (« /page?x=1#y » → « /page »). */
    private static function pathOf(string $target): string
    {
        return rawurldecode(explode('?', explode('#', $target, 2)[0], 2)[0]) ?: '/';
    }

    /** Adresse relative lue depuis un dossier : « ../ » et « ./ » résolus, « / » final gardé. */
    private static function join(string $dir, string $relative): string
    {
        $out = [];
        foreach (explode('/', $dir . $relative) as $segment) {
            if ($segment === '..') {
                array_pop($out);
            } elseif ($segment !== '' && $segment !== '.') {
                $out[] = $segment;
            }
        }
        return '/' . implode('/', $out) . ($out && str_ends_with($relative, '/') ? '/' : '');
    }

    /** Nom d'hôte comparable : en minuscules, sans « www. ». */
    private static function bare(string $host): string
    {
        $host = strtolower($host);
        return str_starts_with($host, 'www.') ? substr($host, 4) : $host;
    }

    /** Port d'une adresse décomposée, null pour le port habituel de son protocole. */
    private static function port(array $url): ?int
    {
        $port = isset($url['port']) ? (int) $url['port'] : null;
        return $port === (strtolower((string) ($url['scheme'] ?? '')) === 'https' ? 443 : 80) ? null : $port;
    }
}
