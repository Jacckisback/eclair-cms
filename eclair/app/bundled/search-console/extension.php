<?php
// SPDX-License-Identifier: AGPL-3.0-only
// Copyright (c) 2026 Thierry Gustin
/**
 * Fonction « Google Search Console », livrée avec Éclair : les requêtes, les clics et les positions du site dans Google,
 * lus par un compte de service (lecture seule), gardés en cache et montrés dans l'administration, au tableau de bord et
 * au connecteur MCP. Rien n'est chargé ni appelé pour une page publique.
 */
defined('ECLAIR') || exit;

require_once __DIR__ . '/lib/SearchConsole.php';

use Eclair\Admin;
use Eclair\Auth;
use Eclair\Extensions;
use Eclair\Req;
use EclairExt\SearchConsole\SearchConsole;

return new class {
    private const BACK = 'x/search-console';

    /** Page de la fonction (droit Contenus) : le rapport en cache ; la connexion n'est montrée qu'avec le droit Réglages. */
    public function page(array $user, array $ctx): never
    {
        Admin::extensionPage('search-console', __DIR__ . '/lib/page.php', ['s' => SearchConsole::status(), 'report' => SearchConsole::report(),
            'admin' => Auth::allows($user, 'settings'), 'css' => Extensions::asset('search-console', 'assets/search-console.css')], 'Google Search Console');
    }

    /**
     * Connexion (droit Réglages, mot de passe confirmé comme pour Google Drive) : clé du compte de service et propriété,
     * ou la propriété seule quand une clé est déjà en place. Les premiers chiffres sont demandés aussitôt.
     */
    public function connect(array $user, array $ctx): never
    {
        if (!Auth::confirmed($user)) {
            Admin::back(self::BACK, t('Mot de passe incorrect.'), 'bad');
        }
        $error = Req::input('key') === '' && SearchConsole::connected() ? SearchConsole::move(Req::input('property')) : SearchConsole::connect(Req::input('key'), Req::input('property'));
        if ($error !== '') {
            Admin::back(self::BACK, $error, 'bad');
        }
        $r = SearchConsole::refresh();
        // En cas de refus de Google, la consigne est affichée sur la page (dernière erreur notée) : pas deux fois.
        $r['status'] === 'error' ? Admin::back(self::BACK, t('Enregistré, mais Google ne donne pas encore les chiffres : la raison est indiquée ci-dessous.'), 'warn')
            : Admin::back(self::BACK, t('Search Console connectée.'));
    }

    /** Essai de connexion (droit Réglages). */
    public function test(array $user, array $ctx): never
    {
        $r = SearchConsole::test();
        Admin::back(self::BACK, !$r['ok'] && !empty($r['noted']) ? t('Google n’a pas donné les chiffres : la raison est indiquée ci-dessous.') : $r['message'], $r['ok'] ? 'ok' : 'bad');
    }

    /** Déconnexion (droit Réglages, mot de passe confirmé) : la clé est effacée du serveur. */
    public function disconnect(array $user, array $ctx): never
    {
        if (!Auth::confirmed($user)) {
            Admin::back(self::BACK, t('Mot de passe incorrect.'), 'bad');
        }
        SearchConsole::disconnect();
        Admin::back(self::BACK, t('Search Console déconnectée : la clé est effacée de ce site. Pour qu’elle ne serve plus nulle part, supprime-la aussi dans Google Cloud (compte de service, onglet « Keys »).'));
    }

    /** Bouton « Actualiser » (droit Contenus) : au plus une fois toutes les 12 heures. */
    public function refresh(array $user, array $ctx): never
    {
        $r = SearchConsole::refresh();
        Admin::back(self::BACK, $r['status'] === 'error' ? t('Google n’a pas donné les chiffres : la raison est indiquée ci-dessous.') : $r['message'], match ($r['status']) {
            'done' => 'ok',
            'error' => 'bad',
            default => 'warn',
        });
    }

    /** Carte du tableau de bord : le rapport en cache seulement, jamais d'appel à Google. */
    public function card(array $user, array $ctx): array
    {
        if (!SearchConsole::connected()) {
            return Auth::allows($user, 'settings') ? ['title' => 'Google Search Console', 'link' => self::BACK,
                'text' => t('Pas encore connectée : relie ta propriété pour voir ici tes clics et tes positions dans Google.')] : [];
        }
        $r = SearchConsole::report();
        if ($r === null || !empty($r['empty']) || !is_array($r['now'] ?? null)) {
            return ['title' => 'Google Search Console', 'link' => self::BACK, 'text' => t('Connectée. Pas encore de chiffres à montrer.')];
        }
        $change = SearchConsole::change($r['now'], $r['before'] ?? null)['clicks_percent'] ?? null;
        return ['title' => 'Google Search Console', 'link' => self::BACK, 'text' => t('{days} derniers jours connus de Google. Clics : {clicks}{change} · impressions : {impressions} · position moyenne : {position}.', [
            'days' => SearchConsole::DAYS, 'clicks' => SearchConsole::num($r['now']['clicks']), 'impressions' => SearchConsole::num($r['now']['impressions']),
            'change' => $change === null ? '' : ' (' . ($change < 0 ? '−' : '+') . t('{n} %', ['n' => SearchConsole::num(abs($change), abs($change) < 10 ? 1 : 0)]) . ')',
            'position' => SearchConsole::num($r['now']['position'], 1)])];
    }

    /** Tâche planifiée (appelée chaque heure) : le rapport n'est refait que s'il a plus de 12 heures. */
    public function tick(array $ctx): void
    {
        if (SearchConsole::due()) {
            SearchConsole::refresh(true);
        }
    }

    /** Outil get_search_performance du connecteur MCP : la vue d'ensemble en cache, ou les requêtes d'une page précise. */
    public function mcpPerformance(array $args, array $user, array $ctx): array
    {
        $page = trim((string) ($args['page'] ?? ''));
        return $page === '' ? SearchConsole::overview() : SearchConsole::pageReport($page);
    }
};
