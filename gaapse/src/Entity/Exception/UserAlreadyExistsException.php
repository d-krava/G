<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Entity\Exception;

use Fig\Http\Message\StatusCodeInterface;

/**
 * Thrown when attempting to create a user that already exists in a domain.
 *
 * @package Gaapse\Entity\Exception
 *
 * @author  William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
class UserAlreadyExistsException extends GaapseException {
    /**
     * @param non-empty-string $login
     * @param non-empty-string $organizationName
     */
    public function __construct(
        public readonly string $login,
        public readonly string $organizationName,
        string $firstname = '',
        string $lastname = '',
    ) {
        $fullName = trim($firstname . ' ' . $lastname);
        $message  = '' !== $fullName
            ? sprintf("L'utilisateur %s (%s) existe déjà dans le domaine %s", $fullName, $login, $organizationName)
            : sprintf("L'utilisateur %s existe déjà dans le domaine %s", $login, $organizationName);

        parent::__construct($message, StatusCodeInterface::STATUS_CONFLICT);
    }

    /**
     * @return array{login: string, organizationName: string}
     */
    public function toResultsArray(): array {
        return [
            'login'            => $this->login,
            'organizationName' => $this->organizationName,
        ];
    }
}
