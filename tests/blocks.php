<?php
// SPDX-License-Identifier: AGPL-3.0-only
// Copyright (c) 2026 Thierry Gustin
/**
 * Blocs de vitrine (témoignages, tarifs, galerie, étapes, chiffres clés), inclus par tests/run.php : normalisation
 * (limites, XSS, liens piégés, blocs vides), rendu sémantique sans donnée structurée, styles insérés seulement dans les
 * pages qui contiennent le bloc, versions Markdown, analyse, puis aller-retour par l'enregistrement sur un vrai site.
 */
declare(strict_types=1);

use Eclair\AdminStrings;
use Eclair\Analyzer;
use Eclair\Blocks;
use Eclair\Design;
use Eclair\Markdown;
use Eclair\Theme;

/* ─────────────────────────── Normalisation ─────────────────────────── */
section('Blocs de vitrine : normalisation');
$showcase = ['testimonials', 'pricing', 'gallery', 'steps', 'stats'];
check('cinq blocs du noyau, avec leur nombre d’éléments au plus', array_diff($showcase, Blocks::TYPES) === []
    && Blocks::SHOWCASE === ['testimonials' => 12, 'pricing' => 6, 'gallery' => 24, 'steps' => 12, 'stats' => 8]);
$many = static fn (array $item, int $n): array => array_fill(0, $n, $item);
$full = Blocks::normalize([
    ['type' => 'testimonials', 'title' => str_repeat('t', 300), 'items' => $many(['text' => 'Bien.', 'name' => str_repeat('n', 200), 'role' => str_repeat('r', 200)], 20)],
    ['type' => 'pricing', 'title' => '', 'items' => $many(['name' => str_repeat('n', 100), 'price' => str_repeat('9', 100), 'period' => str_repeat('p', 100), 'text' => '',
        'features' => array_fill(0, 20, str_repeat('f', 300)), 'button' => str_repeat('b', 100), 'url' => '/contact', 'featured' => 1], 20)],
    ['type' => 'gallery', 'title' => '', 'items' => $many(['media' => 'abc123', 'alt' => str_repeat('a', 400), 'caption' => ''], 40)],
    ['type' => 'steps', 'title' => '', 'items' => $many(['title' => str_repeat('s', 200), 'text' => 'Texte.'], 20)],
    ['type' => 'stats', 'title' => '', 'items' => $many(['value' => str_repeat('1', 60), 'label' => str_repeat('l', 200)], 20)],
]);
check('nombre d’éléments borné : 12 témoignages, 6 offres, 24 images, 12 étapes, 8 chiffres',
    array_map(fn ($b) => count($b['items']), $full) === [12, 6, 24, 12, 8], json_encode(array_map(fn ($b) => count($b['items']), $full)));
$len = static fn (string $s): int => mb_strlen($s);
check('longueurs bornées : titre de section, nom, fonction, offre, prix, période, points, bouton, texte alternatif, étape, valeur, libellé',
    $len($full[0]['title']) === 200 && $len($full[0]['items'][0]['name']) === 120 && $len($full[0]['items'][0]['role']) === 120
    && $len($full[1]['items'][0]['name']) === 80 && $len($full[1]['items'][0]['price']) === 40 && $len($full[1]['items'][0]['period']) === 40
    && count($full[1]['items'][0]['features']) === 12 && $len($full[1]['items'][0]['features'][0]) === 200 && $len($full[1]['items'][0]['button']) === 60
    && $len($full[2]['items'][0]['alt']) === 250 && $len($full[3]['items'][0]['title']) === 120
    && $len($full[4]['items'][0]['value']) === 24 && $len($full[4]['items'][0]['label']) === 80);
check('mise en avant : toujours un booléen', $full[1]['items'][0]['featured'] === true);

$evil = Blocks::normalize([
    ['type' => 'testimonials', 'title' => '<img src=x onerror=alert(1)>Avis', 'items' => [
        ['text' => 'Super <b>travail</b><script>alert(2)</script> <a href="javascript:alert(3)">ici</a> et <a href="/contact" onclick="alert(4)">là</a>', 'name' => '<i>Léa</i> Martin<script>x</script>', 'role' => '"><svg onload=alert(5)>'],
        ['text' => '<script>alert(6)</script>', 'name' => 'Sans texte'],
        ['text' => 'Sans nom', 'name' => '   '],
        'pas un élément', 42, null]],
    ['type' => 'pricing', 'title' => 'Tarifs', 'items' => [
        ['name' => 'Pro<script>alert(7)</script>', 'price' => '49 €', 'period' => '/ mois', 'text' => '<iframe src="https://evil.example"></iframe>Offre <em>complète</em>',
            'features' => ['<b>Un</b> site', '', ['tableau'], '<a href="javascript:alert(8)">Support</a>'], 'button' => 'Choisir', 'url' => 'javascript:alert(9)', 'featured' => true],
        ['name' => 'Lien piégé', 'price' => '9 €', 'button' => 'Voir', 'url' => '/\\evil.example'],
        ['name' => 'Lien encodé', 'price' => '9 €', 'button' => 'Voir', 'url' => 'java&#x09;script:alert(10)'],
        ['name' => 'Lien sûr', 'price' => '9 €', 'button' => 'Voir', 'url' => 'https://ok.example/a?b=1', 'features' => 'Un seul point'],
        ['name' => 'Sans prix', 'price' => ''], ['name' => '', 'price' => '9 €']]],
    ['type' => 'gallery', 'title' => '', 'items' => [['media' => '../../data/users', 'alt' => '<b>Texte</b> alternatif', 'caption' => '<a href="data:text/html,x">Légende</a>'], ['media' => ['x']], ['media' => '']]],
    ['type' => 'steps', 'title' => '', 'items' => [['title' => 'Un<script>alert(11)</script>', 'text' => ''], ['title' => '', 'text' => 'Deux <strong>mots</strong>'], ['title' => '', 'text' => ' ']]],
    ['type' => 'stats', 'title' => '', 'items' => [['value' => '1 200<script>alert(12)</script>', 'label' => '<u>clients</u>'], ['value' => '98 %', 'label' => ''], ['value' => '', 'label' => 'seul']]],
]);
$flat = (string) json_encode($evil, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
check('XSS : aucune balise ni gestionnaire dangereux gardé', !preg_match('~<script|<img|<svg|<iframe|onerror|onclick|onload|javascript:|data:text~i', $flat), $flat);
check('témoignages : texte enrichi en liste blanche, lien dangereux retiré, lien sûr gardé',
    $evil[0]['items'][0]['text'] === 'Super <strong>travail</strong> ici et <a href="/contact">là</a>', $evil[0]['items'][0]['text']);
// Un champ en texte brut perd ses balises (strip_tags) : le contenu d'un <script> y devient du texte inerte, échappé au rendu.
check('témoignages : nom et fonction en texte brut, éléments sans texte ou sans nom écartés', count($evil[0]['items']) === 1
    && $evil[0]['items'][0]['name'] === 'Léa Martinx' && !str_contains($evil[0]['items'][0]['role'], '<') && $evil[0]['title'] === 'Avis', json_encode($evil[0]));
check('tarifs : offres sans nom ou sans prix écartées, points en texte brut sans vide', array_column($evil[1]['items'], 'name') === ['Proalert(7)', 'Lien piégé', 'Lien encodé', 'Lien sûr']
    && $evil[1]['items'][0]['features'] === ['Un site', 'Support'] && $evil[1]['items'][0]['text'] === 'Offre <em>complète</em>' && $evil[1]['items'][3]['features'] === ['Un seul point'],
    json_encode($evil[1]));
check('tarifs : adresses piégées vidées (javascript:, entité, « /\\hôte »), adresse sûre gardée', array_column($evil[1]['items'], 'url') === ['', '', '', 'https://ok.example/a?b=1'],
    json_encode(array_column($evil[1]['items'], 'url')));
check('galerie : média réduit à son identifiant, texte alternatif brut, légende assainie, images sans média écartées',
    $evil[2]['items'] === [['media' => 'datausers', 'alt' => 'Texte alternatif', 'caption' => 'Légende']], json_encode($evil[2]));
check('étapes : titre ou texte suffit, étape vide écartée', $evil[3]['items'] === [['title' => 'Unalert(11)', 'text' => ''], ['title' => '', 'text' => 'Deux <strong>mots</strong>']], json_encode($evil[3]));
check('chiffres : valeur et libellé requis, texte brut', $evil[4]['items'] === [['value' => '1 200alert(12)', 'label' => 'clients']], json_encode($evil[4]));

$empty = Blocks::normalize([
    ['type' => 'testimonials', 'title' => 'Titre seul'],
    ['type' => 'testimonials', 'items' => 'pas une liste'],
    ['type' => 'pricing', 'items' => [['name' => 'Sans prix']]],
    ['type' => 'gallery', 'items' => [['alt' => 'sans média']]],
    ['type' => 'steps', 'title' => 'Une seule étape', 'items' => [['title' => 'Seule', 'text' => 'Texte']]],
    ['type' => 'stats', 'items' => [[], ['value' => ' ', 'label' => ' ']]],
    ['type' => 'stats'],
]);
check('bloc vide ou invalide écarté comme les autres (jamais conservé), une seule étape ne fait pas un bloc', $empty === [], json_encode($empty));
check('aperçu d’édition : un bloc incomplet garde sa place sous forme de repère', Blocks::edit([['type' => 'steps', 'items' => [['title' => 'Seule']]], ['type' => 'gallery']])
    === [['type' => 'empty', 'of' => 'steps', 'level' => 2], ['type' => 'empty', 'of' => 'gallery', 'level' => 2]]);

/* ─────────────────────────── Rendu ─────────────────────────── */
section('Blocs de vitrine : rendu, texte, Markdown');
$demo = Blocks::normalize([
    ['type' => 'testimonials', 'title' => 'Ils nous font confiance', 'items' => [
        ['text' => 'Un travail <strong>soigné</strong>, voir <a href="/realisations">le chantier</a>.', 'name' => 'Léa & Marc "Dupont"', 'role' => 'Gérants, Café des Halles'],
        ['text' => 'Parfait.', 'name' => 'Sophie Bernard', 'role' => '']]],
    ['type' => 'pricing', 'title' => 'Ils nous font confiance', 'items' => [
        ['name' => 'Essentiel', 'price' => '49 €', 'period' => '/ mois', 'text' => 'Pour <em>démarrer</em>.', 'features' => ['Un site', 'Support par e-mail'], 'button' => 'Choisir', 'url' => '/contact', 'featured' => false],
        ['name' => 'Pro', 'price' => 'Sur devis', 'period' => '', 'text' => '', 'features' => [], 'button' => 'Nous écrire', 'url' => 'https://ok.example/devis', 'featured' => true],
        ['name' => 'Sans bouton', 'price' => '0 €', 'button' => 'Libellé sans adresse', 'url' => '']]],
    ['type' => 'gallery', 'title' => 'Réalisations', 'items' => [['media' => 'inconnu1', 'alt' => '', 'caption' => 'Une <em>légende</em> zébrée']]],
    ['type' => 'steps', 'title' => '', 'items' => [['title' => 'Premier échange', 'text' => 'On <strong>écoute</strong>.'], ['title' => '', 'text' => 'Devis sous 48 h.'], ['title' => 'Pose', 'text' => '']]],
    ['type' => 'stats', 'title' => 'En chiffres', 'items' => [['value' => '1 200', 'label' => 'meubles livrés'], ['value' => '98 %', 'label' => 'de clients ravis']]],
]);
$html = Blocks::html($demo, ['lang' => 'fr']);
$contact = e(path_to('/contact')); // lien interne : préfixé du dossier d'installation (ici, celui du script de test)
check('témoignages : figure, blockquote et figcaption, nom échappé', str_contains($html, '<section class="showcase testimonials"><h2 id="ils-nous-font-confiance">Ils nous font confiance</h2>')
    && str_contains($html, '<figure class="feature testimonial"><blockquote><p>' . Blocks::rich('Un travail <strong>soigné</strong>, voir <a href="/realisations">le chantier</a>.') . '</p></blockquote>'
        . '<figcaption><strong>Léa &amp; Marc &quot;Dupont&quot;</strong><br><span>Gérants, Café des Halles</span></figcaption></figure>')
    && str_contains($html, '<figcaption><strong>Sophie Bernard</strong></figcaption>'), $html);
check('titres : H2 pour la section (ancre unique), H3 pour les offres et les étapes', str_contains($html, '<section class="showcase pricing"><h2 id="ils-nous-font-confiance-2">')
    && str_contains($html, '<h3>Essentiel</h3>') && str_contains($html, '<li class="step"><h3>Premier échange</h3>') && str_contains($html, '<h2 id="en-chiffres">En chiffres</h2>')
    && !preg_match('~<h[14]~', $html) && str_contains($html, '<section class="showcase steps"><ol'));
check('tarifs : prix, période, liste des points, bouton seulement s’il a une adresse, offre mise en avant',
    str_contains($html, '<div class="feature plan"><h3>Essentiel</h3><p class="plan-price"><strong>49 €</strong> <span>/ mois</span></p><p>Pour <em>démarrer</em>.</p><ul><li>Un site</li><li>Support par e-mail</li></ul>'
        . '<p class="btns"><a class="btn btn-secondary" href="' . $contact . '">Choisir</a></p></div>')
    && str_contains($html, '<div class="feature plan plan-featured"><h3>Pro</h3><p class="plan-price"><strong>Sur devis</strong></p><p class="btns"><a class="btn btn-primary" href="https://ok.example/devis">Nous écrire</a></p></div>')
    && str_contains($html, '<h3>Sans bouton</h3><p class="plan-price"><strong>0 €</strong></p></div>') && !str_contains($html, 'Libellé sans adresse'), $html);
check('étapes : liste ordonnée ; chiffres : liste ; rôle de liste gardé sans puces', str_contains($html, '<ol class="showcase-items" role="list"><li class="step"><h3>Premier échange</h3><p>On <strong>écoute</strong>.</p></li>'
    . '<li class="step"><p>Devis sous 48 h.</p></li><li class="step"><h3>Pose</h3></li></ol>')
    && str_contains($html, '<ul class="showcase-items" role="list"><li><strong>1 200</strong> <span>meubles livrés</span></li><li><strong>98 %</strong> <span>de clients ravis</span></li></ul>'), $html);
check('galerie dont l’image n’existe plus : rien n’est affiché', !str_contains($html, 'showcase gallery') && Blocks::html([$demo[2]], ['lang' => 'fr']) === '');
check('aucune donnée structurée (ni Review, ni AggregateRating, ni HowTo), aucun script, style ou repère d’édition',
    !preg_match('~ld\+json|itemscope|itemprop|itemtype|schema\.org|Review|AggregateRating|HowTo|<script|<style|\sstyle=|data-e[bf]|data-rich~', $html), $html);
$edit = Blocks::html($demo, ['lang' => 'fr', 'edit' => true]);
check('mode Visuel : chaque champ porte son chemin, texte enrichi signalé', substr_count($edit, 'data-eb="') === 5 && str_contains($edit, '<p data-ef="items.0.text" data-rich>')
    && str_contains($edit, '<strong data-ef="items.0.name">') && str_contains($edit, '<li data-ef="items.0.features.1">Support par e-mail</li>') && str_contains($edit, 'data-ef="items.1.button">Nous écrire</a>')
    && str_contains($edit, '<strong data-ef="items.1.value">98 %</strong>') && str_contains($edit, '<div data-eb="2" class="eb-empty" data-et="gallery"></div>')
    && str_contains($edit, '<h2 id="en-chiffres" data-ef="title">'), $edit);
check('rendu public identique après un rendu d’édition', Blocks::html($demo, ['lang' => 'fr']) === $html);

$text = Blocks::text($demo);
check('texte de recherche : tout le contenu des blocs, sans balise', !str_contains($text, '<') && array_filter(['Ils nous font confiance', 'Un travail soigné, voir le chantier.',
    'Léa & Marc "Dupont" Gérants, Café des Halles', 'Essentiel 49 € / mois Pour démarrer. Un site Support par e-mail', 'Pro Sur devis', 'Réalisations Une légende zébrée',
    'Premier échange On écoute. Devis sous 48 h. Pose', 'En chiffres 1 200 meubles livrés 98 % de clients ravis'], fn ($s) => !str_contains($text, $s)) === [], $text);
check('texte : ni adresse, ni libellé de bouton, ni identifiant de média', !preg_match('~/contact|ok\.example|Choisir|Nous écrire|inconnu1~', $text));
check('liens comptés (bouton des offres, liens du texte enrichi)', Blocks::links($demo) === ['/contact', 'https://ok.example/devis', '/realisations'], json_encode(Blocks::links($demo)));
check('médias utilisés : images de la galerie comprises', Blocks::media($demo) === ['inconnu1']
    && Blocks::media(Blocks::normalize([['type' => 'gallery', 'items' => [['media' => 'a1'], ['media' => 'b2'], ['media' => 'a1']]], ['type' => 'image', 'media' => 'c3']])) === ['a1', 'b2', 'c3']);

$md = Blocks::markdown($demo, 'fr');
check('Markdown public : témoignage en citation signée', str_contains($md, "## Ils nous font confiance\n\n> Un travail **soigné**, voir [le chantier](") && str_contains($md, "\n>\n> — Léa & Marc \"Dupont\", Gérants, Café des Halles")
    && str_contains($md, "> Parfait.\n>\n> — Sophie Bernard\n"), $md);
check('Markdown public : offres titrées, points en liste, lien du bouton', str_contains($md, "### Essentiel — 49 € / mois\n\nPour *démarrer*.\n\n- Un site\n- Support par e-mail\n\n[Choisir](")
    && str_contains($md, "### Pro — Sur devis\n\n[Nous écrire](https://ok.example/devis)") && str_contains($md, "### Sans bouton — 0 €\n"), $md);
check('Markdown public : étapes numérotées, chiffres en liste', str_contains($md, "1. **Premier échange** — On **écoute**.\n2. Devis sous 48 h.\n3. **Pose**\n")
    && str_contains($md, "## En chiffres\n\n- **1 200** meubles livrés\n- **98 %** de clients ravis\n"), $md);
check('Markdown public : aucune balise, galerie sans image passée sous silence', !str_contains($md, '<') && !str_contains($md, 'Réalisations'), $md);
$trap = Blocks::markdown(Blocks::normalize([['type' => 'stats', 'items' => [['value' => '[x](javascript:alert(1))', 'label' => '<img src=x onerror=alert(1)>`code`']]],
    ['type' => 'steps', 'items' => [['title' => '![a](https://evil.example/p.png)', 'text' => 'ok'], ['title' => 'Deux', 'text' => '']]]]), 'fr');
check('Markdown public : syntaxe neutralisée dans les champs en texte brut (crochets échappés, aucune balise)', !preg_match('~(?<!\\\\)[\[\]]|<~', $trap)
    && str_contains($trap, '- **\\[x\\](javascript:alert(1))**') && str_contains($trap, '1. **!\\[a\\](https://evil.example/p.png)** — ok'), $trap);

$ai = Markdown::fromBlocks($demo);
check('Markdown de l’assistant : chaque bloc signalé avec son contenu', str_contains($ai, "[Témoignages : Ils nous font confiance]\n- « Un travail **soigné**, voir [le chantier](")
    && str_contains($ai, ' » — Sophie Bernard') && str_contains($ai, "[Tarifs : Ils nous font confiance]\n- Essentiel : 49 € / mois — Pour *démarrer*.\n  - Un site\n  - Support par e-mail\n  [Choisir](/contact)")
    && str_contains($ai, '- Pro : Sur devis ★') && str_contains($ai, "[Galerie : Réalisations]\n- ![](media:inconnu1) Une *légende* zébrée")
    && str_contains($ai, "[Étapes]\n1. Premier échange — On **écoute**.\n2. Devis sous 48 h.\n3. Pose") && str_contains($ai, "[Chiffres clés : En chiffres]\n- 1 200 : meubles livrés\n- 98 % : de clients ravis"), $ai);

/* ─────────────────────────── Styles par page ─────────────────────────── */
section('Blocs de vitrine : styles seulement dans les pages qui les contiennent');
$sheet = (string) file_get_contents(ECLAIR_ROOT . '/app/theme/blocks.css');
preg_match_all('~/\*@([a-z]+)\*/(.*?)/\*@\*/~s', $sheet, $cm);
$chunks = array_combine($cm[1], $cm[2]);
$piece = static fn (string ...$names): string => Theme::minify(implode('', array_map(fn ($n) => $chunks[$n], $names)));
check('blocks.css : un morceau « base » et un par bloc de vitrine', array_keys($chunks) === array_merge(['base'], array_keys(Blocks::SHOWCASE)), implode(' ', array_keys($chunks)));
$rules = Theme::minify(implode('', $chunks));
preg_match_all('~var\((--[a-z-]+)~', $rules, $vars);
$allowed = ['--bg', '--bg-soft', '--card', '--text', '--muted', '--line', '--accent', '--on-accent', '--link-c', '--radius', '--shadow', '--font', '--font-head', '--hw', '--btn-r'];
check('blocks.css : seulement les variables du thème', array_diff(array_unique($vars[1]), $allowed) === [], implode(' ', array_diff(array_unique($vars[1]), $allowed)));
check('blocks.css : aucune couleur en dur, ressource externe, animation ni transition', !preg_match('~#[0-9a-f]{3,8}\b|rgba?\(|hsla?\(|url\(|@import|@font-face|animation|transition|@keyframes~i', $rules), $rules);
Theme::withBlocks([]);
$plain = Theme::css();
Theme::withBlocks(Blocks::normalize([['type' => 'paragraph', 'text' => 'Texte'], ['type' => 'features', 'items' => [['title' => 'Atout']]], ['type' => 'faq', 'items' => [['q' => 'Q ?', 'a' => 'R']]]]));
check('page sans bloc de vitrine : CSS identique à l’octet', Theme::css() === $plain && !str_contains($plain, 'showcase') && !str_contains($plain, '.testimonial') && !str_contains($plain, '.plan'));
Theme::withBlocks([$demo[0]]);
$one = Theme::css();
check('page avec des témoignages : « base » et ce seul morceau', $one !== $plain && str_replace($piece('base', 'testimonials'), '', $one) === $plain && strlen($one) === strlen($plain) + strlen($piece('base', 'testimonials'))
    && !str_contains($one, '.plan') && !str_contains($one, '.step') && !str_contains($one, '.stats') && !str_contains($one, '/*@'), (string) (strlen($one) - strlen($plain)));
Theme::withBlocks(array_reverse($demo));
$all = Theme::css();
check('page avec les cinq blocs : les cinq morceaux, une fois chacun, dans un ordre stable', str_replace($piece('base', ...array_keys(Blocks::SHOWCASE)), '', $all) === $plain
    && substr_count($all, '.content>.showcase{') === 1 && strlen($all) - strlen($plain) < 3600, (string) (strlen($all) - strlen($plain)));
check('ces styles viennent juste après le thème de base, avant tout le reste', str_contains($all, '@media print{.site-header,.site-footer,.toc,.related,.edit-fab,.buy{display:none}body{font-size:12pt}}.content>.showcase{grid-column:wide}'));
Theme::preview(['theme' => 'editorial']);
Theme::withBlocks([$demo[4]]);
$preset = Theme::css();
check('thème classique : morceau placé avant le thème choisi, qui peut l’habiller', strpos($preset, '.stats li strong{') !== false && strpos($preset, '.stats li strong{') < strpos($preset, '.site-header{border-bottom:3px double'));
Theme::preview(['direction' => Design::find('nocturne')]);
$directed = Theme::css();
check('direction artistique : morceau présent, avant les variables de la direction', strpos($directed, '.stats li strong{') !== false && strpos($directed, '.stats li strong{') < strpos($directed, ':root{--bg:#0f1724')
    && !str_contains($directed, '.testimonial'));
Theme::withBlocks([]);
check('direction artistique, page sans bloc de vitrine : rien d’ajouté', !str_contains(Theme::css(), 'showcase'));
Theme::preview([]);
check('retour à l’état initial : CSS d’origine', Theme::css() === $plain);

/* ─────────────────────────── Analyse et interface ─────────────────────────── */
section('Blocs de vitrine : analyse SEO/GEO, textes de l’éditeur');
$label = static fn (array $a, string $needle): ?array => array_values(array_filter($a['checks'], fn ($c) => str_contains($c['label'], $needle)))[0] ?? null;
$item = static fn (array $blocks, string $type = 'page'): array => ['type' => $type, 'lang' => 'fr', 'title' => 'Nos tarifs et nos réalisations', 'status' => 'draft', 'slug' => 'tarifs',
    'summary' => '', 'seo' => ['title' => '', 'description' => '', 'keyword' => '', 'canonical' => '', 'noindex' => false], 'author' => '', 'blocks' => $blocks];
$a = Analyzer::run($item($demo));
check('analyse : mots des blocs comptés, page de vitrine jugée sur 150 mots', $a['words'] === word_count($text) && $a['words'] > 40 && $label($a, 'recommandé : 150 et plus') !== null, (string) $a['words']);
check('analyse : étapes, offres et chiffres valent des listes faciles à extraire', ($label($a, 'Listes ou tableaux')['status'] ?? '') === 'good'
    && ($label(Analyzer::run($item([$demo[0]])), 'Listes ou tableaux')['status'] ?? '') === 'ok');
check('analyse : chiffres concrets reconnus dans les chiffres clés', ($label(Analyzer::run($item([$demo[4]])), 'Chiffres concrets')['status'] ?? '') === 'good');
check('analyse : image de galerie sans texte alternatif signalée comme une image', ($label($a, 'sans texte alternatif')['label'] ?? '') === '1 image(s) sans texte alternatif.' && $label($a, 'sans texte alternatif')['status'] === 'bad'
    && $label(Analyzer::run($item([$demo[0], $demo[1]])), 'texte alternatif') === null, json_encode($label($a, 'texte alternatif')));
$alt = $demo[2];
$alt['items'][0]['alt'] = 'Bibliothèque en chêne';
check('analyse : image de galerie décrite acceptée', ($label(Analyzer::run($item([$alt])), 'texte alternatif')['status'] ?? '') === 'good');
check('analyse : liens des offres et des témoignages comptés (2 internes, 1 externe)', ($label(Analyzer::run($item($demo, 'post')), 'lien(s) interne(s)')['label'] ?? '') === '2 lien(s) interne(s) : relie tes pages entre elles (maillage).'
    && ($label(Analyzer::run($item($demo, 'post')), 'source externe')['status'] ?? '') === 'good', json_encode($label(Analyzer::run($item($demo, 'post')), 'lien(s) interne(s)')));
check('analyse : les boutons des offres ne comptent pas comme une forêt d’appels à l’action', ($label($a, 'Appels à l’action')['status'] ?? '') === 'good');

$js = AdminStrings::js();
$wanted = ['Témoignages', 'Avis de clients, avec leur nom', 'Tarifs', 'Offres, prix et points inclus', 'Étapes', 'Déroulé numéroté, pas à pas', 'Chiffres clés', 'Quelques nombres qui comptent',
    'Galerie', 'Grille d’images de la médiathèque', 'Ajouter un témoignage', 'Témoignage…', 'Fonction ou entreprise (facultatif)', 'Ajouter une offre', 'Nom de l’offre', 'Prix (ex. : 49 €)',
    'Période (ex. : / mois)', 'Description courte', 'Points inclus, un par ligne', 'Mettre cette offre en avant', 'Ajouter une étape', 'Titre de l’étape', 'Ajouter un chiffre', 'Valeur (ex. : 1 200)', 'Libellé'];
check('éditeur : les textes des cinq blocs sont fournis au JavaScript', array_diff($wanted, array_keys($js)) === [], implode(' | ', array_diff($wanted, array_keys($js))));
$editor = (string) file_get_contents(ECLAIR_ROOT . '/assets/admin/editor.js');
preg_match_all("~\\bt\\('((?:[^'\\\\]|\\\\.)*)'\\)~u", $editor, $calls);
$unknown = array_values(array_diff(array_unique(array_map('stripslashes', $calls[1])), array_keys($js)));
check('éditeur : chaque texte t(…) du script a sa traduction côté serveur', count($calls[1]) > 150 && $unknown === [], implode(' | ', array_slice($unknown, 0, 4)));
check('éditeur : les cinq blocs sont proposés (menu « / », mode Blocs et mode Visuel)', array_filter($showcase, fn ($type) => !preg_match('~\b' . $type . ':\s*\[~', $editor) || !str_contains($editor, "itemsBlock('" . $type . "'")) === []
    && str_contains($editor, 'a|text|bio|caption'));
foreach (['en', 'es', 'de', 'it', 'pt', 'zh'] as $lang) {
    Eclair\I18n::setLang($lang);
    $same = array_filter($wanted, fn ($fr) => t($fr) === $fr && $fr !== 'Galerie'); // « Galerie » se dit aussi Galerie en allemand
    check("$lang : textes des blocs de vitrine traduits", $same === [], implode(' | ', $same));
}
Eclair\I18n::setLang('fr');
$schema = json_decode((string) file_get_contents(dirname(__DIR__) . '/docs/schemas/content.schema.json'), true);
$core = $schema['properties']['blocks']['items']['oneOf'][0] ?? [];
check('schéma du contenu : mêmes blocs du noyau que le code, limites des blocs de vitrine', ($core['properties']['type']['enum'] ?? null) === Blocks::TYPES
    && array_map(fn ($type) => $schema['$defs'][$type]['properties']['items']['maxItems'] ?? 0, $showcase) === array_values(Blocks::SHOWCASE)
    && ($schema['$defs']['steps']['properties']['items']['minItems'] ?? 0) === 2);

/* ─────────────────────────── Sur un vrai site ─────────────────────────── */
(static function (array $argv) use ($piece, $showcase): void {
    if (in_array('--unit', $argv, true)) {
        return;
    }
    section('Blocs de vitrine : enregistrement, page publique, exports, éditeur (intégration HTTP)');
    [$copy, $port, $server] = serve('blocks');
    try {
        $c = client($port);
        $form = $c->req('GET', '/');
        $c->req('POST', '/', $c->token($form['body']) + ['ui' => 'fr', 'site_name' => 'Atelier Blocs', 'site_tagline' => 'Test', 'site_lang' => 'fr', 'site_type' => 'business',
            'user_name' => 'Camille Test', 'user_email' => 'camille@example.com', 'user_pass' => 'Un-mot-de-passe-solide', 'index' => '1', 'ai' => 'open', 'admin_path' => 'gestion'], ['Accept: application/json']);
        $c->login('camille@example.com', 'Un-mot-de-passe-solide');
        preg_match('/"csrf":"([a-f0-9]+)"/', $c->req('GET', '/gestion/')['body'], $m);
        $csrf = $m[1] ?? '';
        $json = ['Accept: application/json', 'Content-Type: application/json', 'X-CSRF-Token: ' . $csrf];
        $post = static fn (string $path, array $data): array => (array) json_decode($c->req('POST', $path, (string) json_encode($data), $json)['body'], true);
        $style = static fn (string $body): string => preg_match('~<style>(.*?)</style>~s', $body, $s) ? $s[1] : '';
        $scripts = static fn (string $body): int => (int) preg_match_all('~<script\b~', $body);

        // Avant : le CSS et les scripts d'une page ordinaire, pour comparer après l'arrivée des blocs.
        $v = client($port);
        $homeBefore = $v->req('GET', '/');
        $contactBefore = $v->req('GET', '/contact');

        $upload = static function (string $name, string $alt, int $w, int $h) use ($port, $c, $csrf): string {
            $img = imagecreatetruecolor($w, $h);
            imagefilledrectangle($img, 0, 0, $w - 1, $h - 1, (int) imagecolorallocate($img, 180, 120, 60));
            $tmp = (string) tempnam(sys_get_temp_dir(), 'blk');
            imagejpeg($img, $tmp, 80);
            $ch = curl_init('http://127.0.0.1:' . $port . '/gestion/api/media/upload');
            curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $c->jar, CURLOPT_COOKIEJAR => $c->jar, CURLOPT_PROXY => '',
                CURLOPT_HTTPHEADER => ['Accept: application/json', 'X-CSRF-Token: ' . $csrf], CURLOPT_POSTFIELDS => ['file' => new CURLFile($tmp, 'image/jpeg', $name), 'alt' => $alt]]);
            $res = json_decode((string) curl_exec($ch), true);
            @unlink($tmp);
            return (string) ($res['media']['id'] ?? '');
        };
        $gd = function_exists('imagecreatetruecolor') && function_exists('imagejpeg');
        $m1 = $gd ? $upload('atelier.jpg', 'Atelier de menuiserie', 1200, 800) : '';
        $m2 = $gd ? $upload('etabli.jpg', '', 800, 1200) : '';
        check('images envoyées dans la médiathèque', !$gd || ($m1 !== '' && $m2 !== ''));

        $blocks = [
            ['type' => 'paragraph', 'text' => 'Bienvenue à l’atelier.'],
            ['type' => 'stats', 'title' => '', 'items' => [['value' => '1 200', 'label' => 'meubles zinzolins livrés'], ['value' => '', 'label' => 'incomplet']]],
            ['type' => 'steps', 'title' => 'Comment ça se passe', 'items' => [['title' => 'Échange', 'text' => 'On <b>écoute</b>.'], ['title' => 'Pose', 'text' => '']]],
            ['type' => 'testimonials', 'title' => 'Avis', 'items' => [['text' => 'Un travail soigné<script>alert(1)</script>.', 'name' => 'Léa Martin', 'role' => 'Nantes']]],
            ['type' => 'pricing', 'title' => 'Tarifs', 'items' => [
                ['name' => 'Étagère', 'price' => '490 €', 'period' => 'à partir de', 'text' => 'Pour une alcôve.', 'features' => ['Pose comprise', ''], 'button' => 'Demander un devis', 'url' => '/contact', 'featured' => true],
                ['name' => 'Piège', 'price' => '1 €', 'button' => 'Cliquer', 'url' => 'javascript:alert(2)']]],
            ['type' => 'gallery', 'title' => 'Réalisations', 'items' => [['media' => $m1, 'alt' => '', 'caption' => 'L’atelier'], ['media' => $m2, 'alt' => 'Établi en hêtre', 'caption' => ''], ['media' => 'absent99', 'alt' => 'x']]],
            ['type' => 'steps', 'title' => 'Bloc écarté', 'items' => [['title' => 'Une seule étape', 'text' => '']]],
        ];
        $saved = $post('/gestion/api/save', ['type' => 'page', 'title' => 'Vitrine', 'slug' => 'vitrine', 'status' => 'published', 'blocks' => $blocks]);
        $id = (string) ($saved['item']['id'] ?? '');
        $kept = $saved['item']['blocks'] ?? [];
        check('enregistrement : blocs normalisés, bloc invalide et éléments incomplets écartés', $id !== '' && array_column($kept, 'type') === ['paragraph', 'stats', 'steps', 'testimonials', 'pricing', 'gallery']
            && count($kept[1]['items']) === 1 && $kept[2]['items'][0]['text'] === 'On <strong>écoute</strong>.' && $kept[3]['items'][0]['text'] === 'Un travail soigné.'
            && $kept[4]['items'][0]['features'] === ['Pose comprise'] && $kept[4]['items'][1]['url'] === '' && count($kept[5]['items']) === ($gd ? 3 : 1), json_encode($kept));
        $again = $post('/gestion/api/save', ['id' => $id, 'type' => 'page', 'title' => 'Vitrine', 'slug' => 'vitrine', 'status' => 'published', 'blocks' => $kept]);
        check('aller-retour : ré-enregistrés tels quels, les blocs ne changent plus', ($again['item']['blocks'] ?? null) === $kept);
        $stored = json_decode(Eclair\Store::strip((string) file_get_contents($copy . '/data/content/' . $id . '.php')), true);
        check('sur le disque : les mêmes blocs', ($stored['blocks'] ?? null) === $kept);

        // Page publique.
        $page = $v->req('GET', '/vitrine');
        $body = $page['body'];
        check('page publique : les cinq sections, dans l’ordre', $page['status'] === 200 && preg_match_all('~<section class="showcase ([a-z]+)">~', $body, $sm)
            && $sm[1] === array_merge(['stats', 'steps', 'testimonials', 'pricing'], $gd ? ['gallery'] : []), json_encode($sm[1] ?? null));
        check('page publique : ni script injecté, ni lien piégé, ni repère d’édition, ni style en ligne', !preg_match('~alert\(|javascript:|data-e[bf]|\sstyle="~', $body)
            && str_contains($body, '<h3>Piège</h3><p class="plan-price"><strong>1 €</strong></p></div>'));
        if ($gd) {
            preg_match('~<section class="showcase gallery">.*?</section>~s', $body, $g);
            $gal = $g[0] ?? '';
            check('galerie : <picture> WebP, dimensions explicites, chargement différé, image absente ignorée', substr_count($gal, '<figure>') === 2 && substr_count($gal, 'loading="lazy"') === 2
                && !str_contains($gal, 'fetchpriority') && str_contains($gal, 'width="1200" height="800"') && str_contains($gal, 'width="800" height="1200"')
                && (!function_exists('imagewebp') || substr_count($gal, '<source type="image/webp" srcset="') === 2) && str_contains($gal, 'sizes="(min-width: 72rem) 18rem, (min-width: 40rem) 25vw, 50vw"'), $gal);
            check('galerie : texte alternatif du bloc, sinon celui du média ; légende', str_contains($gal, 'alt="Atelier de menuiserie"') && str_contains($gal, 'alt="Établi en hêtre"')
                && str_contains($gal, '<figcaption>L’atelier</figcaption>'), $gal);
        }
        $css = $style($body);
        $homeAfter = $v->req('GET', '/');
        check('page avec les blocs : CSS = celui d’une page ordinaire + les morceaux des blocs', $css !== '' && $css !== $style($homeAfter['body'])
            && str_replace($piece('base', ...$showcase), '', $css) === $style($homeAfter['body']), (string) (strlen($css) - strlen($style($homeAfter['body']))));
        check('politique de sécurité : empreinte du style de cette page, sans unsafe-inline', str_contains($page['headers']['content-security-policy'] ?? '', "'sha256-" . base64_encode(hash('sha256', $css, true)) . "'")
            && !str_contains($page['headers']['content-security-policy'] ?? '', 'unsafe-inline'));
        check('autres pages : CSS et scripts identiques à avant (accueil, contact)', $style($homeAfter['body']) === $style($homeBefore['body']) && !str_contains($style($homeAfter['body']), 'showcase')
            && $style($v->req('GET', '/contact')['body']) === $style($contactBefore['body']) && $homeAfter['body'] === $homeBefore['body']);
        check('aucun JavaScript public en plus, aucune ressource externe, aucune donnée structurée d’avis ou de mode d’emploi', $scripts($body) === $scripts($homeBefore['body'])
            && !preg_match('~(?:src|href)="https?://(?!127\.0\.0\.1)[^"]*\.(?:js|css|woff2?)~', $body) && !preg_match('~"@type":\s*"(Review|AggregateRating|HowTo)~', $body));
        $cached = $v->req('GET', '/vitrine');
        check('page en cache : même HTML, même politique de sécurité', ($cached['headers']['x-cache'] ?? '') === 'HIT' && $cached['body'] === $body
            && ($cached['headers']['content-security-policy'] ?? '') === ($page['headers']['content-security-policy'] ?? '-'));

        // Exports texte et recherche.
        $md = $v->req('GET', '/vitrine.md')['body'];
        check('export .md : contenu des cinq blocs', str_contains($md, '- **1 200** meubles zinzolins livrés') && str_contains($md, "1. **Échange** — On **écoute**.\n2. **Pose**")
            && str_contains($md, "> Un travail soigné.\n>\n> — Léa Martin, Nantes") && str_contains($md, "### Étagère — 490 € à partir de\n\nPour une alcôve.\n\n- Pose comprise\n\n[Demander un devis](")
            && (!$gd || (str_contains($md, '![Atelier de menuiserie](http') && str_contains($md, "\n*L’atelier*"))) && !preg_match('~javascript:|alert\(~', $md), $md);
        $llms = $v->req('GET', '/llms-full.txt');
        check('llms-full.txt : contenu des blocs', $llms['status'] === 200 && str_contains($llms['body'], 'meubles zinzolins livrés') && str_contains($llms['body'], '### Étagère — 490 €'));
        $search = $v->req('GET', '/recherche?q=zinzolins');
        check('recherche : la page est trouvée par le texte d’un bloc', $search['status'] === 200 && str_contains($search['body'], 'href="/vitrine"'));
        if ($gd) {
            $map = $v->req('GET', '/sitemap.xml')['body'];
            check('plan du site : images de la galerie déclarées', substr_count($map, '<image:loc>') >= 2 && str_contains($map, 'atelier.jpg') && str_contains($map, 'etabli.jpg'), substr($map, 0, 600));
            $used = $post('/gestion/api/media/delete', ['id' => $m2]);
            check('médiathèque : une image de galerie est signalée comme utilisée avant suppression', ($used['ok'] ?? null) === false && ($used['used'] ?? []) === ['Vitrine'], json_encode($used));
        }

        // Éditeur et mode Visuel.
        $editorPage = $c->req('GET', '/gestion/edit/' . $id)['body'];
        preg_match('~<script[^>]*id="eclair-data"[^>]*>(.*?)</script>~s', $editorPage, $dm);
        $data = json_decode($dm[1] ?? '', true);
        check('éditeur : blocs rechargés tels qu’enregistrés, images de la galerie connues, textes traduits fournis', ($data['editor']['item']['blocks'] ?? null) === $kept
            && (!$gd || (isset($data['editor']['media'][$m1], $data['editor']['media'][$m2]) && !isset($data['editor']['media']['absent99']))) && isset($data['i18n']['Ajouter un témoignage']));
        $token = $c->token($editorPage);
        $draft = $kept;
        $draft[] = ['type' => 'testimonials', 'title' => '', 'items' => [['text' => '', 'name' => '']]];
        $visual = $c->req('POST', '/gestion/preview', $token + ['data' => json_encode(['id' => $id, 'type' => 'page', 'title' => 'Vitrine', 'blocks' => $draft]), 'edit' => '1']);
        check('mode Visuel : un repère par bloc, champs modifiables, bloc incomplet à sa place, styles présents', $visual['status'] === 200 && substr_count($visual['body'], 'data-eb="') === count($draft)
            && str_contains($visual['body'], '<strong data-ef="items.0.value">1 200</strong>') && str_contains($visual['body'], 'data-ef="items.0.text" data-rich>Un travail soigné.')
            && str_contains($visual['body'], '<div data-eb="6" class="eb-empty" data-et="testimonials"></div>') && str_contains($style($visual['body']), '.showcase-items{')
            && (!$gd || preg_match('~<(?:picture|img) data-ef="items\.0\.media"~', $visual['body']) === 1), substr($visual['body'], (int) strpos($visual['body'], 'showcase'), 400));
        check('mode Visuel : jamais public', !preg_match('~data-e[bf]~', $v->req('GET', '/vitrine')['body']));
        // Fiche produit (aperçu, boutique fermée) : les styles des blocs suivent aussi.
        $product = $c->req('POST', '/gestion/preview', $token + ['data' => json_encode(['type' => 'product', 'title' => 'Bol', 'blocks' => [['type' => 'stats', 'items' => [['value' => '14 cm', 'label' => 'de diamètre']]]]])]);
        check('fiche produit : bloc rendu avec ses styles', $product['status'] === 200 && str_contains($product['body'], '<section class="showcase stats">') && str_contains($style($product['body']), $piece('base', 'stats'))
            && !str_contains($style($product['body']), '.testimonial'));
        $caps = (array) json_decode($c->req('GET', '/gestion/api/capabilities', [], ['Accept: application/json'])['body'], true);
        check('GET /api/capabilities : les cinq blocs sont annoncés', array_diff($showcase, $caps['blocks']['core'] ?? []) === [], json_encode($caps['blocks'] ?? null));
        // Brouillon : rien de public.
        $post('/gestion/api/save', ['type' => 'page', 'title' => 'Brouillon vitrine', 'slug' => 'brouillon-vitrine', 'status' => 'draft', 'blocks' => [['type' => 'stats', 'items' => [['value' => '7', 'label' => 'secrets']]]]]);
        check('brouillon avec un bloc de vitrine : introuvable pour un visiteur', $v->req('GET', '/brouillon-vitrine')['status'] === 404);
    } finally {
        proc_terminate($server);
        exec('rm -rf ' . escapeshellarg($copy));
    }
})($argv);
