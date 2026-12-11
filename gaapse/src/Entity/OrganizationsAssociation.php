<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Entity;

use Exception;
use Gaapse\App\Helper;
use JsonSerializable;
use Ramsey\Uuid\UuidInterface;
use Stringable;

/**
 * Class OrganizationsAssociation.
 *
 * @package Gaapse\Entity
 *
 * @author  Xavier MADIOT <x.madiot@girondenumerique.fr>
 */
class OrganizationsAssociation implements Stringable, JsonSerializable {
    /**
     * Organizations association's identifier.
     */
    private ?UuidInterface $uuid = null;

    /**
     * Organizations association's name.
     */
    private string $name;

    /**
     * Organizations association's organizations (organization names, e.g. org.tld).
     *
     * @var list<string>
     */
    private array $organizations = [];

    /**
     * Organizations association's authorized administrators.
     *
     * @var list<string>
     */
    private array $authorizedAdministrators = [];

    /**
     * Get organizations association's identifier.
     */
    public function getUuid(): ?UuidInterface {
        return $this->uuid;
    }

    /**
     * Set organizations association's identifier.
     */
    public function setUuid(UuidInterface $uuid): static {
        $this->uuid = $uuid;

        return $this;
    }

    /**
     * Get organizations association's name.
     */
    public function getName(): string {
        return $this->name;
    }

    /**
     * Set organizations association's name.
     *
     * @param string $name organizations association's name
     */
    public function setName(string $name): static {
        $this->name = $name;

        return $this;
    }

    /**
     * Get organizations association's organizations.
     *
     * @return list<string>
     */
    public function getOrganizations(): array {
        return $this->organizations;
    }

    /**
     * Set organizations association's organizations.
     *
     * @param list<string> $organizations organizations association's organizations
     */
    public function setOrganizations(array $organizations): static {
        $this->organizations = $organizations;

        return $this;
    }

    /**
     * Get organizations association's authorized administrators.
     *
     * @return list<string>
     */
    public function getAuthorizedAdministrators(): array {
        return $this->authorizedAdministrators;
    }

    /**
     * Set organizations association's authorized administrators.
     *
     * @param list<string> $authorizedAdministrators organizations association's authorized administrators
     */
    public function setAuthorizedAdministrators(array $authorizedAdministrators): static {
        $this->authorizedAdministrators = $authorizedAdministrators;

        return $this;
    }

    /**
     * To string.
     */
    public function __toString(): string {
        try {
            return ($this->uuid instanceof UuidInterface ? $this->uuid->toString() : '') . ' - ' . $this->name;
        } catch (Exception $exception) {
            if (Helper::isDebugEnabled()) {
                return $exception->getMessage();
            }

            return '';
        }
    }

    /**
     * JSON serialization.
     *
     * @return array{uuid: string|null, id: string|null, name: string, organizations: list<string>, authorizedAdministrators: list<string>}
     */
    public function jsonSerialize(): array {
        $uuid = $this->uuid instanceof UuidInterface ? $this->uuid->toString() : null;

        return [
            'uuid'                     => $uuid,
            'id'                       => $uuid,
            'name'                     => $this->name,
            'organizations'            => $this->organizations,
            'authorizedAdministrators' => $this->authorizedAdministrators,
        ];
    }
}
