<?php
// SPDX-License-Identifier: AGPL-3.0-only
// Copyright (c) 2026 Thierry Gustin
declare(strict_types=1);

namespace EclairExt\Visits;

use Eclair\Req;

defined('ECLAIR') || exit;

/**
 * Visites : d'où viennent les personnes qui arrivent sur le site, et combien viennent d'un assistant IA.
 *
 * index.php note chaque ARRIVÉE (pas chaque page vue), que la page vienne du cache ou de l'application : une requête GET
 * d'une page publique dont le référent est absent ou extérieur au site. La navigation interne n'est pas comptée : avec les
 * règles de spéculation, une page préchargée n'est plus redemandée au clic, un compteur de pages vues côté serveur serait
 * faux. Une ligne « heure, adresse, source » est ajoutée au journal du jour (data/ext/visits/AAAA-MM-JJ.php, 256 Ko au
 * plus). La source est l'hôte du référent, ou la valeur de utm_source si le lien en porte une ; jamais l'adresse complète du
 * référent, jamais d'adresse IP, d'agent, de cookie ni d'identifiant : rien ne relie deux arrivées d'une même personne.
 */
final class Visits
{
    /** Taille maximale du journal d'un jour (index.php cesse d'y écrire au-delà, jusqu'au lendemain). */
    public const MAX_DAY = 262144;
    /** Journaux gardés : 13 mois ; les plus anciens sont effacés quand un rapport est demandé. */
    public const KEEP_DAYS = 400;
    /** Longueur maximale des listes d'un rapport (sources, pages). */
    public const TOP = 50;
    /** Familles de sources, dans l'ordre d'affichage. */
    public const FAMILIES = ['ai', 'search', 'social', 'other', 'direct'];

    /**
     * Assistants IA : source => nom affiché. À compléter librement, une ligne par assistant. La source est un domaine (ses
     * sous-domaines sont compris) ou, sans point, une valeur exacte de utm_source ; « nom.* » accepte toutes les extensions.
     */
    public const AI = [
        'chatgpt.com' => 'ChatGPT', 'chat.openai.com' => 'ChatGPT', 'chatgpt' => 'ChatGPT', 'openai' => 'ChatGPT',
        'perplexity.ai' => 'Perplexity', 'perplexity' => 'Perplexity',
        'claude.ai' => 'Claude', 'claude' => 'Claude',
        'gemini.google.com' => 'Gemini', 'bard.google.com' => 'Gemini', 'gemini' => 'Gemini',
        'notebooklm.google.com' => 'NotebookLM',
        'copilot.microsoft.com' => 'Copilot', 'copilot' => 'Copilot',
        'chat.mistral.ai' => 'Le Chat (Mistral)',
        'you.com' => 'You.com',
        'phind.com' => 'Phind',
        'poe.com' => 'Poe',
        'meta.ai' => 'Meta AI',
        'chat.deepseek.com' => 'DeepSeek', 'deepseek' => 'DeepSeek',
        'grok.com' => 'Grok', 'x.ai' => 'Grok', 'grok' => 'Grok',
        'duck.ai' => 'Duck.ai',
        'pi.ai' => 'Pi',
        'genspark.ai' => 'Genspark',
        'felo.ai' => 'Felo',
        'iask.ai' => 'iAsk',
        'andisearch.com' => 'Andi',
        'kimi.com' => 'Kimi', 'kimi.moonshot.cn' => 'Kimi',
        'doubao.com' => 'Doubao',
        'yuanbao.tencent.com' => 'Yuanbao',
        'yiyan.baidu.com' => 'Ernie Bot',
        'chat.qwen.ai' => 'Qwen', 'tongyi.com' => 'Qwen',
    ];

    /** Moteurs de recherche (mêmes règles ; le plus précis l'emporte : gemini.google.com est un assistant, google.fr un moteur). */
    public const SEARCH = [
        'google.*' => 'Google', 'com.google.android.googlequicksearchbox' => 'Google', 'google' => 'Google',
        'bing.com' => 'Bing', 'bing' => 'Bing',
        'duckduckgo.com' => 'DuckDuckGo', 'duckduckgo' => 'DuckDuckGo',
        'qwant.com' => 'Qwant', 'qwant' => 'Qwant',
        'ecosia.org' => 'Ecosia', 'ecosia' => 'Ecosia',
        'yahoo.*' => 'Yahoo', 'yahoo' => 'Yahoo',
        'yandex.*' => 'Yandex', 'ya.ru' => 'Yandex', 'yandex' => 'Yandex',
        'baidu.com' => 'Baidu', 'baidu' => 'Baidu',
        'search.brave.com' => 'Brave Search', 'brave' => 'Brave Search',
        'startpage.com' => 'Startpage',
        'kagi.com' => 'Kagi',
        'naver.com' => 'Naver',
        'seznam.cz' => 'Seznam',
        'sogou.com' => 'Sogou',
        'so.com' => '360 Search',
        'mojeek.com' => 'Mojeek',
        'swisscows.com' => 'Swisscows',
        'lilo.org' => 'Lilo',
        'metager.org' => 'MetaGer',
        'search.aol.com' => 'AOL',
        'ask.com' => 'Ask',
        'presearch.com' => 'Presearch',
        'karmasearch.org' => 'Karma',
    ];

    /** Réseaux sociaux et messageries (mêmes règles). */
    public const SOCIAL = [
        'facebook.com' => 'Facebook', 'fb.com' => 'Facebook', 'fb.me' => 'Facebook', 'com.facebook.katana' => 'Facebook', 'facebook' => 'Facebook', 'fb' => 'Facebook',
        'messenger.com' => 'Messenger',
        'instagram.com' => 'Instagram', 'com.instagram.android' => 'Instagram', 'instagram' => 'Instagram', 'ig' => 'Instagram',
        'threads.net' => 'Threads', 'threads.com' => 'Threads',
        'x.com' => 'X (Twitter)', 'twitter.com' => 'X (Twitter)', 't.co' => 'X (Twitter)', 'com.twitter.android' => 'X (Twitter)', 'twitter' => 'X (Twitter)', 'x' => 'X (Twitter)',
        'linkedin.com' => 'LinkedIn', 'lnkd.in' => 'LinkedIn', 'com.linkedin.android' => 'LinkedIn', 'linkedin' => 'LinkedIn',
        'youtube.com' => 'YouTube', 'youtu.be' => 'YouTube', 'youtube' => 'YouTube',
        'tiktok.com' => 'TikTok', 'tiktok' => 'TikTok',
        'pinterest.*' => 'Pinterest', 'pin.it' => 'Pinterest', 'com.pinterest' => 'Pinterest', 'pinterest' => 'Pinterest',
        'reddit.com' => 'Reddit', 'com.reddit.frontpage' => 'Reddit', 'reddit' => 'Reddit',
        'bsky.app' => 'Bluesky', 'bluesky' => 'Bluesky',
        'mastodon.social' => 'Mastodon', 'mastodon' => 'Mastodon',
        'whatsapp.com' => 'WhatsApp', 'wa.me' => 'WhatsApp', 'com.whatsapp' => 'WhatsApp', 'whatsapp' => 'WhatsApp',
        't.me' => 'Telegram', 'telegram.org' => 'Telegram', 'org.telegram.messenger' => 'Telegram', 'telegram' => 'Telegram',
        'discord.com' => 'Discord', 'discordapp.com' => 'Discord',
        'snapchat.com' => 'Snapchat',
        'tumblr.com' => 'Tumblr',
        'vk.com' => 'VK',
        'weibo.com' => 'Weibo',
        'quora.com' => 'Quora',
        'news.ycombinator.com' => 'Hacker News',
    ];

    /**
     * Agents qui ne sont pas comptés (morceaux d'expression, sans tenir compte de la casse) : robots et outils qui se
     * déclarent, dont tous les robots d'IA que note la fonction « Robots IA » (vérifié par les tests) et les services de
     * surveillance, qui demandent l'accueil toutes les minutes sans référent. S'y ajoute, dans pattern(), tout agent qui
     * ne se présente pas comme un navigateur (vide, curl, bibliothèque de programmation…). « cubot » est une marque de
     * téléphones, pas un robot ; une adresse web ou un e-mail dans l'agent signe un robot.
     */
    public const BOTS = [
        '(?<!cu)bot', 'crawl', 'spider', 'slurp', 'fetch', 'preview', 'archiver', 'headless', 'zgrab',
        'monitor', 'uptime', 'pingdom', 'statuscake', 'site24x7', 'synthetic', 'appinsights', 'healthcheck',
        'gtmetrix', 'lighthouse', 'pagespeed', 'ptst/',
        'mediapartners', 'google-', 'googleother', 'google favicon',
        '-user\b', 'anthropic-ai', 'cohere-ai', 'omgili', 'meta-external',
        'https?://', '@',
    ];

    /** Expression lue par index.php (cache/runtime.php) : un agent qui lui correspond n'est pas compté. */
    public static function pattern(): string
    {
        return '~^(?!mozilla/|opera/)|' . implode('|', self::BOTS) . '~i';
    }

    public static function dir(): string
    {
        return ECLAIR_DATA . '/ext/visits';
    }

    /**
     * Famille et nom d'une source notée : ['family' => 'ai'|'search'|'social'|'other'|'direct', 'name' => nom affiché].
     * La source entière est cherchée d'abord, puis ses domaines parents : le plus précis l'emporte, et un hôte qui ne fait
     * que contenir un nom connu (chatgpt.com.exemple.net, mon-chatgpt.com) reste un « autre site ».
     */
    public static function classify(string $source): array
    {
        static $index = null;
        if ($index === null) {
            $index = [];
            foreach (['ai' => self::AI, 'search' => self::SEARCH, 'social' => self::SOCIAL] as $family => $list) {
                foreach ($list as $pattern => $name) {
                    $index[(string) $pattern] ??= [$family, $name];
                }
            }
        }
        $s = (string) preg_replace('~^www\.~', '', trim(strtolower($source), '.'));
        if ($s === '') {
            return ['family' => 'direct', 'name' => ''];
        }
        $labels = explode('.', $s);
        $n = count($labels);
        for ($i = 0; $i < $n; $i++) {
            $rest = implode('.', array_slice($labels, $i));
            $hit = $index[$rest] ?? null;
            // « nom.* » : nom suivi d'une extension seule (.fr, .com) ou d'une extension de pays en deux parties (.co.uk, .com.br).
            if ($hit === null && $i < $n - 1 && preg_match('~^(?:[a-z]{2,}|(?:com?|org|net)\.[a-z]{2})$~', implode('.', array_slice($labels, $i + 1)))) {
                $hit = $index[$labels[$i] . '.*'] ?? null;
            }
            // Une entrée sans point (valeur de utm_source) ne vaut que pour la source entière, jamais pour une extension.
            if ($hit !== null && ($i === 0 || str_contains($rest, '.'))) {
                return ['family' => $hit[0], 'name' => $hit[1]];
            }
        }
        return ['family' => 'other', 'name' => $s];
    }

    /**
     * Arrivées des $days derniers jours (jours UTC, aujourd'hui compris), agrégées. Forme du tableau renvoyé, stable (elle
     * sert aussi au connecteur MCP) :
     *
     *   'days'     => int     période demandée, bornée de 1 à 400
     *   'from'     => string  premier jour de la période, « AAAA-MM-JJ »
     *   'to'       => string  dernier jour de la période (aujourd'hui), « AAAA-MM-JJ »
     *   'total'    => int     arrivées notées sur la période
     *   'families' => ['ai' => int, 'search' => int, 'social' => int, 'other' => int, 'direct' => int]
     *                         assistants IA, moteurs de recherche, réseaux sociaux, autres sites (et liens marqués par
     *                         utm_source), accès direct ou source inconnue (qui contient aussi des robots non déclarés)
     *   'ai'       => ['assistants' => [['name' => string, 'count' => int], …], 'pages' => [['path' => string, 'count' => int], …]]
     *                         arrivées depuis les assistants IA : par assistant, et pages d'arrivée les plus fréquentes
     *   'sources'  => [['name' => string, 'family' => string, 'count' => int], …]
     *                         sources nommées (« Google », « ChatGPT », « exemple.org »…), hors accès direct
     *   'pages'    => [['path' => string, 'count' => int, 'ai' => int], …]
     *                         pages d'arrivée toutes sources ; « ai » : dont arrivées depuis un assistant IA
     *   'by_day'   => ['AAAA-MM-JJ' => ['count' => int, 'ai' => int], …]   chaque jour de la période, du plus ancien au plus récent
     *   'capped'   => ['AAAA-MM-JJ', …]   jours où le journal a atteint son plafond : leur compte est incomplet
     *
     * Les listes sont triées de la plus fréquente à la moins fréquente (puis par ordre alphabétique) et bornées à 50 lignes.
     * Les journaux de plus de 13 mois sont effacés au passage.
     */
    public static function report(int $days, ?int $now = null): array
    {
        $now ??= time();
        $days = max(1, min(self::KEEP_DAYS, $days));
        $keep = gmdate('Y-m-d', $now - self::KEEP_DAYS * 86400);
        foreach (glob(self::dir() . '/[0-9][0-9][0-9][0-9]-[0-9][0-9]-[0-9][0-9].php') ?: [] as $file) {
            if (basename($file, '.php') < $keep) {
                @unlink($file);
            }
        }
        $out = ['days' => $days, 'from' => gmdate('Y-m-d', $now - ($days - 1) * 86400), 'to' => gmdate('Y-m-d', $now), 'total' => 0,
            'families' => array_fill_keys(self::FAMILIES, 0), 'ai' => ['assistants' => [], 'pages' => []], 'sources' => [], 'pages' => [], 'by_day' => [], 'capped' => []];
        // Nombre de clés distinctes borné : des sources inventées par milliers ne font pas grossir le rapport sans limite
        // (les totaux restent exacts, seules les listes ignorent alors les nouvelles venues).
        $add = static function (array &$map, string $key, int $max): void {
            if (isset($map[$key])) {
                $map[$key]++;
            } elseif (count($map) < $max) {
                $map[$key] = 1;
            }
        };
        $known = $sources = $assistants = $rawPages = $rawAiPages = [];
        for ($d = $days - 1; $d >= 0; $d--) {
            $day = gmdate('Y-m-d', $now - $d * 86400);
            $out['by_day'][$day] = ['count' => 0, 'ai' => 0];
            $file = self::dir() . '/' . $day . '.php';
            $h = @fopen($file, 'rb');
            if (!$h) {
                continue;
            }
            if ((int) @filesize($file) >= self::MAX_DAY) {
                $out['capped'][] = $day;
            }
            while (($line = fgets($h, 1024)) !== false) {
                // Ligne « heure, adresse, source » ; tout le reste (ligne de protection, ligne abîmée ou trop longue) est écarté.
                $p = explode("\t", rtrim($line, "\r\n"));
                if (count($p) !== 3 || !preg_match('~^(?:[01]\d|2[0-3])$~', $p[0]) || ($p[1][0] ?? '') !== '/' || !preg_match('~^[a-z0-9._-]{0,80}$~', $p[2])) {
                    continue;
                }
                $c = $known[$p[2]] ?? null;
                if ($c === null) {
                    $c = self::classify($p[2]);
                    if (count($known) < 5000) {
                        $known[$p[2]] = $c;
                    }
                }
                $out['total']++;
                $out['families'][$c['family']]++;
                $out['by_day'][$day]['count']++;
                $add($rawPages, $p[1], 20000);
                if ($c['family'] !== 'direct') {
                    $add($sources, $c['family'] . "\t" . $c['name'], 5000);
                }
                if ($c['family'] === 'ai') {
                    $out['by_day'][$day]['ai']++;
                    $assistants[$c['name']] = ($assistants[$c['name']] ?? 0) + 1;
                    $add($rawAiPages, $p[1], 20000);
                }
            }
            fclose($h);
        }
        // Adresses notées telles que reçues : décodées et ramenées au chemin du site une fois le compte fait.
        $pages = $aiPages = [];
        foreach ($rawPages as $raw => $count) {
            $path = self::path((string) $raw);
            $pages[$path] = ($pages[$path] ?? 0) + $count;
            if (isset($rawAiPages[$raw])) {
                $aiPages[$path] = ($aiPages[$path] ?? 0) + $rawAiPages[$raw];
            }
        }
        $top = static function (array $map): array {
            uksort($map, static fn ($a, $b) => [$map[$b], (string) $a] <=> [$map[$a], (string) $b]);
            return array_slice($map, 0, self::TOP, true);
        };
        foreach ($top($assistants) as $name => $count) {
            $out['ai']['assistants'][] = ['name' => (string) $name, 'count' => $count];
        }
        foreach ($top($aiPages) as $path => $count) {
            $out['ai']['pages'][] = ['path' => (string) $path, 'count' => $count];
        }
        foreach ($top($sources) as $key => $count) {
            [$family, $name] = explode("\t", (string) $key, 2);
            $out['sources'][] = ['name' => $name, 'family' => $family, 'count' => $count];
        }
        foreach ($top($pages) as $path => $count) {
            $out['pages'][] = ['path' => (string) $path, 'count' => $count, 'ai' => $aiPages[$path] ?? 0];
        }
        return $out;
    }

    /**
     * Adresse notée → chemin lisible du site : décodé, sans le dossier d'installation, borné, sans caractère de contrôle,
     * et toujours une adresse de ce site (jamais « //ailleurs » ni « /\ailleurs », que les navigateurs lisent comme un autre domaine).
     */
    public static function path(string $raw): string
    {
        $path = mb_scrub(rawurldecode($raw), 'UTF-8');
        $base = rtrim(Req::base(), '/');
        if ($base !== '' && ($path === $base || str_starts_with($path, $base . '/'))) {
            $path = substr($path, strlen($base));
        }
        $path = (string) preg_replace('~[\x00-\x1f\x7f\\\\]~u', '', mb_substr($path, 0, 200));
        return '/' . ltrim($path, '/');
    }
}
