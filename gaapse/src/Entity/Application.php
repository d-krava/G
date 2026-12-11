<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Entity;

use JsonSerializable;
use Stringable;

/**
 * Class Application.
 *
 * @package Gaapse\Entity
 *
 * @author  Xavier MADIOT <x.madiot@girondenumerique.fr>
 */
class Application implements Stringable, JsonSerializable {
    /**
     * Application's code.
     */
    private string $code;

    /**
     * Application's name.
     */
    private ?string $name = null;

    /**
     * Application's description.
     */
    private ?string $description = null;

    /**
     * Application's number of users.
     */
    private int $numberOfUsers = 0;

    /**
     * Get application's code.
     */
    public function getCode(): string {
        return $this->code;
    }

    /**
     * Set application's code.
     *
     * @param string $code application's code
     */
    public function setCode(string $code): static {
        $this->code = $code;

        return $this;
    }

    /**
     * Get application's name.
     */
    public function getName(): ?string {
        return $this->name;
    }

    /**
     * Set application's name.
     *
     * @param string|null $name application's name
     */
    public function setName(?string $name): static {
        $this->name = $name;

        return $this;
    }

    /**
     * Get application's description.
     */
    public function getDescription(): ?string {
        return $this->description;
    }

    /**
     * Set application's description.
     *
     * @param string|null $description application's description
     */
    public function setDescription(?string $description): static {
        $this->description = $description;

        return $this;
    }

    /**
     * Get application's number of users.
     */
    public function getNumberOfUsers(): int {
        return $this->numberOfUsers;
    }

    /**
     * Set application's number of users.
     *
     * @param int $numberOfUsers application's number of users
     */
    public function setNumberOfUsers(int $numberOfUsers): static {
        $this->numberOfUsers = $numberOfUsers;

        return $this;
    }

    /**
     * To string.
     */
    public function __toString(): string {
        return $this->code . ' - ' . $this->name;
    }

    /**
     * JSON serialization.
     *
     * @return array{code: string, name: string, description: string, numberOfUsers: int}
     */
    public function jsonSerialize(): array {
        return [
            'code'          => $this->code,
            'name'          => $this->name,
            'description'   => $this->description,
            'numberOfUsers' => $this->numberOfUsers,
        ];
    }
}
