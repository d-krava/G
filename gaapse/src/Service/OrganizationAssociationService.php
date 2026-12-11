<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Service;

use Gaapse\Entity\User;
use Gaapse\Lib\OrganizationsAssociationDAO;

/**
 * Service class for organization associations.
 *
 * @package Gaapse\Service
 *
 * @author  William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
final readonly class OrganizationAssociationService implements AdministratedDomainsProviderInterface {
    public function __construct(
        private OrganizationsAssociationDAO $organizationsAssociationDao
    ) {
    }

    /**
     * Get administrated organization names for an authorized administrator.
     *
     * @return list<string>
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function getOrganizationsByAuthorisedAdmin(User $user): array {
        $associations = $this->organizationsAssociationDao->getOrganizationsAssociationsByAuthorizedAdmin($user->getFullyQualifiedLogin());

        $organizationNames = [];
        foreach ($associations as $association) {
            foreach ($association->getOrganizations() as $organizationName) {
                if ('' === $organizationName) {
                    continue;
                }

                $organizationNames[] = $organizationName;
            }
        }

        $organizationNames = array_values(array_unique($organizationNames));
        sort($organizationNames, SORT_NATURAL | SORT_FLAG_CASE);

        return $organizationNames;
    }
}
