<?php
// SPDX-License-Identifier: AGPL-3.0-only
// Copyright (c) 2026 Thierry Gustin
/** Liens internes : audit du site entier (voir SiteAudit). Chaque constat dit ce que c'est et quoi faire, en une phrase. */
defined('ECLAIR') || exit;

use Eclair\Icons;
use Eclair\Security;
use Eclair\Settings;

$a = $v['audit'];
$c = $a['counts'];
$siteLang = (string) Settings::get('lang');
$types = ['page' => t('Page'), 'post' => t('Article'), 'product' => t('Produit')];
$menuNames = ['main' => t('Menu principal (en-tête)'), 'footer' => t('Menu du pied de page')];
$reasons = [
    'not_found' => t('aucune page à cette adresse'),
    'draft' => t('mène à un brouillon'),
    'scheduled' => t('mène à un contenu programmé, pas encore en ligne'),
    'shop_closed' => t('mène à un produit alors que la boutique est fermée'),
];
/** Liens reçus et donnés d'un contenu. */
$links = static fn (array $it): string => '<span class="badge" title="' . e(t('Liens dans les textes : reçus d’autres contenus, donnés vers d’autres pages')) . '">'
    . e(t('{in} reçus · {out} donnés', ['in' => (int) $it['in'], 'out' => (int) $it['out']])) . '</span>';
/** Un contenu (ou un menu, ou une liste) : titre vers l'éditeur, adresse, puis le détail du constat. */
$row = static function (array $it, string $detail = '', bool $counts = true) use ($types, $menuNames, $siteLang, $links): string {
    if ($it['type'] === 'menu') {
        $head = '<a class="audit-title" href="' . e(admin_url('menus')) . '">' . e($menuNames[$it['menu']] ?? t('Menus')) . '</a>';
        $side = '';
    } elseif ($it['id'] === '') {
        $head = '<a class="audit-title" href="' . e(admin_url('menus')) . '">' . e($it['title']) . '</a><small>' . e($it['path']) . '</small>';
        $side = '';
    } else {
        $head = '<a class="audit-title" href="' . e(admin_url('edit/' . $it['id'])) . '">' . e($it['title']) . '</a><small>' . e($types[$it['type']] ?? t('Page')) . ' · ' . e($it['path'])
            . ($it['lang'] !== $siteLang ? ' · ' . e(strtoupper($it['lang'])) : '') . '</small>';
        $side = ($counts ? $links($it) : '') . '<a class="btn btn-sm btn-ghost btn-icon" href="' . e(path_to($it['path'])) . '" target="_blank" rel="noopener" title="' . e(t('Voir')) . '" aria-label="'
            . e(t('Voir')) . '">' . Icons::svg('eye') . '</a>';
    }
    return '<li><div class="audit-main">' . $head . $detail . '</div>' . ($side !== '' ? '<div class="audit-side">' . $side . '</div>' : '') . '</li>';
};
/** Liste de constats : les dix premiers, les suivants repliés, et la mention des éléments non détaillés au-delà du plafond. */
$list = static function (array $rows, int $total): string {
    $out = '<ul class="audit-list">' . implode('', array_slice($rows, 0, 10)) . '</ul>';
    if (count($rows) > 10) {
        $out .= '<details class="audit-more"><summary>' . e(t('Voir les {n} suivants', ['n' => count($rows) - 10])) . '</summary><ul class="audit-list">' . implode('', array_slice($rows, 10)) . '</ul></details>';
    }
    if ($total > count($rows)) {
        $out .= '<p class="small muted">' . e(t('Seuls les {n} premiers sont détaillés ici, sur {total}.', ['n' => count($rows), 'total' => $total])) . '</p>';
    }
    return $out;
};
$section = static function (string $id, string $title, int $count, string $text, string $body): string {
    return '<section class="card audit-card" id="' . e($id) . '" aria-labelledby="' . e($id) . '-title"><h2 id="' . e($id) . '-title">' . e($title) . '<span class="count-of">' . $count . '</span></h2>'
        . '<p class="small muted">' . e($text) . '</p>' . $body . '</section>';
};
$tiles = [
    ['broken', t('Liens cassés'), $c['broken_links'], 'bad'],
    ['orphans', t('Pages orphelines'), $c['orphans'], 'bad'],
    ['cannibalization', t('Expressions-clés en double'), $c['cannibalized'], 'warn'],
    ['unlinked', t('Jamais cités dans un texte'), $c['unlinked'], ''],
];
$fine = $c['broken_links'] + $c['orphans'] + $c['cannibalized'] === 0;
?>
<div class="page audit">
  <div class="topbar">
    <div><h1><?= e(t('Liens internes')) ?></h1><p><?= e(t('Éclair relit tous tes contenus en ligne et repère les pages que rien ne relie au reste du site, les liens qui ne mènent nulle part et les contenus qui visent la même expression-clé.')) ?></p></div>
    <form method="post" action="<?= e(admin_url('audit')) ?>"><?= Security::csrfField() ?>
      <button class="btn" type="submit"><?= Icons::svg('refresh') ?><?= e(t('Refaire l’analyse')) ?></button></form>
  </div>

  <?php if ($a['limited']): ?>
    <div class="notice warn" data-audit-limited><span><?= Icons::svg('alert') ?></span><p><?= e(t('Analyse limitée aux {n} contenus les plus récents (ton site en compte {total} en ligne) : les liens écrits dans les plus anciens ne sont pas comptés.', ['n' => $a['analyzed'], 'total' => $a['total']])) ?></p></div>
  <?php endif ?>
  <?php if ($fine): ?>
    <div class="notice ok" data-audit-fine><span><?= Icons::svg('circle-check') ?></span><p><?= e(t('Rien à corriger : aucun lien cassé, aucune page orpheline, aucune expression-clé en double.')) ?></p></div>
  <?php endif ?>

  <nav class="audit-tiles" aria-label="<?= e(t('Liens internes')) ?>">
    <?php foreach ($tiles as [$id, $label, $n, $tone]): ?>
      <?php if ($n > 0): ?>
        <a class="audit-tile<?= $tone !== '' ? ' ' . $tone : '' ?>" href="#<?= e($id) ?>" data-audit-count="<?= e($id) ?>"><b><?= (int) $n ?></b><span><?= e($label) ?></span></a>
      <?php else: ?>
        <span class="audit-tile" data-audit-count="<?= e($id) ?>"><b>0</b><span><?= e($label) ?></span></span>
      <?php endif ?>
    <?php endforeach ?>
  </nav>
  <p class="small muted"><?= e(t('Dernière analyse : {when} · {n} contenus en ligne relus. Elle se refait toute seule quand ton site change.', ['when' => ago((int) $a['generated']), 'n' => $a['analyzed']])) ?></p>

  <?php if ($a['broken']): ?>
    <?php
    $rows = [];
    foreach ($a['broken'] as $it) {
        $detail = '<ul class="audit-links">';
        foreach ($it['links'] as $l) {
            $detail .= '<li><code>' . e($l['url']) . '</code> <span>' . e($reasons[$l['reason']] ?? $reasons['not_found']) . '</span>'
                . ($l['target'] !== '' ? ' <a href="' . e(admin_url('edit/' . $l['target'])) . '">' . e(t('Ouvrir ce contenu')) . '</a>' : '') . '</li>';
        }
        if ($it['count'] > count($it['links'])) {
            $detail .= '<li class="muted">' . e(t('et {n} autres liens cassés', ['n' => $it['count'] - count($it['links'])])) . '</li>';
        }
        $rows[] = $row($it, $detail . '</ul>', false);
    }
    echo $section('broken', t('Liens cassés'), $c['broken_links'], t('Un lien cassé mène à une adresse de ton site qui n’existe pas ou plus : le visiteur arrive sur une page d’erreur. Ouvre le contenu, puis corrige le lien ou retire-le.'), $list($rows, $c['broken']));
    ?>
  <?php endif ?>

  <?php if ($a['orphans']): ?>
    <?php
    $rows = [];
    foreach ($a['orphans'] as $it) {
        $detail = $it['id'] === '' ? '<p class="small">' . e(t('Liste de {n} contenus : aucun menu ni aucune page n’y mène. Ajoute-la à un menu.', ['n' => (int) ($it['count'] ?? 0)])) . '</p>'
            : ($it['in'] > 0 ? '<p class="small">' . e(t('Citée seulement par des pages elles-mêmes orphelines.')) . '</p>' : '');
        $rows[] = $row($it, $detail);
    }
    echo $section('orphans', t('Pages orphelines'), $c['orphans'], t('Une page orpheline est en ligne, mais on ne peut pas y arriver en partant de l’accueil ou d’un menu : ni tes visiteurs ni Google ne la trouvent en naviguant. Ajoute un lien vers elle dans un contenu proche du sujet, ou place-la dans un menu.'), $list($rows, $c['orphans']));
    ?>
  <?php endif ?>

  <?php if ($a['cannibalization']): ?>
    <?php
    $rows = [];
    foreach ($a['cannibalization'] as $g) {
        $detail = '<ul class="audit-links">';
        foreach ($g['items'] as $it) {
            $detail .= '<li><a href="' . e(admin_url('edit/' . $it['id'])) . '">' . e($it['title']) . '</a> <span>' . e($it['path']) . '</span> ' . $links($it) . '</li>';
        }
        $rows[] = '<li><div class="audit-main"><b class="audit-title">« ' . e($g['keyword']) . ' »</b><small>' . e(t('{n} contenus visent cette expression', ['n' => (int) $g['count']]))
            . ($g['lang'] !== $siteLang ? ' · ' . e(strtoupper($g['lang'])) : '') . '</small>' . $detail . '</ul></div></li>';
    }
    echo $section('cannibalization', t('Expressions-clés en double'), $c['cannibalized'], t('Plusieurs contenus de la même langue visent la même expression-clé : ils se font concurrence dans Google au lieu de s’entraider. Garde une page principale et donne aux autres une expression plus précise, ou réunis-les.'), $list($rows, $c['cannibalized']));
    ?>
  <?php endif ?>

  <?php if ($a['unlinked']): ?>
    <?= $section('unlinked', t('Jamais cités dans un texte'), $c['unlinked'], t('Ces contenus sont en ligne et le site y mène tout seul (liste du blog, catégorie, boutique), mais aucun texte ni aucun menu ne les cite. Un lien depuis un contenu proche du sujet les aide à remonter dans Google.'),
        $list(array_map(static fn (array $it): string => $row($it), $a['unlinked']), $c['unlinked'])) ?>
  <?php endif ?>

  <?php foreach ([
      ['no_keyword', t('Contenus sans expression-clé'), t('Sans expression-clé, Éclair ne peut ni guider l’écriture d’un contenu ni repérer les doublons. Ouvre le contenu, onglet SEO, et indique l’expression que tu vises.')],
      ['no_outgoing', t('Contenus sans lien vers une autre page'), t('Ces articles et longues pages ne citent aucune autre page du site : le lecteur n’a nulle part où continuer. Ajoute un ou deux liens vers des contenus proches.')],
  ] as [$key, $title, $text]): ?>
    <?php if ($a[$key]): ?>
    <details class="card audit-card audit-fold" id="<?= e($key) ?>">
      <summary><?= e($title) ?><span class="count-of"><?= (int) $c[$key] ?></span></summary>
      <p class="small muted"><?= e($text) ?></p>
      <?= $list(array_map(static fn (array $it): string => $row($it), $a[$key]), $c[$key]) ?>
    </details>
    <?php endif ?>
  <?php endforeach ?>

  <?php if ($a['contents']): ?>
    <?php
    // Les contenus les moins cités d'abord (à nombre égal, ceux qui citent le moins) : les premiers à relier.
    $least = $a['contents'];
    usort($least, static fn (array $x, array $y): int => $x['in'] <=> $y['in'] ?: $x['out'] <=> $y['out']);
    $least = array_slice($least, 0, 50);
    ?>
    <details class="card audit-card audit-fold" id="contents">
      <summary><?= e(t('Liens reçus et donnés par contenu')) ?><span class="count-of"><?= count($a['contents']) ?></span></summary>
      <p class="small muted"><?= e(t('Les contenus les moins cités d’abord. « Reçus » : nombre d’autres contenus dont le texte mène à celui-ci ; « donnés » : nombre d’autres pages du site que son texte cite.')) ?></p>
      <table class="list audit-table">
        <thead><tr><th><?= e(t('Titre')) ?></th><th class="right"><?= e(t('Reçus')) ?></th><th class="right"><?= e(t('Donnés')) ?></th></tr></thead>
        <tbody>
        <?php foreach ($least as $it): ?>
          <tr><td class="title-cell"><a href="<?= e(admin_url('edit/' . $it['id'])) ?>"><?= e($it['title']) ?></a><small><?= e($types[$it['type']] ?? t('Page')) ?> · <?= e($it['path']) ?></small></td>
            <td class="right"><?= (int) $it['in'] ?></td><td class="right"><?= (int) $it['out'] ?></td></tr>
        <?php endforeach ?>
        </tbody>
      </table>
      <?php if (count($a['contents']) > count($least)): ?>
        <p class="small muted"><?= e(t('Seuls les {n} premiers sont détaillés ici, sur {total}.', ['n' => count($least), 'total' => count($a['contents'])])) ?></p>
      <?php endif ?>
    </details>
  <?php endif ?>
</div>
