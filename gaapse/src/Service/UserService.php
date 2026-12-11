<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2024 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Service;

use Gaapse\App\Settings\SettingsInterface;
use Gaapse\Entity\Enum\Rank;
use Gaapse\Entity\Exception\GaapseException;
use Gaapse\Entity\User;
use Psr\Container\ContainerInterface;

/**
 * User services class to interact with users internal base.
 *
 * @package Gaapse\Service
 *
 * @author  Xavier MADIOT <x.madiot@girondenumerique.fr>
 */
class UserService {
    protected SettingsInterface $settings;

    public function __construct(ContainerInterface $container) {
        $this->settings = $container->get(SettingsInterface::class);
    }

    /**
     * Function to set user rank from employeetype data stored in OpenLDAP server.
     *
     * @param User   $user     Authenticated user by reference
     * @param string $userType EmployeeType number from LDAP
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     *
     * @throws GaapseException
     */
    public function setUserRank(User &$user, string $userType): void {
        $adminOrganizations = $this->settings->get('rank.admin_organizations');

        $resolvedRank = null;

        if (
            $userType == $this->settings->get('rank.global_administrator')
            && (0 === count($adminOrganizations) || in_array($user->getOrganizationName(), $adminOrganizations, true))
        ) {
            $resolvedRank = Rank::ADMINGN;
        } elseif ($userType == $this->settings->get('rank.administrator')) {
            $resolvedRank = Rank::ADMIN;
        } elseif ($userType == $this->settings->get('rank.agent')) {
            $resolvedRank = Rank::AGENT;
        }

        if (!$resolvedRank instanceof Rank) {
            throw new GaapseException("Impossible de d&eacute;terminer le rang de l'utilisateur avec les donn&eacute;es d'authentification fournies : " . $userType);
        }

        $user->setRank($resolvedRank);
    }
}
