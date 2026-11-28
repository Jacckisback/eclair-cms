<?php
// SPDX-License-Identifier: AGPL-3.0-only
// Copyright (c) 2026 Thierry Gustin
/**
 * Faux Google (jeton d'un compte de service + Search Console, searchAnalytics.query) pour les tests de la fonction
 * « search-console » : aucun compte réel n'est utilisé.
 *   FAKE_GSC_DIR=/tmp/x php -S 127.0.0.1:9999 tests/fake-gsc.php
 *
 * Le jeton n'est remis que si le JWT est signé en RS256 par la clé attendue (public.pem) et porte les revendications que
 * la documentation de Google exige. Fichiers de FAKE_GSC_DIR, écrits par le test :
 *   public.pem  clé publique du compte de service ; config.json  {email, property, lag, queries, pages, both}
 *   drapeaux    revoked (clé supprimée), clock (horloge refusée), skew (en-tête Date décalé de 20 minutes),
 *               expired (jeton d'accès refusé une fois), forbidden, notfound, disabled, quota, down, huge, redirect, html
 * Journal : log.txt (une ligne par requête) ; raisons d'un JWT refusé : jwt.txt.
 */
declare(strict_types=1);

$dir = (string) getenv('FAKE_GSC_DIR');
$method = (string) $_SERVER['REQUEST_METHOD'];
$path = (string) parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH);
$raw = (string) file_get_contents('php://input');
$config = json_decode((string) @file_get_contents($dir . '/config.json'), true) ?: [];
$flag = static fn (string $name): bool => is_file($dir . '/' . $name);
$log = static function (string $line) use ($dir): void {
    file_put_contents($dir . '/log.txt', $line . "\n", FILE_APPEND | LOCK_EX);
};
$reply = static function (int $status, array $data, array $headers = []): never {
    foreach ($headers as $h) {
        header($h);
    }
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
};
// Fonction classique, pas fléchée : PHP 8.1 refuse une fonction fléchée au type de retour « never » (erreur de compilation).
$fail = static function (int $status, string $reason, string $message, string $state) use ($reply): never {
    $reply($status, ['error' => ['code' => $status, 'message' => $message, 'errors' => [['message' => $message, 'domain' => 'global', 'reason' => $reason]], 'status' => $state]]);
};
$b64 = static fn (string $s): string => (string) base64_decode(strtr($s, '-_', '+/'), true);

/* ─────────────── Jeton : POST /token (grant_type=jwt-bearer, assertion=<JWT>) ─────────────── */
if ($method === 'POST' && $path === '/token') {
    parse_str($raw, $form);
    $log('TOKEN ' . ($form['grant_type'] ?? ''));
    if ($flag('skew')) {
        header('Date: ' . gmdate('D, d M Y H:i:s', time() + 1200) . ' GMT');
    }
    $parts = explode('.', (string) ($form['assertion'] ?? ''));
    $header = json_decode($b64($parts[0] ?? ''), true);
    $claims = json_decode($b64($parts[1] ?? ''), true) ?: [];
    $why = [];
    if (($form['grant_type'] ?? '') !== 'urn:ietf:params:oauth:grant-type:jwt-bearer' || count($parts) !== 3) {
        $why[] = 'grant';
    }
    if ($header !== ['alg' => 'RS256', 'typ' => 'JWT']) {
        $why[] = 'header';
    }
    if (preg_match('~[=+/\s]~', (string) ($form['assertion'] ?? ''))) {
        $why[] = 'base64url';
    }
    if (openssl_verify(($parts[0] ?? '') . '.' . ($parts[1] ?? ''), $b64($parts[2] ?? ''), (string) @file_get_contents($dir . '/public.pem'), OPENSSL_ALGO_SHA256) !== 1) {
        $why[] = 'signature';
    }
    if (($claims['iss'] ?? '') !== ($config['email'] ?? '-')) {
        $why[] = 'iss';
    }
    if (($claims['scope'] ?? '') !== 'https://www.googleapis.com/auth/webmasters.readonly') {
        $why[] = 'scope';
    }
    if (($claims['aud'] ?? '') !== 'https://oauth2.googleapis.com/token') {
        $why[] = 'aud';
    }
    $iat = $claims['iat'] ?? null;
    $exp = $claims['exp'] ?? null;
    if (!is_int($iat) || !is_int($exp) || abs($iat - time()) > 30 || $exp <= $iat || $exp - $iat > 3600) {
        $why[] = 'iat-exp';
    }
    if (array_diff(array_keys($claims), ['iss', 'scope', 'aud', 'iat', 'exp']) !== []) {
        $why[] = 'claims';
    }
    file_put_contents($dir . '/jwt.txt', implode(' ', $why) . "\n", FILE_APPEND | LOCK_EX);
    if ($flag('clock')) {
        $reply(400, ['error' => 'invalid_grant', 'error_description' => 'Invalid JWT: Token must be a short-lived token (60 minutes) and in a reasonable timeframe. Check your iat and exp values in the JWT claim.']);
    }
    if ($flag('revoked') || in_array('signature', $why, true)) {
        $reply(400, ['error' => 'invalid_grant', 'error_description' => 'Invalid JWT Signature.']);
    }
    if ($why !== []) {
        $reply(400, ['error' => 'invalid_grant', 'error_description' => 'Invalid JWT: ' . implode(' ', $why)]);
    }
    $token = 'ya29.faux-' . bin2hex(random_bytes(6));
    file_put_contents($dir . '/tokens.txt', $token . "\n", FILE_APPEND | LOCK_EX);
    $reply(200, ['access_token' => $token, 'expires_in' => 3599, 'token_type' => 'Bearer']);
}

/* ─────────────── Search Console : POST /webmasters/v3/sites/{propriété}/searchAnalytics/query ─────────────── */
if ($method === 'POST' && preg_match('~^/webmasters/v3/sites/([^/]+)/searchAnalytics/query$~', (string) parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH), $m)) {
    $site = rawurldecode($m[1]);
    $q = json_decode($raw, true) ?: [];
    $dims = array_values((array) ($q['dimensions'] ?? []));
    $filter = $q['dimensionFilterGroups'][0]['filters'][0] ?? null;
    $log('QUERY ' . implode('+', $dims) . ' ' . ($q['startDate'] ?? '') . ' ' . ($q['endDate'] ?? '') . ' ' . ($q['rowLimit'] ?? '') . ' ' . $site . (is_array($filter) ? ' page=' . ($filter['expression'] ?? '') : ''));
    $bearer = preg_match('/^Bearer (.+)$/', (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? ''), $a) ? $a[1] : '';
    $known = file($dir . '/tokens.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    if ($flag('expired')) {
        unlink($dir . '/expired');
        $bearer = '';
    }
    if ($bearer === '' || !in_array($bearer, $known, true) || $flag('revoked')) {
        $fail(401, 'authError', 'Request had invalid authentication credentials.', 'UNAUTHENTICATED');
    }
    if ($flag('redirect')) {
        header('Location: /ailleurs', true, 302);
        exit;
    }
    if ($flag('html')) {
        header('Content-Type: text/html');
        echo '<html><body>Portail captif</body></html>';
        exit;
    }
    if ($flag('down')) {
        $fail(503, 'backendError', 'Backend Error', 'UNAVAILABLE');
    }
    if ($flag('quota')) {
        $fail(429, 'rateLimitExceeded', 'Quota exceeded for quota metric \'Queries\'.', 'RESOURCE_EXHAUSTED');
    }
    if ($flag('disabled')) {
        $fail(403, 'accessNotConfigured', 'Google Search Console API has not been used in project 123 before or it is disabled.', 'PERMISSION_DENIED');
    }
    if ($flag('notfound')) {
        $fail(404, 'notFound', 'Requested entity was not found.', 'NOT_FOUND');
    }
    if ($flag('forbidden') || $site !== ($config['property'] ?? '-')) {
        $fail(403, 'forbidden', "User does not have sufficient permission for site '$site'. See also: https://support.google.com/webmasters/answer/2451999.", 'PERMISSION_DENIED');
    }
    $date = static fn (mixed $d): bool => is_string($d) && (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d);
    $limit = $q['rowLimit'] ?? 1000;
    if (!$date($q['startDate'] ?? null) || !$date($q['endDate'] ?? null) || $q['startDate'] > $q['endDate'] || $q['endDate'] > gmdate('Y-m-d')
        || array_diff($dims, ['date', 'query', 'page']) !== [] || !is_int($limit) || $limit < 1 || $limit > 25000 || ($q['type'] ?? 'web') !== 'web'
        || ($filter !== null && (($filter['dimension'] ?? '') !== 'page' || ($filter['operator'] ?? 'equals') !== 'equals' || !is_string($filter['expression'] ?? null)))) {
        $fail(400, 'invalidParameter', 'Invalid value in the request body.', 'INVALID_ARGUMENT');
    }
    // Dernier jour connu : Google ne publie les chiffres qu'avec du retard (« lag » jours) ; les jours sans donnée sont omis.
    $last = time() - 86400 * (int) ($config['lag'] ?? 3);
    $row = static fn (array $keys, int $clicks, int $impressions, float $position): array
        => ['keys' => $keys, 'clicks' => $clicks, 'impressions' => $impressions, 'ctr' => $impressions > 0 ? $clicks / $impressions : 0, 'position' => $position];
    $rows = [];
    if ($dims === ['date']) {
        for ($k = 80; $k >= 0; $k--) {
            $d = gmdate('Y-m-d', $last - 86400 * $k);
            if ($d < $q['startDate'] || $d > $q['endDate'] || in_array($k, (array) ($config['gaps'] ?? []), true)) {
                continue;
            }
            // 28 derniers jours : 10 clics par jour, vus 300 fois en position 6 (2 dernières semaines) puis 100 fois en
            // position 10 ; 28 jours précédents : 5 clics, 250 impressions, position 12 ; avant : hors des deux périodes.
            $rows[] = $k < 14 ? $row([$d], 10, 300, 6.0) : ($k < 28 ? $row([$d], 10, 100, 10.0) : ($k < 56 ? $row([$d], 5, 250, 12.0) : $row([$d], 1, 10, 30.0)));
        }
    } elseif (!empty($config['none'])) {
        $rows = [];
    } elseif ($filter !== null) {
        foreach ((array) ($config[$dims === ['page'] ? 'pages' : 'both'] ?? []) as $r) {
            if ($dims === ['page'] && $r[0] === $filter['expression']) {
                $rows[] = $row([$r[0]], $r[1], $r[2], $r[3]);
            } elseif ($dims === ['query'] && $r[1] === $filter['expression']) {
                $rows[] = $row([$r[0]], $r[2], $r[3], $r[4]);
            }
        }
    } elseif ($dims === ['query'] || $dims === ['page']) {
        foreach ((array) ($config[$dims === ['query'] ? 'queries' : 'pages'] ?? []) as $r) {
            $rows[] = $row([$r[0]], $r[1], $r[2], $r[3]);
        }
    } elseif ($dims === ['query', 'page']) {
        foreach ((array) ($config['both'] ?? []) as $r) {
            $rows[] = $row([$r[0], $r[1]], $r[2], $r[3], $r[4]);
        }
    }
    $rows = array_slice($rows, 0, $limit);
    if ($flag('huge')) {
        $rows = array_fill(0, 100, $row([str_repeat('x', 50000)], 1, 1, 1.0)); // 5 Mo
    }
    $reply(200, ($rows ? ['rows' => $rows] : []) + ['responseAggregationType' => in_array('page', $dims, true) ? 'byPage' : 'byProperty']);
}

$log('AUTRE ' . $method . ' ' . $path);
$fail(404, 'notFound', 'Unknown ' . $method . ' ' . $path, 'NOT_FOUND');
