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
 * User account type.
 *
 * OpenAPI documents case names (AGENT, ELU, FONCTIONNEL), not backing labels.
 */
#[OA\Schema(
    schema: 'AccountType',
    title: 'AccountType',
    description: "Type de compte de l'utilisateur (clé d'enum transmise à l'API)"
)]
enum AccountType: string {
    use From;
    use Names;

    /**
     * Account type Agent.
     */
    case AGENT = 'Agent·e';
    /**
     * Account type Élu.
     */
    case ELU = 'Élu·e';
    /**
     * Account type Fonctionnel.
     */
    case FONCTIONNEL = 'Fonctionnel';
}
