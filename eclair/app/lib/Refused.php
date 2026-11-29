<?php
// SPDX-License-Identifier: AGPL-3.0-only
// Copyright (c) 2026 Thierry Gustin
declare(strict_types=1);

namespace Eclair;

defined('ECLAIR') || exit;

/**
 * Action que le rôle du compte ne permet pas (un contributeur qui publie, modifie un contenu en ligne…) : son message,
 * traduit et sans détail interne, dit pourquoi. App::onException le montre tel quel (403), sans l'inscrire aux erreurs.
 */
final class Refused extends \RuntimeException
{
}
