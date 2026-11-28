<?php
// SPDX-License-Identifier: AGPL-3.0-only
// Copyright (c) 2026 Thierry Gustin
/**
 * Rôle « Contributeur » : des brouillons seulement. Rien n'est mis en ligne, modifié en ligne ni retiré avec ce rôle,
 * quel que soit le chemin (éditeur, API, assistant, médias). Inclus par tests/run.php.
 */
declare(strict_types=1);

use Eclair\Auth;
use Eclair\Content;
use Eclair\Mcp;
use Eclair\Refused;
use Eclair\Store;
use Eclair\Users;

section('Rôle contributeur : droits (unitaire)');
$contrib = ['id' => 'c1', 'role' => 'contributor', 'name' => 'Contributrice'];
$editor = ['id' => 'e1', 'role' => 'editor', 'name' => 'Rédactrice'];
check('contributeur : contenus et médias, rien d’autre', Auth::allows($contrib, 'content') && Auth::allows($contrib, 'media') && !Auth::allows($contrib, 'publish')
    && !Auth::allows($contrib, 'menus') && !Auth::allows($contrib, 'categories') && !Auth::allows($contrib, 'messages') && !Auth::allows($contrib, 'redirects')
    && !Auth::allows($contrib, 'settings') && !Auth::allows($contrib, 'users') && !Auth::allows($contrib, 'security'));
check('rédacteur : inchangé, publication comprise', Auth::allows($editor, 'publish') && Auth::allows($editor, 'menus') && Auth::allows($editor, 'messages') && !Auth::allows($editor, 'settings'));
check('rôle inconnu : jamais plus qu’un rédacteur', !Auth::allows(['role' => 'root'], 'settings') && !Auth::allows([], 'users'));
check('connecteur MCP : un contributeur n’accorde aucun droit facultatif', Mcp::grantable($contrib) === [] && in_array('contributor', Users::ROLES, true));
$refused = static function (callable $fn): string {
    try {
        $fn();
    } catch (Refused $e) {
        return $e->getMessage();
    }
    return '';
};
$draft = Content::save(['type' => 'post', 'title' => 'Brouillon de contributrice', 'status' => 'draft', 'blocks' => [['type' => 'paragraph', 'text' => 'Texte.']]], $contrib);
check('contributeur : crée et modifie un brouillon', $draft['status'] === 'draft' && Content::save(['id' => $draft['id'], 'title' => 'Brouillon retouché'] + $draft, $contrib)['title'] === 'Brouillon retouché');
check('contributeur : publier refusé, le brouillon reste', $refused(fn () => Content::save(['status' => 'published'] + $draft, $contrib)) !== '' && Content::get($draft['id'])['status'] === 'draft');
check('contributeur : programmer refusé', $refused(fn () => Content::save(['status' => 'published', 'date' => date('Y-m-d H:i', time() + 86400)] + $draft, $contrib)) !== '');
check('contributeur : créer directement un contenu en ligne refusé', $refused(fn () => Content::save(['type' => 'page', 'title' => 'En ligne', 'status' => 'published',
    'blocks' => [['type' => 'paragraph', 'text' => 'x']]], $contrib)) !== '' && !array_filter(Content::index(), static fn (array $e): bool => $e['title'] === 'En ligne'));
$live = Content::save(['status' => 'published'] + Content::get($draft['id']), $editor);
check('rédacteur : publie le brouillon du contributeur', $live['status'] === 'published');
check('contributeur : contenu en ligne non modifiable, même pour le repasser en brouillon', $refused(fn () => Content::save(['title' => 'Détourné'] + $live, $contrib)) !== ''
    && $refused(fn () => Content::save(['status' => 'draft'] + $live, $contrib)) !== '' && Content::get($live['id'])['title'] === 'Brouillon retouché' && Content::get($live['id'])['status'] === 'published');
Content::delete($live['id']);

/* ─────────────────────────── Parcours HTTP ─────────────────────────── */
if (in_array('--unit', $argv, true)) {
    return;
}
section('Rôle contributeur : éditeur, API, médias, écrans réservés (HTTP)');
[$copy, $port, $server] = serve('roles');
try {
    $c = client($port);
    $form = $c->req('GET', '/');
    $c->req('POST', '/', $c->token($form['body']) + ['ui' => 'fr', 'site_name' => 'Atelier Test', 'site_tagline' => 'Céramique', 'site_lang' => 'fr', 'site_type' => 'business',
        'user_name' => 'Camille Test', 'user_email' => 'camille@example.com', 'user_pass' => 'Un-mot-de-passe-solide', 'index' => '1', 'ai' => 'open', 'admin_path' => 'gestion'], ['Accept: application/json']);
    $c->login('camille@example.com', 'Un-mot-de-passe-solide');
    $usersPage = $c->req('GET', '/gestion/users');
    check('utilisateurs : rôle Contributeur proposé et expliqué', str_contains($usersPage['body'], 'value="contributor"') && str_contains($usersPage['body'], 'sans rien mettre en ligne'));
    $created = $c->req('POST', '/gestion/users', $c->token($usersPage['body']) + ['name' => 'Léa Contributrice', 'email' => 'lea@example.com', 'role' => 'contributor', 'confirm_password' => 'Un-mot-de-passe-solide']);
    $users = json_decode(substr((string) file_get_contents($copy . '/data/users.php'), strlen(Store::GUARD)), true);
    $lea = array_values(array_filter($users, static fn (array $u): bool => $u['email'] === 'lea@example.com'))[0] ?? [];
    check('compte créé avec le rôle contributeur', ($lea['role'] ?? '') === 'contributor', (string) $created['status']);
    // Mot de passe connu pour le test (le mot de passe provisoire n'est montré qu'une fois).
    foreach ($users as &$u) {
        if ($u['email'] === 'lea@example.com') {
            $u['pass'] = password_hash('Mot-de-passe-de-Lea-2026', PASSWORD_DEFAULT);
            $u['must_change'] = false;
        }
    }
    unset($u);
    file_put_contents($copy . '/data/users.php', Store::GUARD . json_encode($users));
    $l = client($port);
    $l->login('lea@example.com', 'Mot-de-passe-de-Lea-2026');
    $dash = $l->req('GET', '/gestion');
    preg_match('/"csrf":"([a-f0-9]+)"/', $dash['body'], $m);
    $csrf = $m[1] ?? '';
    $api = static function (object $who, string $token, string $path, array $data): array {
        $res = $who->req('POST', '/gestion/' . $path, (string) json_encode($data), ['Accept: application/json', 'Content-Type: application/json', 'X-CSRF-Token: ' . $token]);
        return $res + ['json' => (array) json_decode($res['body'], true)];
    };
    check('contributeur connecté : tableau de bord, rôle affiché, menus réservés absents', $dash['status'] === 200 && str_contains($dash['body'], 'Contributeur')
        && !str_contains($dash['body'], 'href="/gestion/menus"') && !str_contains($dash['body'], 'href="/gestion/settings"') && !str_contains($dash['body'], 'href="/gestion/messages"')
        && !str_contains($dash['body'], 'Messages non lus'), $dash['status'] . ' ' . json_encode([str_contains($dash['body'], 'Contributeur'), str_contains($dash['body'], 'href="/gestion/menus"'),
            str_contains($dash['body'], 'href="/gestion/settings"'), str_contains($dash['body'], 'href="/gestion/messages"'), str_contains($dash['body'], 'Messages non lus')]));
    check('écrans réservés : refusés', array_map(static fn (string $p): int => $l->req('GET', '/gestion/' . $p)['status'], ['menus', 'categories', 'messages', 'redirects', 'settings', 'users', 'security', 'extensions'])
        === array_fill(0, 8, 403));
    $new = $api($l, $csrf, 'api/save', ['type' => 'post', 'title' => 'Mon premier brouillon', 'status' => 'draft', 'blocks' => [['type' => 'paragraph', 'text' => 'Bonjour.']]]);
    $id = (string) ($new['json']['item']['id'] ?? '');
    check('API : brouillon créé', $new['status'] === 200 && $id !== '' && ($new['json']['item']['status'] ?? '') === 'draft');
    $pub = $api($l, $csrf, 'api/save', ['id' => $id, 'type' => 'post', 'title' => 'Mon premier brouillon', 'status' => 'published', 'blocks' => [['type' => 'paragraph', 'text' => 'Bonjour.']]]);
    check('API : publier refusé (403) avec une explication, rien en ligne', $pub['status'] === 403 && ($pub['json']['ok'] ?? true) === false && str_contains((string) ($pub['json']['error'] ?? ''), 'publier')
        && client($port)->req('GET', '/blog/mon-premier-brouillon')['status'] === 404, $pub['body']);
    check('refus : pas une erreur technique au journal', !str_contains(implode('', array_map('file_get_contents', glob($copy . '/data/logs/error*') ?: [])), 'Refused'));
    $editorPage = $l->req('GET', '/gestion/edit/' . $id);
    check('éditeur : pas de bouton Publier, état verrouillé, rôle expliqué', (bool) preg_match('/id="btn-publish" hidden/', $editorPage['body']) && str_contains($editorPage['body'], 'id="f-status" disabled')
        && str_contains($editorPage['body'], 'Une personne habilitée le publiera'));
    // L'administratrice publie ; la contributrice ne peut plus rien y changer ni le supprimer.
    preg_match('/"csrf":"([a-f0-9]+)"/', $c->req('GET', '/gestion')['body'], $ma);
    $live = $api($c, $ma[1] ?? '', 'api/save', ['id' => $id, 'type' => 'post', 'title' => 'Mon premier brouillon', 'status' => 'published', 'blocks' => [['type' => 'paragraph', 'text' => 'Bonjour.']]]);
    check('administratrice : publie le brouillon', $live['status'] === 200 && client($port)->req('GET', '/blog/mon-premier-brouillon')['status'] === 200);
    $edit = $api($l, $csrf, 'api/save', ['id' => $id, 'type' => 'post', 'title' => 'Titre détourné', 'status' => 'published', 'blocks' => [['type' => 'paragraph', 'text' => 'Autre.']]]);
    $unpub = $api($l, $csrf, 'api/save', ['id' => $id, 'type' => 'post', 'title' => 'Mon premier brouillon', 'status' => 'draft', 'blocks' => [['type' => 'paragraph', 'text' => 'Bonjour.']]]);
    $del = $api($l, $csrf, 'api/delete', ['id' => $id]);
    check('contenu en ligne : ni modifié, ni dépublié, ni supprimé par la contributrice', $edit['status'] === 403 && $unpub['status'] === 403 && $del['status'] === 403
        && str_contains(client($port)->req('GET', '/blog/mon-premier-brouillon')['body'], 'Mon premier brouillon'));
    check('éditeur d’un contenu en ligne : ouvert en lecture, expliqué', str_contains($l->req('GET', '/gestion/edit/' . $id)['body'], 'pas de le modifier'));
    $own = $api($l, $csrf, 'api/save', ['type' => 'post', 'title' => 'À jeter', 'status' => 'draft', 'blocks' => [['type' => 'paragraph', 'text' => 'x']]]);
    check('brouillon : supprimable par la contributrice', $api($l, $csrf, 'api/delete', ['id' => (string) ($own['json']['item']['id'] ?? '')])['status'] === 200);
    $dup = $api($l, $csrf, 'api/duplicate', ['id' => $id]);
    $copyId = (string) ($dup['json']['id'] ?? '');
    $stored = $copyId !== '' ? json_decode(substr((string) file_get_contents($copy . '/data/content/' . $copyId . '.php'), strlen(Store::GUARD)), true) : [];
    check('dupliquer un contenu en ligne : une copie en brouillon', $dup['status'] === 200 && ($stored['status'] ?? '') === 'draft');
    $shareNo = $api($l, $csrf, 'api/share', ['id' => $copyId]);
    check('lien d’aperçu partageable : pas avec le rôle de contributeur', $shareNo['status'] === 403 && !is_file($copy . '/data/shares.php')
        && !str_contains((string) $l->req('GET', '/gestion/edit/' . $copyId)['body'], '"canShare":true'));
    // Médias : envoyer oui ; changer ou supprimer (une image peut servir en ligne) non.
    $mediaFile = $copy . '/data/media.php';
    $library = is_file($mediaFile) ? (array) json_decode(substr((string) file_get_contents($mediaFile), strlen(Store::GUARD)), true) : [];
    $library['imgrole1'] = ['id' => 'imgrole1', 'file' => '2026/11/bol', 'ext' => 'jpg', 'w' => 800, 'h' => 600, 'webp' => [], 'alt' => 'Bol', 'name' => 'bol.jpg', 'created' => time(), 'user' => ''];
    file_put_contents($mediaFile, Store::GUARD . json_encode($library));
    check('médiathèque : visible pour la contributrice', $l->req('GET', '/gestion/media')['status'] === 200);
    $alt = $api($l, $csrf, 'api/media/update', ['id' => 'imgrole1', 'alt' => 'Changé']);
    $rm = $api($l, $csrf, 'api/media/delete', ['id' => 'imgrole1', 'force' => true]);
    $after = (array) json_decode(substr((string) file_get_contents($mediaFile), strlen(Store::GUARD)), true);
    check('image : ni modifiée ni supprimée par la contributrice', $alt['status'] === 403 && $rm['status'] === 403 && ($after['imgrole1']['alt'] ?? '') === 'Bol');
    // Rôle changé par l'administratrice : la session de la contributrice tombe, ses nouveaux droits valent à la reconnexion.
    $edit = $c->req('GET', '/gestion/users/' . ($lea['id'] ?? ''));
    check('fiche du compte : rôle Contributeur sélectionné', (bool) preg_match('/value="contributor" selected/', $edit['body']));
} finally {
    proc_terminate($server);
    exec('rm -rf ' . escapeshellarg($copy));
}
