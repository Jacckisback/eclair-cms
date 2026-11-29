<?php
// SPDX-License-Identifier: AGPL-3.0-only
// Copyright (c) 2026 Thierry Gustin
/**
 * Fonction « Visites », livrée avec Éclair : d'où viennent les visites, et combien viennent des assistants IA. Le journal
 * est tenu par index.php (pages servies par le cache comme pages générées) à partir des réglages que cette fonction fournit
 * à cache/runtime.php ; sans elle, rien n'est noté ni chargé. Journal dans data/ext/visits/, un fichier par jour.
 */
declare(strict_types=1);

defined('ECLAIR') || exit;

require_once __DIR__ . '/lib/Visits.php';

use Eclair\Admin;
use Eclair\Req;
use EclairExt\Visits\Visits;

return new class {
    /** Page de l'administration : arrivées des 7, 30 ou 90 derniers jours. */
    public function page(array $user, array $ctx): never
    {
        $days = in_array((int) Req::query('days'), [7, 30, 90], true) ? (int) Req::query('days') : 30;
        Admin::extensionPage('visits', __DIR__ . '/lib/page.php', ['days' => $days, 'report' => Visits::report($days)], t('Visites'));
    }

    /** Rapport des $days derniers jours, à la forme décrite par Visits::report() (écran, connecteur MCP). */
    public function report(int $days): array
    {
        return Visits::report($days);
    }

    /** Outil get_visits du connecteur MCP : le rapport de la page, sans le détail jour par jour, listes réduites à 20 lignes. */
    public function mcpReport(array $args, array $user, array $ctx): array
    {
        $r = Visits::report((int) $args['days']);
        return ['days' => $r['days'], 'from' => $r['from'], 'to' => $r['to'], 'arrivals' => $r['total'], 'by_family' => $r['families'],
            'ai_assistants' => array_slice($r['ai']['assistants'], 0, 20), 'landing_pages_from_ai' => array_slice($r['ai']['pages'], 0, 20),
            'sources' => array_slice($r['sources'], 0, 20), 'landing_pages' => array_slice($r['pages'], 0, 20)]
            + ($r['capped'] ? ['incomplete_days' => $r['capped']] : []);
    }

    /** Réglages du journal tenu par index.php (cache/runtime.php) : dossier du journal, agents à ne pas compter. */
    public function runtime(): array
    {
        return ['visits' => Visits::dir(), 'visits_re' => Visits::pattern()];
    }
};
