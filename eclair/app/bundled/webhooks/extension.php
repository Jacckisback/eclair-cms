<?php
// SPDX-License-Identifier: AGPL-3.0-only
// Copyright (c) 2026 Thierry Gustin
/**
 * Fonction « Webhooks », livrée avec Éclair : relaie les événements du noyau (contenus, messages) vers une adresse https
 * choisie par la personne, pour Make, Zapier, n8n ou un script. Rien n'est envoyé tant qu'aucune adresse n'est réglée.
 */
defined('ECLAIR') || exit;

require_once __DIR__ . '/lib/Webhooks.php';

use Eclair\Admin;
use EclairExt\Webhooks\Webhooks;

return new class {
    /** Événement du noyau (manifeste « events ») : envoyé si la personne a coché sa famille. */
    public function event(string $event, array $data, array $ctx): void
    {
        Webhooks::due($ctx);
        Webhooks::on($event, $data, $ctx);
    }

    /** Tâche planifiée : les contenus programmés dont l'heure est venue. */
    public function tick(array $ctx): void
    {
        Webhooks::due($ctx);
    }

    public function page(array $user, array $ctx): never
    {
        Webhooks::due($ctx);
        Admin::extensionPage('webhooks', __DIR__ . '/lib/page.php', ['url' => (string) $ctx['settings']['url'], 'usable' => Webhooks::usable((string) $ctx['settings']['url']),
            'secret' => Webhooks::secret($ctx), 'log' => Webhooks::log($ctx), 'curl' => function_exists('curl_init')], 'Webhooks');
    }

    /** Envoi d'essai (événement « ping »), pour vérifier l'adresse et la signature. */
    public function test(array $user, array $ctx): array
    {
        $r = Webhooks::send('ping', ['message' => 'Éclair', 'date' => date('c')], $ctx);
        return ['redirect' => '', 'message' => $r['ok'] ? t('Envoi d’essai reçu par ton adresse (réponse {code}).', ['code' => $r['status']])
            : t('L’envoi d’essai a échoué : {why}', ['why' => $r['error']])];
    }

    /** Nouvelle clé de signature : l'ancienne cesse aussitôt de valoir. */
    public function renew(array $user, array $ctx): array
    {
        Webhooks::secret($ctx, true);
        return ['redirect' => '', 'message' => t('Nouvelle clé de signature créée : mets-la à jour chez le destinataire.')];
    }
};
