<?php
// SPDX-License-Identifier: AGPL-3.0-only
// Copyright (c) 2026 Thierry Gustin
/**
 * Éclair CMS — contrôleur frontal.
 *
 * Les pages publiques déjà générées sont servies directement depuis le cache
 * (aucune lecture de contenu, aucun rendu) : c'est ce qui rend Éclair si rapide.
 */
declare(strict_types=1);

define('ECLAIR', true);
define('ECLAIR_VERSION', '2.5.0');
define('ECLAIR_ROOT', __DIR__);

(static function (): void {
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if ($method !== 'GET' && $method !== 'HEAD') {
        return;
    }
    $raw = @file_get_contents(__DIR__ . '/cache/runtime.php');
    if ($raw === false) {
        return;
    }
    $rt = json_decode(substr($raw, (int) strpos($raw, "\n") + 1), true);
    // Visites des robots d'IA (Réglages › IA & GEO, voir app/lib/AiVisits.php) : seulement l'heure, le robot et l'adresse,
    // jamais d'IP ni de visiteur humain. Une seule expression sur l'agent ; journal du mois borné à 4 Mo.
    if (is_array($rt) && is_string($rt['ai'] ?? null) && is_string($rt['ai_re'] ?? null)
        && preg_match($rt['ai_re'], (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), $bot)) {
        $log = $rt['ai'] . '/' . gmdate('Y-m') . '.php';
        $size = @filesize($log);
        $uri = substr((string) preg_replace('~[\x00-\x20\x7f]+~', '', explode('?', (string) ($_SERVER['REQUEST_URI'] ?? '/'), 2)[0]), 0, 300);
        // Adresses techniques (/_eclair/…) : jamais notées. Celle d'un aperçu partagé porte un jeton, qui ne doit être écrit nulle part.
        if (($size === false || $size < 4194304) && stripos(rawurldecode($uri), '_eclair') === false) {
            @file_put_contents($log, ($size === false ? "<?php exit; ?>\n" : '') . time() . "\t" . $bot[0] . "\t" . $uri . "\n", FILE_APPEND | LOCK_EX);
        }
    }
    // Arrivées sur le site (fonction « Visites », voir app/bundled/visits/lib/Visits.php) : l'heure, la page et la source quand
    // une personne arrive d'ailleurs ou sans référent. Jamais la navigation interne (une page préchargée par les règles de
    // spéculation n'est plus redemandée au clic : un compteur de pages vues serait faux), jamais d'IP, d'agent, de cookie ni
    // d'identifiant. Tout se décide à la fin de la requête, page déjà envoyée, qu'elle vienne du cache ou de l'application.
    if ($method === 'GET' && is_array($rt) && is_string($rt['visits'] ?? null) && is_string($rt['visits_re'] ?? null)) {
        register_shutdown_function(static function () use ($rt): void {
            $s = $_SERVER;
            $sent = "\n" . strtolower(implode("\n", headers_list()));
            // Une page publique seulement (200, ou 304 : la même, déjà chez le visiteur), de celles qui vont en cache : ni fichier,
            // ni flux, ni administration, ni recherche, ni erreur. Ni préchargement ou prérendu, ni requête d'un script ou d'un
            // cadre, ni navigation interne, ni personne passée par l'administration (cookie de session), ni robot déclaré.
            if (!in_array(http_response_code(), [200, 304], true) || !str_contains($sent, "\ncontent-type: text/html") || !str_contains($sent, "\ncache-control: public")
                || isset($s['HTTP_SEC_PURPOSE']) || isset($s['HTTP_PURPOSE']) || isset($s['HTTP_X_MOZ'])
                || ($s['HTTP_SEC_FETCH_SITE'] ?? '') === 'same-origin' || ($s['HTTP_SEC_FETCH_DEST'] ?? 'document') !== 'document'
                || !empty($_COOKIE['eclair_sid']) || @preg_match($rt['visits_re'], (string) ($s['HTTP_USER_AGENT'] ?? '')) !== 0) {
                return;
            }
            // Référent : son hôte seulement (sans « www. » ni port), jamais son adresse. Même hôte et même dossier d'installation
            // que le site : navigation interne, rien n'est noté.
            $from = preg_match('~^(?:https?|android-app)://(?:www\.)?([a-z0-9._-]{1,80})(?::\d{1,5})?(?=[/?#]|$)([^?#]*)~i', (string) ($s['HTTP_REFERER'] ?? ''), $m) ? strtolower($m[1]) : '';
            $here = preg_replace('~^www\.|:\d+$~', '', strtolower((string) ($s['HTTP_HOST'] ?? ''))) . rtrim(str_replace('\\', '/', dirname((string) ($s['SCRIPT_NAME'] ?? '/index.php'))), '/.') . '/';
            if ($from !== '' && str_starts_with($from . $m[2] . '/', $here)) {
                return;
            }
            // Source : la valeur de utm_source si le lien en porte une (ChatGPT ajoute utm_source=chatgpt.com), sinon l'hôte du référent.
            $utm = $_GET['utm_source'] ?? '';
            $utm = is_string($utm) ? trim(substr((string) preg_replace('~[^a-z0-9._-]+~', '-', strtolower(substr($utm, 0, 200))), 0, 60), '-._') : '';
            // Journal du jour borné à 256 Ko : au-delà, plus rien n'est noté jusqu'au lendemain (un robot ne remplit pas le disque).
            [$day, $hour] = explode(' ', gmdate('Y-m-d H'));
            $log = $rt['visits'] . '/' . $day . '.php';
            $size = @filesize($log);
            if ($size === false || $size < 262144) {
                $uri = substr((string) preg_replace('~[\x00-\x20\x7f]+~', '', explode('?', (string) ($s['REQUEST_URI'] ?? '/'), 2)[0]), 0, 300);
                @file_put_contents($log, ($size === false ? "<?php exit; ?>\n" : '') . $hour . "\t" . $uri . "\t" . ($utm !== '' ? $utm : $from) . "\n", FILE_APPEND | LOCK_EX);
            }
        });
    }
    // Cache d'une autre version (mise à jour par FTP) : l'application le vide et le régénère.
    if (!is_array($rt) || empty($rt['on']) || ($rt['v'] ?? '') !== ECLAIR_VERSION || (!empty($rt['expires']) && time() >= $rt['expires'])) {
        return;
    }
    $https = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
        || (string) ($_SERVER['SERVER_PORT'] ?? '') === '443'
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https'
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_SSL'] ?? '')) === 'on';
    if ((!empty($rt['https']) && !$https)
        || (!empty($rt['host']) && strcasecmp($_SERVER['HTTP_HOST'] ?? '', $rt['host']) !== 0)) {
        return;
    }
    // Paramètres : seuls les paramètres marketing (même page, aucune variante du cache) laissent servir la page en cache ;
    // tout autre paramètre (alias /?p=123 d'un ancien site, recherche…) passe par l'application (voir app/lib/Aliases.php).
    $query = (string) ($_SERVER['QUERY_STRING'] ?? '');
    if ($query !== '') {
        parse_str($query, $params);
        $marketing = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'utm_id', 'gclid', 'gbraid', 'wbraid', 'dclid',
            'fbclid', 'msclkid', 'twclid', 'ttclid', 'li_fat_id', 'igshid', 'yclid', 'mc_cid', 'mc_eid', '_ga', '_gl', 'ref'];
        if (array_diff(array_keys($params), $marketing) !== []) {
            return;
        }
    }
    $path = rawurldecode((string) parse_url('http://x' . ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH));
    $base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php')), '/.');
    if ($base !== '' && ($path === $base || str_starts_with($path, $base . '/'))) {
        $path = substr($path, strlen($base));
    }
    if ($path === '') {
        $path = '/';
    }
    $file = __DIR__ . '/cache/pages/' . md5($path);
    $h = @fopen($file, 'rb');
    if ($h === false) {
        return;
    }
    $meta = json_decode((string) fgets($h), true);
    // Page d'une autre génération (rendue à partir de données lues avant la dernière purge) : jamais servie, l'application la refait.
    $generation = (string) ($rt['g'] ?? '');
    if (!is_array($meta) || $generation === '' || ($meta['g'] ?? null) !== $generation) {
        fclose($h);
        return;
    }
    header_remove('X-Powered-By');
    foreach ($meta['h'] ?? [] as $line) {
        header($line);
    }
    $etag = '"' . ($meta['e'] ?? '') . '"';
    header('ETag: ' . $etag);
    header('X-Cache: HIT');
    // Validateur tel que le navigateur le renvoie : identique, affaibli (« W/"…" » : Nginx avec gzip, Cloudflare) ou suffixé par
    // la compression du serveur (« "…-gzip" », « "…-br" » : Apache ; « "…;br" » : LiteSpeed). Sans cela, jamais de 304 derrière eux.
    $seen = (string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? '');
    if ($seen !== '' && preg_match('~^[a-f0-9]{16}$~', (string) ($meta['e'] ?? ''))
        && preg_match('~(?:^|[\s,])(?:W/)?"' . $meta['e'] . '(?:[-;][a-z]{2,8})?"\s*(?:,|$)~', $seen)) {
        http_response_code(304);
        exit;
    }
    header('Content-Length: ' . (filesize($file) - ftell($h)));
    if ($method === 'GET') {
        fpassthru($h);
    }
    exit;
})();

require __DIR__ . '/app/bootstrap.php';
