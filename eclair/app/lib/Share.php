<?php
// SPDX-License-Identifier: AGPL-3.0-only
// Copyright (c) 2026 Thierry Gustin
declare(strict_types=1);

namespace Eclair;

defined('ECLAIR') || exit;

/**
 * Lien d'aperçu partageable : montre un contenu non publié à une personne sans compte (/_eclair/preview/<jeton>), tel
 * qu'il est enregistré au moment de la visite. Créé et révoqué dans l'éditeur (droit « content », jeton CSRF) ; un seul lien
 * par contenu, valable sept jours.
 *
 * Le jeton (32 octets aléatoires) n'existe que dans l'adresse remise à la personne : data/shares.php ne garde que son
 * empreinte SHA-256, si bien qu'une copie de ce fichier ne donne aucun lien (il reste aussi hors des sauvegardes : une
 * restauration ne ranime aucun lien révoqué). Éclair n'écrit le jeton nulle part ailleurs : ni journal de sécurité, ni
 * journal des erreurs (Log), ni visites des robots IA (index.php), ni cache. Jeton inconnu, expiré, révoqué, ou contenu
 * supprimé : l'adresse n'existe pas, le site répond sa page 404 habituelle. Contenu mis en ligne entre-temps : le lien encore
 * valable mène à son adresse publique. Le lien ne donne rien d'autre : ni session, ni cookie, ni autre brouillon, ni accès
 * à l'administration.
 */
final class Share
{
    private const DATA = 'shares';
    private const TTL = 604800;
    /** Liens gardés au plus : au-delà, les plus anciens laissent leur place. */
    private const MAX = 200;

    /** Langue du contenu montré (bandeau de l'aperçu). */
    private static string $lang = '';

    /** Liens encore valables, du plus ancien au plus récent : [id du contenu, empreinte du jeton, échéance]. */
    private static function live(): array
    {
        $all = Store::read(self::DATA);
        return array_values(array_filter(is_array($all) ? $all : [], static fn (mixed $l): bool => is_array($l) && is_string($l['id'] ?? null)
            && is_string($l['hash'] ?? null) && (int) ($l['expires'] ?? 0) > time()));
    }

    /**
     * Réécrit les liens sous verrou, sans celui de ce contenu ni les liens expirés, suivis de $new s'il est donné. Sans lien
     * à garder, le fichier disparaît, après avoir été écrit vide : s'il ne peut pas être retiré, il ne contient plus aucun
     * lien, et une écriture impossible est signalée (jamais une révocation sans effet). Renvoie true si le contenu avait un lien valable.
     */
    private static function replace(string $id, ?array $new = null): bool
    {
        return (bool) Store::locked(static function () use ($id, $new): bool {
            $live = self::live();
            $keep = array_values(array_filter($live, static fn (array $l): bool => $l['id'] !== $id));
            $had = count($keep) < count($live);
            if ($new !== null) {
                $keep[] = $new;
            }
            Store::write(self::DATA, array_slice($keep, -self::MAX));
            if ($keep === []) {
                Store::delete(self::DATA);
            }
            return $had;
        });
    }

    /**
     * Crée le lien d'un contenu : le précédent, s'il y en avait un, cesse aussitôt de marcher. Renvoie l'adresse, qui n'est
     * montrée que cette fois (elle ne peut pas être retrouvée ensuite), et l'échéance en clair.
     */
    public static function create(string $id): array
    {
        $token = bin2hex(random_bytes(32));
        $expires = time() + self::TTL;
        self::replace($id, ['id' => $id, 'hash' => hash('sha256', $token), 'expires' => $expires]);
        Log::security('share_created', ['content' => $id]);
        // Adresse officielle du site (celle des réglages, comme pour le plan du site) : jamais un hôte tiré de la requête.
        return ['url' => absolute_url('/_eclair/preview/' . $token), 'until' => self::until($id, $expires)];
    }

    /** Révoque le lien d'un contenu (dans l'éditeur, ou quand le contenu est supprimé) ; rien à faire s'il n'en a pas. */
    public static function revoke(string $id): void
    {
        if (self::replace($id)) {
            Log::security('share_revoked', ['content' => $id]);
        }
    }

    /** « Lien actif jusqu'au… » pour l'éditeur, ou « » si le contenu n'a pas de lien valable. Les liens expirés sont retirés au passage. */
    public static function until(string $id, int $expires = 0): string
    {
        $all = Store::read(self::DATA);
        $live = self::live();
        if (is_array($all) && count($all) !== count($live)) {
            self::replace('');
        }
        foreach ($live as $l) {
            if ($l['id'] === $id) {
                $expires = (int) $l['expires'];
            }
        }
        return $expires > 0 ? t('Lien actif jusqu’au {date}.', ['date' => fmt_date($expires, I18n::lang(), true)]) : '';
    }

    /**
     * Visite de /_eclair/preview/<jeton> (64 chiffres hexadécimaux, vérifiés par App::run). Ne rend la main que si l'adresse
     * n'existe pas : la suite de l'aiguillage répond alors exactement comme pour n'importe quelle adresse inconnue du site.
     */
    public static function handle(string $token): void
    {
        // Comme toute page publique : lecture seule, et rien en clair quand le site est en HTTPS (Site::handle refuse ou redirige).
        if (!in_array(Req::method(), ['GET', 'HEAD'], true) || (Security::httpsOnly() && !Req::isHttps())) {
            return;
        }
        // Visite anonyme pour tout le monde : le cookie d'une personne connectée n'est pas lu (ni session ouverte, ni cookie posé).
        Auth::anonymous();
        // Réseau bloqué après trop d'adresses refusées : le jeton n'est même pas regardé. La limite est propre à chaque réseau
        // (elle ne ferme jamais un lien valide aux autres), et une visite valide n'écrit rien : ni compteur, ni verrou.
        $net = 'share:' . Req::ipPrefix();
        if (RateLimit::blocked($net) > 0) {
            return;
        }
        $hash = hash('sha256', $token);
        $id = '';
        foreach (self::live() as $l) {
            // Empreintes comparées en temps constant, toutes : la durée ne dit rien du lien trouvé.
            if (hash_equals($l['hash'], $hash)) {
                $id = $l['id'];
            }
        }
        $item = $id !== '' ? Content::get($id) : null;
        if ($item === null) {
            // Jeton inconnu, expiré ou révoqué, contenu supprimé : dix refus en dix minutes depuis un même réseau le bloquent
            // un quart d'heure. Le blocage est noté une fois au journal, sans le jeton.
            if (!RateLimit::attempt($net, 10, 600, 900, $fresh) && $fresh) {
                Log::security('share_blocked');
            }
            return;
        }
        $entry = Content::entry($item);
        if (Content::visible($entry)) {
            // Contenu en ligne (publié, ou programmé dont la date est passée) : son adresse publique, sans y transmettre le jeton.
            header('Referrer-Policy: no-referrer');
            header('X-Robots-Tag: noindex, nofollow');
            Http::redirect(path_to(Content::path($entry)));
        }
        self::$lang = (string) $item['lang'];
        Theme::shared();
        Site::shared($entry, $item);
    }

    /**
     * Dernière main sur la page d'aperçu (Site::html) : bandeau en tête de page, ni adresse canonique ni version Markdown
     * annoncée, robots écartés (balise et en-tête), et aucune adresse d'origine transmise aux pages et images liées : le jeton
     * ne sort pas de l'adresse. Renvoie [page, en-têtes].
     */
    public static function seal(string $html, array $headers): array
    {
        $note = Theme::typography('<p class="preview-note" role="note">' . e(Theme::t('preview_note', self::$lang)) . '</p>', self::$lang);
        $html = preg_replace(
            ['~<link rel="canonical"[^>]*>\n~', '~<meta property="og:url"[^>]*>\n~', '~<link rel="alternate" type="text/markdown"[^>]*>\n~', '~<meta name="robots"[^>]*>~', '~<body\b[^>]*>~'],
            ['', '', '', '<meta name="robots" content="noindex, nofollow">' . "\n" . '<meta name="referrer" content="no-referrer">', "$0\n" . $note],
            $html,
            1
        ) ?? $html;
        // Aucun cookie ne part avec cette page, même si un gabarit ou une fonction du site en avait préparé un.
        headers_sent() || header_remove('Set-Cookie');
        $headers = array_filter($headers, static fn (string $h): bool => !str_starts_with($h, 'Referrer-Policy:'));
        return [$html, array_merge($headers, ['Referrer-Policy: no-referrer', 'X-Robots-Tag: noindex, nofollow'])];
    }
}
