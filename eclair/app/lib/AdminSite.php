<?php
// SPDX-License-Identifier: AGPL-3.0-only
// Copyright (c) 2026 Thierry Gustin
declare(strict_types=1);

namespace Eclair;

defined('ECLAIR') || exit;

/** Menus, catégories, messages, redirections et liens internes. */
final class AdminSite
{
    public static function menus(array $user): never
    {
        $options = [];
        foreach (Content::index() as $e) {
            $options[] = ['type' => 'content', 'id' => $e['id'], 'label' => $e['title'], 'kind' => ['post' => t('Article'), 'product' => t('Produit')][$e['type']] ?? t('Page'), 'draft' => !Content::visible($e)];
        }
        foreach (Categories::all() as $c) {
            $options[] = ['type' => 'category', 'id' => $c['id'], 'label' => $c['name'], 'kind' => t('Catégorie')];
        }
        if (Settings::get('blog.enabled')) {
            $options[] = ['type' => 'blog', 'id' => '', 'label' => (string) Settings::get('blog.title'), 'kind' => t('Blog')];
        }
        if (Shop::enabled()) {
            $options[] = ['type' => 'shop', 'id' => '', 'label' => Shop::title(), 'kind' => t('Boutique')];
        }
        $resolve = function (array $item) use ($options): array {
            foreach ($options as $o) {
                if ($o['type'] === $item['type'] && $o['id'] === $item['id']) {
                    return $item + ['title' => $o['label'], 'kind' => $o['kind']];
                }
            }
            return $item + ['title' => $item['url'] ?? '', 'kind' => t('Lien')];
        };
        $menus = ['main' => Menus::raw('main'), 'footer' => Menus::raw('footer')];
        // Menu proposé par Claude ou ChatGPT (connecteur MCP) : montré à la place de l'actuel, appliqué seulement à l'enregistrement.
        $proposed = SiteTools::pending('menu', Req::query('proposal'));
        if ($proposed && in_array($proposed['data']['name'] ?? '', Menus::NAMES, true) && is_array($proposed['data']['items'] ?? null)) {
            $menus[$proposed['data']['name']] = array_values(array_filter($proposed['data']['items'], 'is_array'));
        } else {
            $proposed = null;
        }
        Admin::view('menus', [
            'menus' => ['main' => array_map($resolve, $menus['main']), 'footer' => array_map($resolve, $menus['footer'])],
            'options' => $options,
            'proposed' => $proposed,
            'gone' => $proposed === null && Req::query('proposal') !== '',
        ], t('Menus'));
    }

    public static function saveMenus(array $user): never
    {
        $payload = json_decode(Req::input('menus'), true);
        if (is_array($payload)) {
            foreach (Menus::NAMES as $name) {
                Menus::save($name, is_array($payload[$name] ?? null) ? $payload[$name] : []);
            }
            SiteTools::done('menu', Req::input('proposal'));
        }
        Admin::back('menus', t('Menus enregistrés.'));
    }

    public static function categories(array $user): never
    {
        // Catégorie proposée par le connecteur MCP : le formulaire de création est prérempli, rien n'existe avant « Enregistrer ».
        $proposed = SiteTools::pending('category', Req::query('proposal'));
        $edit = Categories::get(Req::query('edit'));
        $kind = Req::query('kind') === 'product' ? 'product' : 'post';
        if ($proposed && !$edit) {
            $edit = ['id' => '', 'slug' => '', 'name' => (string) ($proposed['data']['name'] ?? ''), 'description' => (string) ($proposed['data']['description'] ?? ''),
                'seo_title' => (string) ($proposed['data']['seo_title'] ?? '')];
            $kind = ($proposed['data']['kind'] ?? '') === 'product' && Shop::enabled() ? 'product' : 'post';
        } else {
            $proposed = null;
        }
        Admin::view('categories', [
            'categories' => Categories::all(),
            'counts' => Categories::counts('post') + Categories::counts('product'),
            'edit' => $edit,
            'shop' => Shop::enabled() || Categories::of('product'),
            'kind' => $kind,
            'proposed' => $proposed,
            'gone' => $proposed === null && Req::query('proposal') !== '',
        ], t('Catégories'));
    }

    public static function saveCategory(array $user): never
    {
        if (Req::input('action') === 'delete') {
            Categories::delete(Req::input('id'));
            Admin::back('categories', t('Catégorie supprimée.'));
        }
        if (Sanitize::text(Req::input('name'), 80) === '') {
            Admin::back('categories', t('Donne un nom à la catégorie.'), 'bad');
        }
        try {
            Categories::save([
                'id' => Req::input('id'),
                'name' => Req::input('name'),
                'slug' => Req::input('slug'),
                'description' => Req::input('description'),
                'seo_title' => Req::input('seo_title'),
                'kind' => Req::input('kind'),
            ]);
        } catch (\RuntimeException $e) {
            Admin::back('categories', $e->getMessage(), 'bad');
        }
        SiteTools::done('category', Req::input('proposal'));
        Admin::back('categories', t('Catégorie enregistrée.'));
    }

    public static function messages(array $user): never
    {
        $pages = max(1, (int) ceil(Messages::count() / Messages::PER_PAGE));
        $page = max(1, min($pages, (int) Req::query('p', '1')));
        Admin::view('messages', ['messages' => Messages::page($page), 'page' => $page, 'pages' => $pages], t('Messages'));
    }

    public static function messageAction(array $user): never
    {
        $id = Req::input('id');
        if (Req::input('action') === 'delete') {
            Messages::delete($id);
            Admin::back('messages', t('Message supprimé.'));
        }
        Messages::markRead($id);
        Admin::back('messages');
    }

    /**
     * Liens internes : audit du site entier (pages orphelines, liens cassés, expressions-clés en double). Le résultat gardé
     * est affiché tant que le site n'a pas changé ; sinon il est recalculé à l'ouverture de l'écran (SiteAudit).
     */
    public static function audit(array $user): never
    {
        Admin::view('audit', ['audit' => SiteAudit::run()], t('Liens internes'));
    }

    public static function runAudit(array $user): never
    {
        SiteAudit::run(true);
        Admin::back('audit', t('Analyse refaite.'));
    }

    public static function redirects(array $user): never
    {
        // Redirection proposée par le connecteur MCP : le formulaire d'ajout est prérempli, rien n'est ajouté avant le clic.
        $proposed = SiteTools::pending('redirect', Req::query('proposal'));
        Admin::view('redirects', ['redirects' => array_reverse(Redirects::listing()), 'proposed' => $proposed, 'gone' => $proposed === null && Req::query('proposal') !== ''], t('Redirections'));
    }

    /** Robots IA : quelles IA lisent le site, quelles pages, pour quel usage (journal noté par index.php). */
    public static function saveRedirect(array $user): never
    {
        if (Req::input('action') === 'delete') {
            Redirects::remove(Req::input('from'));
            Cache::purge();
            Admin::back('redirects', t('Redirection supprimée.'));
        }
        $from = Redirects::normalize(Req::input('from'));
        $to = trim(Req::input('to'));
        if ($from === '/' || $to === '') {
            Admin::back('redirects', t('Indique une ancienne adresse et une nouvelle.'), 'bad');
        }
        // /.well-known/ (validations de domaine), /_eclair/ et /__eclair/ appartiennent à l'hébergement et à Éclair.
        $admin = Auth::can('settings');
        if (!Redirects::allowed($from, $admin)) {
            Admin::back('redirects', t('Cette adresse est déjà utilisée : choisis-en une autre.'), 'bad');
        }
        if (mb_strlen($from) > Redirects::MAX_LENGTH || (!preg_match('~^https?://~i', $to) && mb_strlen(Redirects::normalize($to)) > Redirects::MAX_LENGTH)) {
            Admin::back('redirects', t('Adresse trop longue : {n} caractères au maximum.', ['n' => Redirects::MAX_LENGTH]), 'bad');
        }
        if (Redirects::full() && Redirects::find($from) === null) {
            Admin::back('redirects', t('Limite de {n} redirections atteinte : supprime celles qui ne servent plus.', ['n' => Redirects::MAX]), 'bad');
        }
        if (!Redirects::add($from, $to, false, Req::input('code') === '302' ? 302 : 301, $admin)) {
            Admin::back('redirects', t('Indique une ancienne adresse et une nouvelle.'), 'bad');
        }
        Cache::purge();
        SiteTools::done('redirect', Req::input('proposal'));
        Admin::back('redirects', t('Redirection ajoutée.'));
    }
}
