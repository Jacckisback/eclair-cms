<?php
// SPDX-License-Identifier: AGPL-3.0-only
// Copyright (c) 2026 Thierry Gustin
/**
 * Google Search Console : vue de la fonction « search-console ». Variables : s (état, sans aucun secret), report (rapport en
 * cache ou null), admin (droit Réglages : connexion visible), css (feuille de style de la fonction).
 */
defined('ECLAIR') || exit;

use Eclair\Icons;
use Eclair\Security;
use EclairExt\SearchConsole\SearchConsole as Gsc;

$s = $v['s'];
$r = $v['report'];
$lang = \Eclair\I18n::lang();
$day = static fn (string $d): string => fmt_date((int) strtotime($d . ' 12:00:00'), $lang);
$to = static fn (string $path): string => e(admin_url('x/search-console/' . $path));
$has = is_array($r) && empty($r['empty']) && is_array($r['now'] ?? null);
// Évolution d'un chiffre : flèche, valeur, et ton (une position qui baisse est une bonne nouvelle).
$trend = static function (?float $delta, string $text, bool $lowerIsBetter = false): string {
    if ($delta === null) {
        return '';
    }
    $flat = abs($delta) < 0.05;
    $up = $delta > 0;
    $good = $lowerIsBetter ? !$up : $up;
    return '<span class="badge' . ($flat ? '' : ($good ? ' ok' : ' warn')) . '" title="' . e($flat ? t('Stable') : ($good ? t('Mieux qu’avant') : t('Moins bien qu’avant'))) . '">'
        . ($flat ? '=' : ($lowerIsBetter === $up ? '↓' : '↑')) . ' ' . e($text) . '</span>';
};
// Page d'un tableau : son chemin (lien vers la page publique) et, si c'est un contenu du site, le lien vers l'éditeur.
$page = static function (string $url): string {
    $path = Gsc::path($url);
    $entry = $path !== null ? \Eclair\Content::findByPath($path) : null;
    // Lien seulement vers une adresse http(s) : jamais un autre schéma (javascript:…) venu de l'API.
    return (preg_match('~^https?://~i', $url) ? '<a class="gsc-path" href="' . e($url) . '" target="_blank" rel="noopener">' . e($path ?? $url) . '</a>' : e($url))
        . ($entry ? ' <a class="gsc-edit" href="' . e(admin_url('edit/' . $entry['id'])) . '">' . e(t('Modifier')) . '</a>' : '');
};
// Chiffres d'une ligne ; « data-label » : nom de la colonne, affiché sous le texte sur téléphone (les en-têtes y sont masqués).
$cell = static fn (string $label, string $value, string $class = ''): string => '<td class="right num' . $class . '" data-label="' . e($label) . '">' . e($value) . '</td>';
$figures = static fn (array $row, bool $reach = false): string
    => ($reach ? $cell(t('Impressions'), Gsc::num($row['impressions'])) . $cell(t('Clics'), Gsc::num($row['clicks']))
        : $cell(t('Clics'), Gsc::num($row['clicks'])) . $cell(t('Impressions'), Gsc::num($row['impressions'])) . $cell('CTR', t('{n} %', ['n' => Gsc::num($row['ctr'] * 100, 1)]), ' gsc-opt'))
    . $cell(t('Position'), Gsc::num($row['position'], 1));
// Les 5 étapes de la mise en place : affichées avant la connexion, et repliées ensuite (les consignes y renvoient).
ob_start();
?>
<ol class="gsc-steps">
  <li><?= e(t('Dans la console Google Cloud, crée un projet (par exemple « Mon site »), puis active pour lui l’API « Google Search Console API ».')) ?>
    <a href="https://console.cloud.google.com/projectcreate" target="_blank" rel="noopener"><?= e(t('Créer un projet')) ?><?= Icons::svg('external') ?></a>
    <a href="https://console.cloud.google.com/apis/library/searchconsole.googleapis.com" target="_blank" rel="noopener"><?= e(t('Activer l’API')) ?><?= Icons::svg('external') ?></a></li>
  <li><?= e(t('Sur la page « Service accounts », clique sur « Create service account », donne-lui un nom (par exemple « eclair »), puis termine : aucun rôle n’est à choisir.')) ?>
    <a href="https://console.cloud.google.com/iam-admin/serviceaccounts" target="_blank" rel="noopener"><?= e(t('Ouvrir')) ?><?= Icons::svg('external') ?></a></li>
  <li><?= e(t('Clique sur l’adresse e-mail du compte de service créé, puis onglet « Keys », « Add key », « Create new key », « JSON » : un fichier .json se télécharge. Garde-le pour toi.')) ?></li>
  <li><?= e(t('Dans la Search Console, ouvre ta propriété (tu dois en être propriétaire), puis Paramètres, « Utilisateurs et autorisations », « Ajouter un utilisateur » : colle l’adresse e-mail du compte de service (elle finit par gserviceaccount.com) et choisis l’autorisation la plus limitée, la lecture suffit.')) ?>
    <a href="https://search.google.com/search-console" target="_blank" rel="noopener"><?= e(t('Ouvrir')) ?><?= Icons::svg('external') ?></a></li>
  <li><?= e(t('Ouvre le fichier .json avec un éditeur de texte (Bloc-notes, TextEdit), copie tout son contenu, colle-le ci-dessous, puis clique sur « Connecter ».')) ?></li>
</ol>
<p class="hint"><?= e(t('Si Google refuse de créer la clé à l’étape 3, c’est que l’organisation Google Cloud de ton compte l’interdit (règle « iam.disableServiceAccountKeyCreation », active d’office pour les organisations créées depuis mai 2024) : demande à son administrateur de la lever pour ce projet, ou crée le projet avec un compte Google personnel.')) ?></p>
<?php $guide = (string) ob_get_clean(); ?>
<?php if ($v['css'] !== ''): ?><link rel="stylesheet" href="<?= e($v['css']) ?>"><?php endif ?>
<div class="page gsc">
  <div class="topbar">
    <div><h1>Google Search Console</h1><p><?= e(t('Ce que les gens cherchent dans Google quand ton site s’affiche, et à quelle place.')) ?></p></div>
    <?php if ($s['connected']): ?>
      <form method="post" action="<?= $to('refresh') ?>"><?= Security::csrfField() ?>
        <button class="btn" type="submit"<?= $s['next'] ? ' disabled title="' . e(t('Les chiffres ont déjà été actualisés il y a moins de 12 heures.')) . '"' : '' ?> data-busy="<?= e(t('Actualisation…')) ?>"><?= Icons::svg('refresh') ?><?= e(t('Actualiser')) ?></button></form>
    <?php endif ?>
  </div>

  <?php if ($s['ready'] !== ''): ?>
    <div class="notice bad"><span><?= Icons::svg('alert') ?></span><p><?= e($s['ready']) ?></p></div>
  <?php endif ?>
  <?php if ($s['error'] !== ''): ?>
    <div class="notice warn"><span><?= Icons::svg('alert') ?></span><p><?= e($v['admin'] ? $s['error'] : t('Google n’a pas donné les derniers chiffres : une personne qui a accès aux Réglages en trouvera la raison sur cette page.')) ?></p></div>
  <?php endif ?>

  <?php if (!$s['connected']): ?>
    <?php if (!$v['admin']): ?>
      <div class="card empty-state"><span class="ico"><?= Icons::svg('chart') ?></span>
        <p><?= e(t('Search Console n’est pas encore connectée à ce site : une personne qui a accès aux Réglages peut le faire depuis cette page.')) ?></p></div>
    <?php else: ?>
      <section class="card" aria-labelledby="gsc-connect">
        <h2 id="gsc-connect"><?= e(t('Connecter ta Search Console')) ?></h2>
        <p class="small muted"><?= e(t('Éclair lit tes chiffres avec un « compte de service » : un accès technique que tu crées chez Google, gratuit, et que tu autorises à lire ta propriété. Compte une dizaine de minutes, une seule fois.')) ?></p>
        <?= $guide ?>
        <form method="post" action="<?= $to('connect') ?>"><?= Security::csrfField() ?>
          <label class="field"><span class="label"><?= e(t('Contenu du fichier JSON de la clé')) ?></span>
            <textarea class="code" name="key" rows="6" required autocomplete="off" spellcheck="false" placeholder="{ &quot;type&quot;: &quot;service_account&quot;, … }"<?= $s['ready'] !== '' ? ' disabled' : '' ?>></textarea>
            <span class="hint"><?= e(t('La clé reste sur ton serveur, hors des sauvegardes, et n’est plus jamais affichée.')) ?></span></label>
          <label class="field"><span class="label"><?= e(t('Propriété Search Console')) ?></span>
            <input type="text" name="property" value="<?= e($s['property'] !== '' ? $s['property'] : $s['default']) ?>" maxlength="300" autocomplete="off" spellcheck="false">
            <span class="hint"><?= e(t('Telle qu’elle est écrite dans la Search Console : « https://www.exemple.fr/ » (préfixe d’URL, avec la barre finale) ou « sc-domain:exemple.fr » (domaine).')) ?></span></label>
          <?= \Eclair\Admin::partial('partials/confirm', []) ?>
          <button class="btn btn-primary" type="submit"<?= $s['ready'] !== '' ? ' disabled' : '' ?>><?= Icons::svg('link') ?><?= e(t('Connecter')) ?></button>
        </form>
      </section>
    <?php endif ?>
  <?php else: ?>

    <?php if (!$has): ?>
      <div class="card empty-state"><span class="ico"><?= Icons::svg('chart') ?></span>
        <p><?= e($r === null ? t('Pas encore de chiffres : clique sur « Actualiser » pour les demander à Google.')
            : t('Google n’a aucun chiffre pour cette propriété sur les deux derniers mois. C’est courant pour un site ou une propriété récents : reviens dans quelques jours.')) ?></p></div>
    <?php else: ?>
      <?php
      $now = $r['now'];
      $old = is_array($r['before'] ?? null) ? $r['before'] : null;
      $c = Gsc::change($now, $old);
      $pct = static fn (?float $n): ?string => $n === null ? null : t('{n} %', ['n' => Gsc::num(abs($n), abs($n) < 10 ? 1 : 0)]);
      $kpis = [
          [t('Clics'), Gsc::num($now['clicks']), $c ? $trend($c['clicks_percent'], (string) $pct($c['clicks_percent'])) : '', $old ? Gsc::num($old['clicks']) : '', t('Visites venues des résultats de Google.')],
          [t('Impressions'), Gsc::num($now['impressions']), $c ? $trend($c['impressions_percent'], (string) $pct($c['impressions_percent'])) : '', $old ? Gsc::num($old['impressions']) : '', t('Fois où une de tes pages s’est affichée dans les résultats.')],
          [t('Taux de clic (CTR)'), t('{n} %', ['n' => Gsc::num($now['ctr'] * 100, 1)]), $c ? $trend($c['ctr_points'], t('{n} pt', ['n' => Gsc::num(abs($c['ctr_points']), 1)])) : '',
              $old ? t('{n} %', ['n' => Gsc::num($old['ctr'] * 100, 1)]) : '', t('Part des affichages suivis d’un clic.')],
          [t('Position moyenne'), Gsc::num($now['position'], 1), $c ? $trend($c['position'], Gsc::num(abs($c['position']), 1), true) : '', $old ? Gsc::num($old['position'], 1) : '',
              t('1 = tout en haut des résultats : plus le chiffre est petit, plus tes pages sont haut.')],
      ];
      $peak = max(1, ...array_values((array) $r['days']));
      ?>
      <p class="small muted"><?= e(t('Du {a} au {b} : les {n} derniers jours dont Google a les chiffres, comparés aux {n} jours précédents.', ['a' => $day((string) $r['from']), 'b' => $day((string) $r['to']), 'n' => Gsc::DAYS])) ?>
        <?= e(t('Actualisé {when}.', ['when' => ago((int) $r['fetched'])])) ?></p>
      <div class="gsc-kpis">
        <?php foreach ($kpis as [$label, $value, $badge, $before, $hint]): ?>
          <section class="card gsc-kpi">
            <h2><?= e($label) ?></h2>
            <p class="gsc-num"><?= e($value) ?></p>
            <p class="gsc-trend"><?= $badge ?><?php if ($before !== ''): ?> <span class="small muted"><?= e(t('avant : {n}', ['n' => $before])) ?></span><?php endif ?></p>
            <p class="small muted"><?= e($hint) ?></p>
          </section>
        <?php endforeach ?>
      </div>

      <section class="card">
        <h2><?= e(t('Clics par jour')) ?></h2>
        <div class="gsc-days" role="img" aria-label="<?= e(t('Clics par jour')) ?>">
          <?php foreach ((array) $r['days'] as $date => $clicks): ?><i data-height="<?= round((int) $clicks / $peak * 100, 1) ?>" title="<?= e($day((string) $date) . ' · ' . Gsc::num((int) $clicks)) ?>"></i><?php endforeach ?>
        </div>
      </section>

      <section class="card">
        <h2><?= e(t('À portée de main')) ?></h2>
        <p class="small muted"><?= e(t('Requêtes pour lesquelles Google montre déjà une de tes pages entre la 5e et la 20e place : elle est vue, mais encore peu choisie. C’est souvent là qu’il est utile de regarder quoi améliorer (titre, réponse à la question, liens depuis tes autres pages). Un constat et des pistes, jamais une garantie de position.')) ?></p>
        <?php if (!$r['reach']): ?><p class="small"><?= e(t('Aucune requête dans cette zone sur la période.')) ?></p><?php else: ?>
        <table class="list gsc-table">
          <thead><tr><th><?= e(t('Requête et page')) ?></th><th class="right"><?= e(t('Impressions')) ?></th><th class="right"><?= e(t('Clics')) ?></th><th class="right"><?= e(t('Position')) ?></th></tr></thead>
          <tbody>
          <?php foreach ($r['reach'] as $row): ?>
            <tr><td><b><?= e($row['query']) ?></b><small><?= $page((string) $row['url']) ?></small></td><?= $figures($row, true) ?></tr>
          <?php endforeach ?>
          </tbody></table>
        <?php endif ?>
      </section>

      <section class="card">
        <h2><?= e(t('Requêtes principales')) ?></h2>
        <table class="list gsc-table">
          <thead><tr><th><?= e(t('Requête')) ?></th><th class="right"><?= e(t('Clics')) ?></th><th class="right"><?= e(t('Impressions')) ?></th><th class="right gsc-opt">CTR</th><th class="right"><?= e(t('Position')) ?></th></tr></thead>
          <tbody>
          <?php foreach ($r['queries'] as $row): ?>
            <tr><td><?= e($row['query']) ?></td><?= $figures($row) ?></tr>
          <?php endforeach ?>
          </tbody></table>
      </section>
      <section class="card">
        <h2><?= e(t('Pages principales')) ?></h2>
        <table class="list gsc-table">
          <thead><tr><th><?= e(t('Page')) ?></th><th class="right"><?= e(t('Clics')) ?></th><th class="right"><?= e(t('Impressions')) ?></th><th class="right gsc-opt">CTR</th><th class="right"><?= e(t('Position')) ?></th></tr></thead>
          <tbody>
          <?php foreach ($r['pages'] as $row): ?>
            <tr><td><?= $page((string) $row['url']) ?></td><?= $figures($row) ?></tr>
          <?php endforeach ?>
          </tbody></table>
      </section>
      <p class="small muted"><?= e(t('Chiffres fournis par Google pour la recherche Web. Google ne renvoie que les lignes principales : la somme des requêtes ou des pages peut être inférieure aux totaux.')) ?></p>
    <?php endif ?>
    <p class="small muted"><?= e(t('Les chiffres sont actualisés au plus une fois toutes les 12 heures : automatiquement si la tâche planifiée des fonctions est appelée chaque heure (page Fonctions), sinon avec le bouton « Actualiser ».')) ?></p>

    <?php if ($v['admin']): ?>
      <section class="card" aria-labelledby="gsc-link">
        <div class="card-head"><h2 id="gsc-link"><?= e(t('Connexion à Google')) ?></h2><span class="badge ok"><?= e(t('Connectée')) ?></span></div>
        <div class="field"><label class="label" for="gsc-account"><?= e(t('Compte de service (à ajouter comme utilisateur de la propriété dans la Search Console)')) ?></label>
          <span class="input-group"><input type="text" id="gsc-account" value="<?= e($s['email']) ?>" readonly><button class="btn" type="button" data-copy="<?= e($s['email']) ?>"><?= e(t('Copier')) ?></button></span>
          <span class="hint"><?= e(t('Clé {id} · connectée le {d}. La clé privée n’est jamais affichée.', ['id' => $s['key_id'], 'd' => fmt_date((int) $s['since'], $lang)])) ?></span></div>
        <form method="post" action="<?= $to('connect') ?>"><?= Security::csrfField() ?>
          <label class="field"><span class="label"><?= e(t('Propriété Search Console')) ?></span>
            <span class="input-group"><input type="text" name="property" value="<?= e($s['property']) ?>" maxlength="300" required autocomplete="off" spellcheck="false"><button class="btn" type="submit"><?= e(t('Enregistrer')) ?></button></span>
            <span class="hint"><?= e(t('Telle qu’elle est écrite dans la Search Console : « https://www.exemple.fr/ » (préfixe d’URL, avec la barre finale) ou « sc-domain:exemple.fr » (domaine).')) ?></span></label>
          <?= \Eclair\Admin::partial('partials/confirm', []) ?>
        </form>
        <div class="row">
          <form method="post" action="<?= $to('test') ?>"><?= Security::csrfField() ?>
            <button class="btn" type="submit" data-busy="<?= e(t('Essai en cours…')) ?>"><?= Icons::svg('check') ?><?= e(t('Tester la connexion')) ?></button></form>
        </div>
        <form method="post" action="<?= $to('disconnect') ?>" data-confirm="<?= e(t('Déconnecter la Search Console ? La clé et les chiffres gardés sur ce site seront effacés.')) ?>"><?= Security::csrfField() ?>
          <?= \Eclair\Admin::partial('partials/confirm', ['required' => false]) ?>
          <button class="btn btn-sm btn-ghost" type="submit"><?= Icons::svg('logout') ?><?= e(t('Déconnecter')) ?></button></form>
        <details class="gsc-more"><summary><?= e(t('Revoir les 5 étapes de la mise en place')) ?></summary><?= $guide ?></details>
      </section>
    <?php endif ?>
  <?php endif ?>
</div>
