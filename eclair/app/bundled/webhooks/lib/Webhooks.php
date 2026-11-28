<?php
// SPDX-License-Identifier: AGPL-3.0-only
// Copyright (c) 2026 Thierry Gustin
declare(strict_types=1);

namespace EclairExt\Webhooks;

use Eclair\Content;
use Eclair\Net;
use Eclair\RateLimit;
use Eclair\Settings;
use Eclair\Store;

defined('ECLAIR') || exit;

/**
 * Envoi d'un événement à l'adresse réglée : un POST JSON signé (HMAC-SHA256 du corps avec la clé de la fonction), vers un
 * hôte public en https seulement (Net::pin : jamais le serveur lui-même ni un réseau privé), sans suivre de redirection,
 * 5 secondes au plus. Un seul essai : un échec est noté dans le journal de la fonction, visible sur sa page.
 */
final class Webhooks
{
    /** Envois par heure au plus : une boucle (un script qui modifie le site à chaque webhook) s'arrête d'elle-même. */
    private const MAX_HOURLY = 120;
    private const KEEP = 30;
    /** Contenus programmés gardés en attente au plus. */
    private const MAX_PENDING = 200;

    /** Événement du noyau → envoi, selon les familles cochées. Un contenu programmé attend son heure (voir due). */
    public static function on(string $event, array $data, array $ctx): void
    {
        $content = str_starts_with($event, 'content.');
        if (trim((string) $ctx['settings']['url']) === '' || !$ctx['settings'][$content ? 'content' : 'messages']) {
            return;
        }
        if ($event === 'content.scheduled') {
            Store::locked(static function () use ($data, $ctx): void {
                Store::forget();
                $pending = Store::read($ctx['data'] . '/pending', []);
                $pending = (is_array($pending) ? $pending : []) + [(string) $data['id'] => (int) strtotime((string) $data['date'])];
                Store::write($ctx['data'] . '/pending', array_slice($pending, -self::MAX_PENDING, null, true));
            });
            return;
        }
        self::send($event, $data, $ctx);
    }

    /** Contenus programmés arrivés en ligne depuis le dernier passage : annoncés comme publiés (s'ils le sont toujours). */
    public static function due(array $ctx): void
    {
        if (!Store::exists($ctx['data'] . '/pending')) {
            return;
        }
        $ready = Store::locked(static function () use ($ctx): array {
            Store::forget();
            $pending = Store::read($ctx['data'] . '/pending', []);
            $pending = is_array($pending) ? $pending : [];
            $ready = array_keys(array_filter($pending, static fn (mixed $at): bool => (int) $at <= time()));
            $left = array_diff_key($pending, array_flip($ready));
            $left ? Store::write($ctx['data'] . '/pending', $left) : Store::delete($ctx['data'] . '/pending');
            return $ready;
        });
        $index = $ready ? Content::index() : [];
        foreach ($ready as $id) {
            $entry = $index[$id] ?? null;
            if ($entry && Content::visible($entry) && trim((string) $ctx['settings']['url']) !== '' && $ctx['settings']['content']) {
                self::send('content.published', Content::eventData($entry), $ctx);
            }
        }
    }

    /** L'adresse réglée peut-elle recevoir des envois ? « » : oui ; sinon la raison, pour la page de la fonction. */
    public static function usable(string $url): string
    {
        if (trim($url) === '') {
            return t('Aucune adresse réglée : rien n’est envoyé.');
        }
        if (!function_exists('curl_init')) {
            return t('L’extension cURL de PHP est nécessaire pour envoyer des webhooks : demande à ton hébergeur de l’activer.');
        }
        return self::pin($url) === null ? t('Adresse refusée : il faut une adresse https:// publique (jamais ce serveur ni un réseau privé).') : '';
    }

    private static function pin(string $url): ?array
    {
        return Net::pin($url, defined('ECLAIR_WEBHOOK_HOSTS') ? (array) constant('ECLAIR_WEBHOOK_HOSTS') : []);
    }

    /** Envoie un événement. Renvoie ['ok' => bool, 'status' => code HTTP, 'error' => raison de l'échec]. */
    public static function send(string $event, array $data, array $ctx): array
    {
        $url = trim((string) $ctx['settings']['url']);
        $why = self::usable($url);
        if ($why === '' && !RateLimit::attempt('webhooks', self::MAX_HOURLY, 3600, 0)) {
            $why = t('Plus de {n} envois en une heure : les suivants sont suspendus jusqu’à l’heure prochaine.', ['n' => self::MAX_HOURLY]);
        }
        $status = 0;
        if ($why === '') {
            $body = (string) json_encode(['event' => $event, 'site' => rtrim((string) Settings::get('url'), '/'), 'sent' => date('c'), 'data' => $data],
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $body,
                CURLOPT_HTTPHEADER => ['Content-Type: application/json; charset=utf-8', 'X-Eclair-Event: ' . $event, 'X-Eclair-Delivery: ' . bin2hex(random_bytes(8)),
                    'X-Eclair-Signature: sha256=' . hash_hmac('sha256', $body, self::secret($ctx))],
                CURLOPT_USERAGENT => 'Eclair-Webhooks/' . (defined('ECLAIR_VERSION') ? ECLAIR_VERSION : ''),
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_TIMEOUT => 5,
                // La réponse du destinataire n'est ni gardée ni lue : seul son code compte.
                CURLOPT_WRITEFUNCTION => static fn ($ch, string $chunk): int => strlen($chunk),
            ] + (array) self::pin($url));
            curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $why = $status >= 200 && $status < 300 ? '' : ($status > 0 ? t('le destinataire a répondu {code}.', ['code' => $status])
                : t('pas de réponse du destinataire (adresse injoignable ou délai de 5 secondes dépassé).'));
        }
        $entry = ['t' => time(), 'event' => $event, 'label' => mb_substr((string) ($data['title'] ?? $data['name'] ?? ''), 0, 80), 'ok' => $why === '', 'status' => $status, 'error' => $why];
        Store::locked(static function () use ($entry, $ctx): void {
            Store::forget();
            $log = Store::read($ctx['data'] . '/log', []);
            $log = is_array($log) ? array_values($log) : [];
            $log[] = $entry;
            Store::write($ctx['data'] . '/log', array_slice($log, -self::KEEP));
        });
        return ['ok' => $why === '', 'status' => $status, 'error' => $why];
    }

    /** Derniers envois, les plus récents d'abord. */
    public static function log(array $ctx): array
    {
        $log = Store::read($ctx['data'] . '/log', []);
        return array_reverse(is_array($log) ? $log : []);
    }

    /**
     * Clé de signature de la fonction (64 caractères), créée au premier besoin : rangée avec les secrets de la fonction,
     * donc jamais dans une sauvegarde. Le destinataire s'en sert pour vérifier que l'envoi vient bien de ce site.
     */
    public static function secret(array $ctx, bool $renew = false): string
    {
        $name = $ctx['data'] . '/secrets';
        $s = $renew ? null : Store::read($name);
        if (!is_array($s) || !preg_match('/^[a-f0-9]{64}$/', (string) ($s['key'] ?? ''))) {
            $s = ['key' => bin2hex(random_bytes(32)), 'created' => time()];
            Store::write($name, $s);
        }
        return (string) $s['key'];
    }
}
