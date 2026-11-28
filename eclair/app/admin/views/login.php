<?php
// SPDX-License-Identifier: AGPL-3.0-only
// Copyright (c) 2026 Thierry Gustin
defined('ECLAIR') || exit;

use Eclair\Icons;
use Eclair\Security;
use Eclair\Settings;
?>
<form class="auth-card" method="post" action="<?= e(admin_url('login')) ?>" novalidate>
  <a class="logo" href="<?= e(path_to('/')) ?>"><span class="logo-mark"><?= Icons::bolt() ?></span><span><b>Éclair</b><small><?= e(Settings::get('name')) ?></small></span></a>
  <h1><?= e(t('Bon retour')) ?></h1>
  <p class="sub"><?= e(t('Connecte-toi pour gérer ton site.')) ?></p>
  <?php if ($v['bye']): ?><div class="notice ok" role="status"><span><?= Icons::svg('circle-check') ?></span><p><?= e(t('À bientôt ! Tu es bien déconnecté.')) ?></p></div><?php endif ?>
  <?php if ($v['error'] !== ''): ?><div class="notice bad" role="alert"><span><?= Icons::svg('alert') ?></span><p><?= e($v['error']) ?></p></div><?php endif ?>
  <?= Security::formField() ?>
  <input type="hidden" name="next" value="<?= e($v['next']) ?>">
  <label class="field"><span class="label"><?= e(t('E-mail')) ?></span>
    <input type="email" name="email" value="<?= e($v['email']) ?>" autocomplete="username" required autofocus></label>
  <label class="field"><span class="label"><?= e(t('Mot de passe')) ?></span>
    <span class="password"><input type="password" name="password" autocomplete="current-password" required><button type="button" data-reveal><?= e(t('Afficher')) ?></button></span></label>
  <button class="btn btn-primary btn-lg btn-block" type="submit"><?= e(t('Se connecter')) ?></button>
  <?php if (!empty($v['passkey'])): // au moins un compte a une clé d'accès, et elles peuvent servir à cette adresse ?>
    <button class="btn btn-lg btn-block" type="button" data-passkey="<?= e(admin_url('login/passkey')) ?>" data-unsupported="<?= e(t('Ce navigateur ne gère pas les clés d’accès.')) ?>" data-failed="<?= e(t('La clé d’accès n’a pas pu être utilisée : opération annulée, ou refusée par l’appareil.')) ?>"><?= Icons::svg('key') ?><?= e(t('Se connecter avec une clé d’accès')) ?></button>
    <script src="<?= e(asset('admin/passkey.js')) ?>" defer></script>
  <?php endif ?>
  <p class="small muted center"><?= e(t('Mot de passe oublié ? Un administrateur peut le réinitialiser depuis « Utilisateurs ».')) ?></p>
</form>
