<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Entity;

use JsonSerializable;
use Stringable;

/**
 * Class Organization.
 *
 * @package Gaapse\Entity
 *
 * @author  Alexis ZUCHER <a.zucher@girondenumerique.fr>
 */
class Organization implements Stringable, JsonSerializable {
    /**
     * Organization's name.
     */
    private string $name;

    /**
     * Organization's siret ().
     */
    private ?string $siret = null;

    /**
     * Organization's number of users.
     */
    private int $numberOfUsers;

    /**
     * Organization's number of admins.
     */
    private int $numberOfAdmins;

    /**
     * Organization's number of deactivated users.
     */
    private int $numberOfDeactivatedUsers = 0;

    /**
     * Organization's is mail domain.
     */
    private bool $isMailDomain = false;

    /**
     * Get organization's name.
     */
    public function getName(): ?string {
        return $this->name;
    }

    /**
     * Set organization's name.
     *
     * @param string $name Organization's name
     */
    public function setName(string $name): self {
        $this->name = $name;

        return $this;
    }

    /**
     * Get organization's siret.
     */
    public function getSiret(): ?string {
        return $this->siret;
    }

    /**
     * Set organization's siret.
     *
     * @param string $siret Organization's siret
     */
    public function setSiret(string $siret): self {
        $this->siret = $siret;

        return $this;
    }

    /**
     * Get organization's number of users.
     */
    public function getNumberOfUsers(): ?int {
        return $this->numberOfUsers;
    }

    /**
     * Set organization's number of users.
     *
     * @param int $numberOfUsers Organization's number of users
     */
    public function setNumberOfUsers(int $numberOfUsers): self {
        $this->numberOfUsers = $numberOfUsers;

        return $this;
    }

    /**
     * Get organization's number of admins.
     */
    public function getNumberOfAdmins(): ?int {
        return $this->numberOfAdmins;
    }

    /**
     * Set organization's number of admins.
     *
     * @param int $numberOfAdmins Organization's number of admins
     */
    public function setNumberOfAdmins(int $numberOfAdmins): self {
        $this->numberOfAdmins = $numberOfAdmins;

        return $this;
    }

    /**
     * Get organization's number of deactivated users.
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function getNumberOfDeactivatedUsers(): ?int {
        return $this->numberOfDeactivatedUsers;
    }

    /**
     * Set organization's number of deactivated users.
     *
     * @param int $numberOfDeactivatedUsers Organization's number of deactivated users
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function setNumberOfDeactivatedUsers(int $numberOfDeactivatedUsers): self {
        $this->numberOfDeactivatedUsers = $numberOfDeactivatedUsers;

        return $this;
    }

    /**
     * Get organization's is mail domain.
     */
    public function getIsMailDomain(): bool {
        return $this->isMailDomain;
    }

    /**
     * Set organization's is mail domain.
     *
     * @param bool $isMailDomain Organization's is mail domain
     */
    public function setIsMailDomain(bool $isMailDomain): self {
        $this->isMailDomain = $isMailDomain;

        return $this;
    }

    /**
     * To string.
     */
    public function __toString(): string {
        return $this->name . ' - ' . $this->siret;
    }

    /**
     * JSON serialization.
     *
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array {
        return get_object_vars($this);
    }
}
