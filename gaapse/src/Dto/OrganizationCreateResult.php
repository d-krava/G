<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Dto;

/**
 * Result of a successful organization creation.
 *
 * @package Gaapse\Dto
 *
 * @author  William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
final readonly class OrganizationCreateResult {
    /**
     * @param non-empty-string $name
     * @param non-empty-string $siret
     */
    public function __construct(
        public string $name,
        public string $siret,
        public string $message,
        public bool $fullySynced,
    ) {
    }

    /**
     * @return array{name: string, siret: string}
     */
    public function toResultsArray(): array {
        return [
            'name'  => $this->name,
            'siret' => $this->siret,
        ];
    }
}
