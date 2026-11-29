<?php
// SPDX-License-Identifier: AGPL-3.0-only
// Copyright (c) 2026 Thierry Gustin
/** Visites : vue de la fonction « visits » (arrivées notées par index.php, voir lib/Visits.php). */
declare(strict_types=1);

defined('ECLAIR') || exit;

use Eclair\I18n;
use Eclair\Icons;

$r = $v['report'];
$total = (int) $r['total'];
// Familles de sources : nom affiché, et ce qu'elles contiennent (des noms de services, les mêmes dans toutes les langues).
$families = [
    'ai' => [t('Assistants IA'), 'ChatGPT, Perplexity, Claude, Gemini, Copilot…'],
    'search' => [t('Moteurs de recherche'), 'Google, Bing, DuckDuckGo, Qwant, Ecosia…'],
    'social' => [t('Réseaux sociaux'), 'Facebook, Instagram, LinkedIn, YouTube, X…'],
    'other' => [t('Autres sites'), t('Sites qui font un lien vers toi, et liens marqués par utm_source (lettre d’information, campagne).')],
    'direct' => [t('Accès direct ou source inconnue'), t('Adresse saisie, favori, application ou lien qui ne dit pas d’où il vient. Contient aussi des robots qui ne se déclarent pas et se présentent comme un navigateur : ce chiffre est un maximum.')],
];
// Part d'un nombre dans le total, en pourcentage entier ; « < 1 » plutôt qu'un zéro trompeur.
$share = static function (int $n) use ($total): string {
    $pct = $total > 0 ? (int) round($n / $total * 100) : 0;
    return t('{n} %', ['n' => $n > 0 && $pct === 0 ? '< 1' : $pct]);
};
// Barres : une par jour ; au-delà de 45 jours, une par semaine comptée depuis aujourd'hui (90 barres ne tiennent pas sur un téléphone).
$weekly = count($r['by_day']) > 45;
$bars = [];
$left = count($r['by_day']);
foreach ($r['by_day'] as $day => $c) {
    $key = $weekly ? 'w' . intdiv(--$left, 7) : $day;
    $bars[$key] ??= ['from' => $day, 'to' => $day, 'count' => 0, 'ai' => 0];
    $bars[$key]['to'] = $day;
    $bars[$key]['count'] += $c['count'];
    $bars[$key]['ai'] += $c['ai'];
}
$max = max([1, ...array_column($bars, 'count')]);
$date = static fn (string $day): string => fmt_date((int) strtotime($day . ' UTC'), I18n::lang());
$chart = $weekly ? t('Arrivées par semaine') : t('Arrivées par jour');
// Texte long sans espace (adresse, domaine) : une coupure possible tous les 20 caractères, pour rester lisible sur téléphone.
$cut = static fn (string $text): string => implode('<wbr>', array_map('e', mb_str_split($text, 20)));
$pages = static function (array $rows) use ($cut): string {
    $html = '';
    foreach (array_slice($rows, 0, 15) as $p) {
        $html .= '<li><a href="' . e(path_to($p['path'])) . '" target="_blank" rel="noopener"><span>' . $cut($p['path']) . '</span><b>' . (int) $p['count'] . '</b></a></li>';
    }
    return '<ul class="kv">' . $html . '</ul>';
};
?>
<div class="page">
  <div class="topbar">
    <div><h1><?= e(t('Visites')) ?></h1><p><?= e(t('D’où viennent tes visiteurs, et combien arrivent depuis un assistant IA.')) ?></p></div>
    <nav class="filters" aria-label="<?= e(t('Période')) ?>">
      <?php foreach ([7, 30, 90] as $d): ?>
        <a href="<?= e(admin_url('x/visits?days=' . $d)) ?>"<?= $d === $v['days'] ? ' aria-current="page"' : '' ?>><?= e(t('{n} jours', ['n' => $d])) ?></a>
      <?php endforeach ?>
    </nav>
  </div>

  <?php if (!$total): ?>
    <div class="card empty-state"><span class="ico"><?= Icons::svg('chart') ?></span>
      <p><?= e(t('Aucune arrivée notée sur cette période. Le compte commence quand la fonction est activée : chaque personne qui ouvre une page du site en venant d’ailleurs y ajoute une arrivée.')) ?></p></div>
  <?php else: ?>
    <?php if ($r['capped']): ?>
      <div class="notice warn"><span><?= Icons::svg('alert') ?></span><p><?= e(t('Jours de cette période où le journal a atteint son plafond : {n}. Ces jours-là, les arrivées suivantes n’ont pas été notées.', ['n' => count($r['capped'])])) ?></p></div>
    <?php endif ?>

    <div class="grid-2">
      <section class="card ai-kind" data-kind="train">
        <h2><span class="dot"></span><?= e(t('Arrivées sur le site')) ?></h2>
        <p class="ai-num num"><?= $total ?></p>
        <p class="small muted"><?= e(t('Une arrivée : une personne ouvre une page du site en venant d’un autre site, d’un assistant IA, d’un moteur de recherche, ou directement. Les pages qu’elle lit ensuite ne sont pas comptées ; si elle revient plus tard, c’est une nouvelle arrivée.')) ?></p>
      </section>
      <section class="card ai-kind" data-kind="user">
        <h2><span class="dot"></span><?= e(t('Depuis un assistant IA')) ?></h2>
        <p class="ai-num num"><?= (int) $r['families']['ai'] ?> <small class="muted"><?= e($share((int) $r['families']['ai'])) ?></small></p>
        <p class="small muted"><?= e(t('La personne a suivi un lien qu’un assistant (ChatGPT, Perplexity, Claude, Gemini, Copilot…) lui a donné dans sa réponse.')) ?></p>
      </section>
    </div>

    <section class="card">
      <h2><?= e(t('D’où viennent les arrivées')) ?></h2>
      <div class="gauges">
        <?php foreach ($families as $k => [$label, $hint]): $n = (int) $r['families'][$k]; ?>
          <div class="gauge"><span><?= e($label) ?><br><small class="muted"><?= e($hint) ?></small></span><b><?= $n ?><small><?= e($share($n)) ?></small></b>
            <meter min="0" max="<?= $total ?>" value="<?= $n ?>"><?= $n ?> / <?= $total ?></meter></div>
        <?php endforeach ?>
      </div>
    </section>

    <section class="card">
      <div class="card-head"><h2><?= e($chart) ?></h2>
        <span class="small"><span class="ai-tag" data-kind="user"><?= e($families['ai'][0]) ?></span> <span class="ai-tag" data-kind="train"><?= e(t('Autres sources')) ?></span></span></div>
      <div class="ai-days" role="img" aria-label="<?= e($chart) ?>">
        <?php foreach ($bars as $b): ?>
          <span class="ai-day" title="<?= e($date($b['from']) . ($b['to'] !== $b['from'] ? ' – ' . $date($b['to']) : '') . ' · ' . $b['count'] . ' · ' . $families['ai'][0] . ' ' . $b['ai']) ?>">
            <i data-kind="train" data-height="<?= round(($b['count'] - $b['ai']) / $max * 100, 1) ?>"></i><i data-kind="user" data-height="<?= round($b['ai'] / $max * 100, 1) ?>"></i>
          </span>
        <?php endforeach ?>
      </div>
    </section>

    <div class="grid-2">
      <section class="card">
        <h2><?= e(t('Par assistant IA')) ?></h2>
        <?php if (!$r['ai']['assistants']): ?>
          <p class="muted"><?= e(t('Aucune arrivée depuis un assistant IA sur cette période.')) ?></p>
        <?php else: ?>
          <ul class="kv">
            <?php foreach (array_slice($r['ai']['assistants'], 0, 15) as $a): ?>
              <li><span class="kv-row"><span><?= $cut($a['name']) ?></span><b><?= (int) $a['count'] ?></b></span></li>
            <?php endforeach ?>
          </ul>
        <?php endif ?>
      </section>
      <section class="card">
        <h2><?= e(t('Pages d’arrivée depuis les assistants IA')) ?></h2>
        <?php if (!$r['ai']['pages']): ?>
          <p class="muted"><?= e(t('Aucune arrivée depuis un assistant IA sur cette période.')) ?></p>
        <?php else: ?>
          <?= $pages($r['ai']['pages']) ?>
        <?php endif ?>
      </section>
    </div>

    <div class="grid-2">
      <section class="card">
        <h2><?= e(t('Pages d’arrivée les plus fréquentes')) ?></h2>
        <?= $pages($r['pages']) ?>
      </section>
      <section class="card">
        <h2><?= e(t('Sources les plus fréquentes')) ?></h2>
        <?php if (!$r['sources']): ?>
          <p class="muted"><?= e(t('Toutes les arrivées de cette période sont des accès directs ou de source inconnue.')) ?></p>
        <?php else: ?>
          <ul class="kv">
            <?php foreach (array_slice($r['sources'], 0, 15) as $s): ?>
              <li><span class="kv-row"><span><?= $cut($s['name']) ?> <span class="ai-tag" data-kind="<?= $s['family'] === 'ai' ? 'user' : 'train' ?>"><?= e($families[$s['family']][0] ?? $s['family']) ?></span></span><b><?= (int) $s['count'] ?></b></span></li>
            <?php endforeach ?>
          </ul>
        <?php endif ?>
      </section>
    </div>
  <?php endif ?>

  <p class="small muted"><?= e(t('Pour chaque arrivée, Éclair note le jour et l’heure (sans les minutes), l’adresse de la page ouverte et la source (le domaine du site d’origine, ou la valeur de utm_source du lien) ; il ne note ni adresse IP, ni navigateur, ni cookie, ni identifiant, ni l’adresse complète de la page d’origine.')) ?>
    <?= e(t('Ne sont pas comptés : la navigation d’une page à l’autre du site, les préchargements, les robots qui se déclarent et les personnes connectées à l’administration. La source est celle que le navigateur indique. Journal limité à 256 Ko par jour, effacé après 13 mois, absent des sauvegardes.')) ?></p>
</div>
