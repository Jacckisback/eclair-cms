<?php
// SPDX-License-Identifier: AGPL-3.0-only
// Copyright (c) 2026 Thierry Gustin
/**
 * Fonction « Robots IA », livrée avec Éclair. Le journal reste tenu par index.php (chemin rapide, pages en cache comprises)
 * à partir des réglages que cette fonction fournit à cache/runtime.php ; sans elle, rien n'est noté. Journal dans data/ai/,
 * comme en 1.x (un retour à la 1.x le retrouve).
 */
defined('ECLAIR') || exit;

require_once __DIR__ . '/lib/AiVisits.php';

use Eclair\Admin;
use Eclair\Req;
use Eclair\Settings;
use EclairExt\AiVisits\AiVisits;

return new class {
    /** Page de l'administration : visites des 7, 30 ou 90 derniers jours. */
    public function page(array $user, array $ctx): never
    {
        $days = in_array((int) Req::query('days'), [7, 30, 90], true) ? (int) Req::query('days') : 30;
        $report = AiVisits::report($days);
        $v = ['days' => $days, 'report' => $report, 'unread' => $report['total'] ? AiVisits::unread($report) : [],
            'on' => (bool) Settings::get('geo.ai_log'), 'policy' => (string) Settings::get('geo.ai')];
        Admin::extensionPage('ai-visits', __DIR__ . '/lib/page.php', $v, t('Robots IA'));
    }

    /** Rapport des $days derniers jours (tableau de bord, planning éditorial). */
    public function report(int $days): array
    {
        return AiVisits::report($days);
    }

    /** Outil get_ai_visits du connecteur MCP : le même rapport que la page, réduit à l'essentiel pour le modèle. */
    public function mcpReport(array $args, array $user, array $ctx): array
    {
        if (!Settings::get('geo.ai_log')) {
            return ['error' => 'The log of AI crawlers is off: the person turns it on in Settings › AI & GEO.'];
        }
        $days = (int) $args['days'];
        $r = AiVisits::report($days);
        $pages = [];
        foreach (array_slice($r['pages'], 0, 25, true) as $path => $p) {
            $pages[] = ['path' => (string) $path, 'visits' => $p['count'], 'for_user_questions' => $p['user'], 'for_search' => $p['search'], 'for_training' => $p['train'], 'last' => date('Y-m-d', (int) $p['last'])];
        }
        $bots = [];
        foreach (array_slice($r['bots'], 0, 20, true) as $name => $b) {
            $bots[] = ['crawler' => (string) $name, 'visits' => $b['count'], 'purpose' => ['user' => 'answers a user question', 'search' => 'search index', 'train' => 'training'][$b['kind']] ?? (string) $b['kind'],
                'last' => date('Y-m-d', (int) $b['last'])];
        }
        return ['days' => $days, 'visits' => $r['total'], 'by_purpose' => ['user_questions' => $r['kinds']['user'], 'search_index' => $r['kinds']['search'], 'training' => $r['kinds']['train']],
            'crawlers' => $bots, 'most_read_pages' => $pages,
            'published_never_read' => $r['total'] ? array_values(AiVisits::unread($r, 20)) : [],
            'policy' => (string) Settings::get('geo.ai')];
    }

    /** Réglages du journal tenu par index.php (cache/runtime.php) : dossier et expression des robots connus. */
    public function runtime(): array
    {
        return ['ai' => AiVisits::dir(), 'ai_re' => AiVisits::pattern()];
    }
};
