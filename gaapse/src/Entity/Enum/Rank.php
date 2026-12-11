<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Entity\Enum;

use ArchTech\Enums\From;
use ArchTech\Enums\Names;
use OpenApi\Attributes as OA;

/**
 * User rank / role.
 *
 * OpenAPI documents case names (ADMINGN, ADMIN, AGENT), not backing labels.
 */
#[OA\Schema(
    schema: 'Rank',
    title: 'Rank',
    description: "Rôle de l'utilisateur (clé d'enum transmise à l'API)",
    example: 'AGENT'
)]
enum Rank: string {
    use From;
    use Names;

    /**
     * Administrator of gironde numérique rank.
     */
    case ADMINGN = 'Administrateur GN';
    /**
     * Administrator rank.
     */
    case ADMIN = 'Administrateur';
    /**
     * Agent rank.
     */
    case AGENT = 'Utilisateur';
}
