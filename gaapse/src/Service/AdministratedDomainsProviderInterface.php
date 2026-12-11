<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Service;

use Gaapse\Entity\User;

/**
 * Contract to resolve administrated domains for a user.
 *
 * @package Gaapse\Service
 *
 * @author  William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
interface AdministratedDomainsProviderInterface {
    /**
     * Resolve the organizations a user can administrate through delegations.
     *
     * @return list<string>
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function getOrganizationsByAuthorisedAdmin(User $user): array;
}
