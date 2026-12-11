<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Service;

use Gaapse\Entity\Enum\Rank;
use Gaapse\Entity\User;

/**
 * Centralized authorization policy for domain administration access.
 *
 * @package Gaapse\Service
 *
 * @author  William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
final readonly class DomainAuthorizationPolicy {
    public function __construct(private AdministratedDomainsProviderInterface $administratedDomainsProvider) {
    }

    /**
     * Check whether the given user can administer the target organization.
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function canAdministerOrganization(User $user, string $organizationName): bool {
        if (Rank::ADMINGN === $user->getRank()) {
            return true;
        }

        if (Rank::ADMIN !== $user->getRank()) {
            return false;
        }

        if ($user->getOrganizationName() === $organizationName) {
            return true;
        }

        return in_array(
            $organizationName,
            $this->administratedDomainsProvider->getOrganizationsByAuthorisedAdmin($user),
            true
        );
    }
}
