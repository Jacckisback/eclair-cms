<?php
// SPDX-License-Identifier: AGPL-3.0-only
// Copyright (c) 2026 Thierry Gustin
/** Webhooks : adresse réglée, clé de signature, essai et derniers envois. Variables : url, usable, secret, log, curl. */
defined('ECLAIR') || exit;

use Eclair\Icons;
use Eclair\Security;

$events = ['content.published' => t('Contenu publié'), 'content.updated' => t('Contenu modifié'), 'content.unpublished' => t('Contenu retiré du site'),
    'content.deleted' => t('Contenu supprimé'), 'message.received' => t('Message reçu'), 'ping' => t('Essai')];
?>
<div class="page-narrow">
  <div class="topbar"><div><h1>Webhooks</h1><p><?= e(t('Préviens Make, Zapier, n8n ou ton propre script quand ton site change : partage sur les réseaux, lettre d’information, suivi des messages…')) ?></p></div>
    <a class="btn" href="<?= e(admin_url('x/webhooks/settings')) ?>"><?= Icons::svg('settings') ?><?= e(t('Régler l’adresse')) ?></a></div>

  <?php if ($v['usable'] !== ''): ?>
    <div class="notice <?= $v['url'] === '' ? '' : 'bad' ?>"><span><?= Icons::svg($v['url'] === '' ? 'info' : 'alert') ?></span><p><?= e($v['usable']) ?></p></div>
  <?php else: // l'adresse complète vaut un secret chez Make ou Zapier : seul son hôte est rappelé ici ?>
    <div class="notice"><span><?= Icons::svg('check') ?></span><p><?= e(t('Les envois partent vers {host}.', ['host' => (string) parse_url($v['url'], PHP_URL_HOST)])) ?></p></div>
  <?php endif ?>

  <section class="card">
    <h2><?= e(t('Comment ça marche')) ?></h2>
    <p><?= e(t('À chaque événement coché dans les réglages, Éclair envoie une requête POST en JSON à ton adresse, après avoir répondu au visiteur : ton site ne ralentit jamais. Un seul essai par événement, 5 secondes au plus ; les contenus importés en nombre ne déclenchent rien.')) ?></p>
    <p class="small muted"><?= e(t('Le corps contient « event », « site », « sent » et « data » (titre, adresse, résumé, image, langue, dates ; pour un message : nom, e-mail, texte et page). L’en-tête X-Eclair-Signature porte « sha256= » suivi du HMAC-SHA256 du corps avec la clé ci-dessous : vérifie-le pour être sûr que l’envoi vient de ton site.')) ?></p>
    <div class="field"><span class="label"><?= e(t('Clé de signature')) ?></span>
      <span class="input-group"><input type="text" value="<?= e($v['secret']) ?>" readonly aria-label="<?= e(t('Clé de signature')) ?>"><button class="btn" type="button" data-copy="<?= e($v['secret']) ?>"><?= e(t('Copier')) ?></button></span>
      <span class="hint"><?= e(t('Gardée sur ton serveur, hors des sauvegardes. Ne la publie nulle part.')) ?></span></div>
    <div class="row">
      <form method="post" action="<?= e(admin_url('x/webhooks/test')) ?>"><?= Security::csrfField() ?><button class="btn btn-primary" type="submit"<?= $v['usable'] !== '' ? ' disabled' : '' ?>><?= e(t('Envoyer un essai')) ?></button></form>
      <form method="post" action="<?= e(admin_url('x/webhooks/secret')) ?>" data-confirm="<?= e(t('Créer une nouvelle clé ? L’ancienne cessera aussitôt de valoir chez le destinataire.')) ?>"><?= Security::csrfField() ?><button class="btn" type="submit"><?= e(t('Nouvelle clé')) ?></button></form>
    </div>
  </section>

  <section class="card">
    <h2><?= e(t('Derniers envois')) ?></h2>
    <?php if (!$v['log']): ?><p class="muted small"><?= e(t('Aucun envoi pour l’instant.')) ?></p><?php endif ?>
    <ul class="mcp-list">
      <?php foreach ($v['log'] as $l): ?>
        <li><span><b><?= e($events[$l['event']] ?? $l['event']) ?></b><?= $l['label'] !== '' ? e(' : ' . $l['label']) : '' ?>
          <small class="muted"><?= e(ago((int) $l['t']) . ' · ' . ($l['ok'] ? t('reçu (réponse {code})', ['code' => (int) $l['status']]) : t('échec : {why}', ['why' => (string) $l['error']]))) ?></small></span>
          <span class="badge <?= $l['ok'] ? 'ok' : 'bad' ?>"><?= e($l['ok'] ? t('Envoyé') : t('Échec')) ?></span></li>
      <?php endforeach ?>
    </ul>
    <p class="hint"><?= e(t('Un article programmé est annoncé à son heure si la tâche planifiée des fonctions est appelée chaque heure (page Fonctions), sinon à la prochaine modification du site.')) ?></p>
  </section>
</div>
