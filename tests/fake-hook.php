<?php
// SPDX-License-Identifier: AGPL-3.0-only
// Copyright (c) 2026 Thierry Gustin
/** Faux destinataire de webhooks pour les tests (php -S … tests/fake-hook.php) : note chaque envoi reçu, répond 200 ou 500 (/fail). */
declare(strict_types=1);

$dir = (string) getenv('FAKE_HOOK_DIR');
$path = (string) parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH);
file_put_contents($dir . '/log', json_encode(['path' => $path, 'method' => $_SERVER['REQUEST_METHOD'], 'event' => (string) ($_SERVER['HTTP_X_ECLAIR_EVENT'] ?? ''),
    'signature' => (string) ($_SERVER['HTTP_X_ECLAIR_SIGNATURE'] ?? ''), 'type' => (string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'body' => (string) file_get_contents('php://input')]) . "\n", FILE_APPEND | LOCK_EX);
if (str_contains($path, 'redirect')) {
    header('Location: /ailleurs', true, 302);
    return;
}
http_response_code(str_contains($path, 'fail') ? 500 : 200);
echo 'ok';
