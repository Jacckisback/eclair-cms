<?php
// SPDX-License-Identifier: AGPL-3.0-only
// Copyright (c) 2026 Thierry Gustin
declare(strict_types=1);

namespace Eclair;

defined('ECLAIR') || exit;

/**
 * Appels sortants vers une adresse que le site ne choisit pas lui-même (image renvoyée par un fournisseur d'IA, webhook
 * saisi dans un réglage) : jamais vers le serveur lui-même ni vers un réseau privé (SSRF).
 */
final class Net
{
    /**
     * Options cURL pour appeler cette adresse : https et hôte public, dont l'adresse IP vérifiée est imposée à cURL
     * (aucune seconde résolution DNS ne peut viser le serveur lui-même). Null si elle est refusée.
     * $trusted : adresses dont l'hôte est accepté tel quel (passerelle configurée dans eclair-config.php, tests).
     */
    public static function pin(string $url, array $trusted = []): ?array
    {
        $p = parse_url($url);
        $host = strtolower((string) ($p['host'] ?? ''));
        if ($host === '' || isset($p['user']) || isset($p['pass'])) {
            return null;
        }
        foreach ($trusted as $endpoint) {
            if (strtolower((string) parse_url((string) $endpoint, PHP_URL_HOST)) === $host) {
                return [];
            }
        }
        // Nom d'hôte ASCII seulement : cURL décode « %2e » et convertit les noms internationaux avant de résoudre,
        // et la résolution imposée ci-dessous ne s'appliquerait plus au nom réellement contacté.
        if (($p['scheme'] ?? '') !== 'https' || !preg_match('~^[a-z0-9.-]+$~', $host)) {
            return null;
        }
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
        foreach ($ips as $ip) {
            if (!self::publicIp($ip)) {
                return null;
            }
        }
        return $ips === [] ? null : [
            CURLOPT_RESOLVE => [$host . ':' . (int) ($p['port'] ?? 443) . ':' . $ips[0]],
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        ];
    }

    /**
     * Adresse IPv4 publique et joignable : ni privée ni réservée, ni partagée (CGNAT 100.64/10, dont des adresses de
     * métadonnées de nuages), ni de test, de documentation, de banc d'essai, de relais 6to4 ou de multidiffusion.
     */
    public static function publicIp(string $ip): bool
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }
        $n = (int) ip2long($ip);
        foreach (['0.0.0.0/8', '100.64.0.0/10', '192.0.0.0/24', '192.0.2.0/24', '192.88.99.0/24', '198.18.0.0/15', '198.51.100.0/24',
            '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4'] as $cidr) {
            [$net, $bits] = explode('/', $cidr);
            $mask = -1 << (32 - (int) $bits) & 0xFFFFFFFF;
            if (($n & $mask) === ((int) ip2long($net) & $mask)) {
                return false;
            }
        }
        return true;
    }
}
