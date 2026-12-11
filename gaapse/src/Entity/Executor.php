<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Entity;

/**
 * Class Executor.
 *
 * @package Gaapse\Entity
 *
 * @author  William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
class Executor extends Person {
    /**
     * Create an executor from a user.
     *
     * @param User $user the user to create the executor from
     *
     * @return Executor the executor created from the user
     */
    public static function createFromUser(User $user): self {
        $executor = new Executor();
        $executor->setId($user->getId());
        $executor->setLogin($user->getLogin());
        $executor->setFirstname($user->getFirstname());
        $executor->setLastname($user->getLastname());
        $executor->setEmail($user->getEmail());
        $executor->setOrganizationName($user->getOrganizationName());
        $executor->setRank($user->getRank());

        return $executor;
    }
}
