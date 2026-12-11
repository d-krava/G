<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Entity\Exception;

use Fig\Http\Message\StatusCodeInterface;

/**
 * Thrown when attempting to create an organization that already exists.
 *
 * @package Gaapse\Entity\Exception
 *
 * @author  William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
class OrganizationAlreadyExistsException extends GaapseException {
    /**
     * @param non-empty-string $organizationName
     */
    public function __construct(
        public readonly string $organizationName,
        public readonly ?string $existingSiret,
    ) {
        parent::__construct(
            sprintf('La collectivité %s existe déjà.', $organizationName),
            StatusCodeInterface::STATUS_CONFLICT
        );
    }

    /**
     * @return array{name: string, siret: string|null}
     */
    public function toResultsArray(): array {
        return [
            'name'  => $this->organizationName,
            'siret' => $this->existingSiret,
        ];
    }
}
