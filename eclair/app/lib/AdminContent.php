<?php
// SPDX-License-Identifier: AGPL-3.0-only
// Copyright (c) 2026 Thierry Gustin
declare(strict_types=1);

namespace Eclair;

defined('ECLAIR') || exit;

/** Administration des contenus : liste, éditeur, enregistrement, aperçu, révisions. */
final class AdminContent
{
    public static function list(array $user): never
    {
        $type = Req::query('type');
        $status = Req::query('status');
        $q = mb_strtolower(trim(Req::query('q')));
        $entries = array_filter(Content::index(), function (array $e) use ($type, $status, $q): bool {
            return ($type === '' || $e['type'] === $type)
                && ($status === '' || ($status === 'scheduled' ? $e['status'] === 'published' && $e['date'] > time() : $e['status'] === $status))
                && ($q === '' || str_contains(mb_strtolower($e['title'] . ' ' . $e['slug']), $q));
        });
        uasort($entries, fn ($a, $b) => $b['updated'] <=> $a['updated']);
        Admin::view('content', ['entries' => $entries, 'type' => $type, 'status' => $status, 'q' => Req::query('q')], t('Contenus'));
    }

    public static function create(array $user, string $type): never
    {
        self::editor($user, null, $type);
    }

    public static function edit(array $user, string $id): never
    {
        $item = Content::get($id);
        if (!$item) {
            Admin::view('error', ['title' => t('Contenu introuvable'), 'text' => t('Il a peut-être été supprimé.')], t('Contenu introuvable'), 404);
        }
        self::editor($user, $item, $item['type'], self::proposal($user, $item));
    }

    /**
     * Modification proposée par Claude ou ChatGPT (connecteur MCP) pour un contenu publié : elle s'applique dans
     * l'éditeur, et la personne l'enregistre (ou non). Périmée si le contenu a changé depuis.
     */
    private static function proposal(array $user, array $item): ?array
    {
        $pid = preg_replace('/[^a-z0-9]/', '', Req::query('proposal')) ?? '';
        $p = $pid !== '' ? Store::read('ai/proposals/' . $pid) : null;
        if (!is_array($p) || $p['content'] !== $item['id'] || ($p['user'] !== $user['id'] && $user['role'] !== 'admin')) {
            return null;
        }
        if (AiTools::stale($p, $item)) {
            return ['stale' => true]; // modifié depuis, même dans la seconde (empreinte de la version de base)
        }
        $d = Content::build($p['data'], $user, $item);
        $media = [];
        foreach (array_filter(array_merge([$d['image']], $d['product']['gallery'] ?? [], Blocks::media($d['blocks']))) as $mid) {
            if ($m = Media::get($mid)) {
                $media[$mid] = AdminMedia::export($m);
            }
        }
        return ['note' => implode(' · ', (array) $p['changes']), 'media' => $media, 'patch' => ['title' => $d['title'], 'summary' => $d['summary'], 'image' => $d['image'],
            'seo' => $d['seo'], 'blocks' => $d['blocks']] + (isset($d['product']) ? ['product' => $d['product']] : [])];
    }

    private static function editor(array $user, ?array $item, string $type, ?array $proposal = null): never
    {
        $isNew = $item === null;
        $item ??= [
            'id' => '', 'type' => $type, 'status' => 'draft', 'title' => '', 'slug' => '', 'lang' => Settings::get('lang'),
            'tgroup' => '', 'blocks' => [], 'summary' => '', 'image' => '', 'category' => '', 'author' => $user['id'], 'date' => 0, 'updated' => 0,
            'seo' => ['title' => '', 'description' => '', 'keyword' => '', 'canonical' => '', 'noindex' => false],
            'options' => ['hide_title' => false, 'toc' => 'auto', 'wide' => false],
        ];
        if ($item['type'] === 'product') {
            $item['product'] = Shop::normalize($item['product'] ?? []);
        }
        // Dates affichées dans le fuseau du site (et non celui du navigateur).
        $item['date_local'] = $item['date'] ? date('Y-m-d\TH:i', (int) $item['date']) : '';
        $mediaIds = array_merge([$item['image']], $item['product']['gallery'] ?? [], Blocks::media($item['blocks']));
        $media = [];
        foreach (array_filter($mediaIds) as $id) {
            $m = Media::get($id);
            if ($m) {
                $media[$id] = AdminMedia::export($m);
            }
        }
        $translations = [];
        foreach (Content::index() as $e) {
            if ($e['id'] !== $item['id']) {
                $translations[] = ['id' => $e['id'], 'title' => $e['title'], 'lang' => $e['lang'], 'tgroup' => $e['tgroup'], 'type' => $e['type']];
            }
        }
        $entry = $isNew ? null : Content::entry($item);
        // « Crée ta page avec l'IA » : proposé pour un nouveau contenu, seulement si l'IA est active pour cette personne.
        $compose = null;
        if ($isNew && Ai::allowed($user)) {
            Ai::choose((string) ($user['ai'] ?? ''));
            $compose = ['provider' => Ai::provider(), 'providers' => Ai::providers()];
        }
        Admin::view('editor', [
            'layout' => 'bare',
            // Contributeur : ni bouton Publier ni choix de l'état ; un contenu en ligne s'ouvre en lecture.
            'canPublish' => Auth::can('publish'),
            'item' => $item,
            'compose' => $compose,
            'js' => ['editor' => [
                'item' => $item,
                'isNew' => $isNew,
                'path' => $entry ? Content::path($entry) : '',
                'visible' => $entry ? Content::visible($entry) : false,
                'media' => $media,
                'categories' => array_map(fn ($c) => ['id' => $c['id'], 'name' => $c['name'], 'kind' => $c['kind']], Categories::all()),
                'users' => array_values(array_map(fn ($u) => ['id' => $u['id'], 'name' => $u['name']], Users::all())),
                'langs' => Content::LANGS,
                'extBlocks' => Extensions::editorBlocks(),
                'translations' => $translations,
                'site' => [
                    'name' => Settings::get('name'),
                    'url' => Settings::get('url'),
                    'host' => (string) parse_url((string) Settings::get('url'), PHP_URL_HOST),
                    'blog' => Content::blogPath(),
                    'home' => Settings::get('home'),
                    'format' => Settings::get('seo.title_format'),
                    'blogOn' => (bool) Settings::get('blog.enabled'),
                    'shop' => Shop::path(),
                    'shopOn' => Shop::enabled(),
                    'currency' => Shop::CURRENCIES[Shop::currency()],
                ],
                'gd' => Media::gd(),
                'analysis' => Analyzer::run($item),
                'proposal' => $proposal,
                // Lien d'aperçu partagé en cours (« Lien actif jusqu'au… ») : son adresse, elle, n'est montrée qu'à sa création.
                'share' => !$isNew && Store::exists('shares') ? Share::until($item['id']) : '',
                'canShare' => Auth::can('publish'),
            ]],
        ], $isNew ? t('Nouveau contenu') : $item['title']);
    }

    public static function save(array $user): never
    {
        $data = Req::json();
        // Corps absent, tronqué ou qui n'est pas un objet JSON : refusé, au lieu de créer un brouillon vide « Sans titre ».
        if ($data === [] || array_is_list($data)) {
            Http::json(['ok' => false, 'error' => t('Données invalides : rien à enregistrer.')], 400);
        }
        $id = (string) ($data['id'] ?? '');
        if ($id !== '' && !Content::get($id)) {
            Http::json(['ok' => false, 'error' => t('Ce contenu n’existe plus.')], 404);
        }
        try {
            $item = Content::save($data, $user);
        } catch (\OverflowException $e) {
            Http::json(['ok' => false, 'error' => $e->getMessage()], 422); // nombre de contenus ou index de recherche au maximum
        }
        $link = preg_replace('/[^a-z0-9]/', '', (string) ($data['translation_of'] ?? '')) ?? '';
        if ($link !== '') {
            Content::linkTranslation($item['id'], $link);
            $item = Content::get($item['id']) ?? $item;
        }
        $entry = Content::entry($item);
        $path = Content::path($entry);
        if (Content::visible($entry) && !$item['seo']['noindex'] && IndexNow::enabled()) {
            register_shutdown_function(static function () use ($path): void {
                Http::finish();
                IndexNow::ping([$path]);
            });
        }
        Http::json([
            'ok' => true,
            'item' => $item + ['date_local' => date('Y-m-d\TH:i', (int) $item['date'])],
            'path' => $path,
            'url' => path_to($path),
            'visible' => Content::visible($entry),
            'analysis' => Analyzer::run($item),
        ]);
    }

    public static function analyze(array $user): never
    {
        $data = Req::json();
        $old = ($data['id'] ?? '') !== '' ? Content::get((string) $data['id']) : null;
        $item = Content::build($data, $user, $old);
        Http::json(['ok' => true, 'analysis' => Analyzer::run($item), 'slug' => $item['slug'], 'path' => Content::path(Content::entry($item))]);
    }

    public static function preview(array $user): never
    {
        $data = json_decode(Req::input('data'), true);
        if (!is_array($data)) {
            Http::send('Bad request', 400, ['Content-Type: text/plain; charset=utf-8']);
        }
        $old = ($data['id'] ?? '') !== '' ? Content::get((string) $data['id']) : null;
        $item = Content::build($data, $user, $old);
        $entry = Content::entry($item);
        // Mode Visuel : même route (session, jeton CSRF, droit « content »), rendu modifiable sur place.
        $edit = Req::input('edit') === '1';
        if ($edit) {
            $item['blocks'] = Blocks::edit($data['blocks'] ?? []);
        }
        Site::single($entry, true, $item, $edit);
    }

    public static function previewSaved(array $user, string $id): never
    {
        $item = Content::get($id);
        if (!$item) {
            Site::notFound();
        }
        Site::single(Content::entry($item), true, $item);
    }

    /**
     * Lien d'aperçu partageable d'un contenu enregistré (Share) : créé, ce qui révoque le précédent, ou révoqué (« off »).
     * Même route protégée que l'éditeur : session, jeton CSRF, droit « content ».
     */
    public static function share(array $user): never
    {
        // Montrer un brouillon à quelqu'un d'extérieur, c'est déjà le publier un peu : pas avec le rôle de contributeur.
        if (!Auth::can('publish')) {
            throw new Refused(t('Ton rôle ne permet pas de partager l’aperçu d’un contenu : demande à une personne habilitée.'));
        }
        $data = Req::json();
        $id = $data['id'] ?? '';
        if (!is_string($id) || !Content::get($id)) {
            Http::json(['ok' => false, 'error' => t('Ce contenu n’existe plus.')], 404);
        }
        if (!empty($data['off'])) {
            Share::revoke($id);
            Http::json(['ok' => true]);
        }
        Http::json(['ok' => true] + Share::create($id));
    }

    public static function delete(array $user): never
    {
        $data = Req::wantsJson() ? Req::json() : $_POST;
        $id = preg_replace('/[^a-z0-9]/', '', (string) ($data['id'] ?? '')) ?? '';
        // Contributeur : il ne retire rien du site ; seuls des brouillons se suppriment avec son rôle.
        if (!Auth::can('publish') && (Content::brief($id)['status'] ?? 'draft') !== 'draft') {
            throw new Refused(t('Ce contenu est en ligne ou programmé : ton rôle ne permet pas de le supprimer.'));
        }
        Content::delete($id, Sanitize::text($data['redirect'] ?? '', 300));
        if (Req::wantsJson()) {
            Http::json(['ok' => true]);
        }
        Admin::back('content', t('Contenu supprimé.'));
    }

    public static function duplicate(array $user): never
    {
        $data = Req::json();
        try {
            $copy = Content::duplicate(preg_replace('/[^a-z0-9]/', '', (string) ($data['id'] ?? '')) ?? '', $user);
        } catch (\OverflowException $e) {
            Http::json(['ok' => false, 'error' => $e->getMessage()], 422);
        }
        Http::json($copy ? ['ok' => true, 'id' => $copy['id'], 'edit' => admin_url('edit/' . $copy['id'])] : ['ok' => false], $copy ? 200 : 404);
    }

    public static function revisions(array $user, string $id): never
    {
        Http::json(['ok' => true, 'revisions' => array_map(fn ($r) => $r + ['when' => fmt_date($r['updated'], I18n::lang(), true)], Content::revisions($id))]);
    }

    public static function revision(array $user, string $id, string $name): never
    {
        $rev = Content::revision($id, $name);
        Http::json($rev ? ['ok' => true, 'item' => $rev] : ['ok' => false], $rev ? 200 : 404);
    }

    /** Suggestions de liens internes pour l'éditeur (maillage interne). */
    public static function links(array $user): never
    {
        $q = mb_strtolower(trim(Req::query('q')));
        $out = [];
        foreach (Content::published() as $e) {
            if ($q === '' || str_contains(mb_strtolower($e['title'] . ' ' . $e['slug']), $q)) {
                $out[] = ['title' => $e['title'], 'path' => Content::path($e), 'type' => ['post' => t('Article'), 'product' => t('Produit')][$e['type']] ?? t('Page')];
            }
        }
        foreach (Categories::all() as $c) {
            if ($q === '' || str_contains(mb_strtolower($c['name']), $q)) {
                $out[] = ['title' => $c['name'], 'path' => Categories::path($c), 'type' => t('Catégorie')];
            }
        }
        Http::json(['ok' => true, 'links' => array_slice($out, 0, 8)]);
    }

    public static function ping(array $user): never
    {
        Http::json(['ok' => true]);
    }
}
