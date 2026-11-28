<?php
// SPDX-License-Identifier: AGPL-3.0-only
// Copyright (c) 2026 Thierry Gustin
/** Commerce local : activité précise dans les données structurées (sous-type de LocalBusiness). Inclus par tests/run.php. */
declare(strict_types=1);

use Eclair\Seo;
use Eclair\Settings;

section('Commerce local : activité précise dans les données structurées');
$seoBefore = (array) Settings::get('seo');
try {
    Settings::save(['seo' => ['entity' => 'LocalBusiness', 'business' => '', 'city' => 'Lyon']]);
    check('sans activité choisie : LocalBusiness, comme avant', Seo::entity()['@type'] === 'LocalBusiness' && (Seo::entity()['address']['addressLocality'] ?? '') === 'Lyon');
    Settings::save(['seo' => ['business' => 'Bakery']]);
    $e = Seo::entity();
    check('activité choisie : sous-type schema.org, adresse et identifiant inchangés', $e['@type'] === 'Bakery' && ($e['address']['addressLocality'] ?? '') === 'Lyon' && str_ends_with((string) $e['@id'], '#organization'));
    Settings::save(['seo' => ['business' => 'Bakery"><script>']]);
    check('activité inconnue ou piégée : ignorée', Seo::entity()['@type'] === 'LocalBusiness');
    Settings::save(['seo' => ['entity' => 'Organization', 'business' => 'Bakery']]);
    check('autre type d’entité : l’activité ne s’applique pas', Seo::entity()['@type'] === 'Organization' && !isset(Seo::entity()['address']));
    check('liste des activités : types schema.org, sans doublon', count(Seo::BUSINESSES) === count(array_unique(Seo::BUSINESSES)) && !array_filter(Seo::BUSINESSES, static fn (string $t): bool => !preg_match('/^[A-Z][A-Za-z]+$/', $t)));
} finally {
    Settings::save(['seo' => $seoBefore + ['business' => '']]);
}
