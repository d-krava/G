<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Entity;

use Gaapse\Entity\Enum\Rank;
use JsonSerializable;
use OpenApi\Attributes as OA;
use Stringable;

abstract class Person implements Stringable, JsonSerializable {
    /**
     * User identifier.
     */
    protected ?int $id = null;

    /**
     * User login.
     */
    #[OA\Property(
        property: 'login',
        title: 'Login',
        description: "Login court de l'utilisateur (uid LDAP, sans le domaine ; ex. j.dupont). Le domaine est fourni séparément dans organizationName.",
        type: 'string',
        example: 'j.dupont'
    )]
    protected string $login;

    /**
     * User firstname.
     */
    #[OA\Property(property: 'firstname', title: 'Firstname', description: "Prénom de l'utilisateur", type: 'string')]
    protected string $firstname;

    /**
     * User lastname.
     */
    #[OA\Property(property: 'lastname', title: 'Lastname', description: "Nom de l'utilisateur", type: 'string')]
    protected string $lastname;

    /**
     * User email.
     */
    #[OA\Property(property: 'email', title: 'Email', description: "Email de l'utilisateur utilisé pour les notifications", type: 'string')]
    protected string $email;

    /**
     * User rank.
     */
    #[OA\Property(property: 'rank', ref: Rank::class, title: 'Rank', description: "Rôle de l'utilisateur", example: 'AGENT')]
    protected Rank $rank;

    /**
     * User organization's name.
     */
    #[OA\Property(
        property: 'organizationName',
        title: 'OrganizationName',
        description: "Organisation de l'utilisateur (nom de domaine de la collectivité)",
        type: 'string',
        example: 'macollectivite.fr'
    )]
    protected string $organizationName;

    /**
     * Get user identifier.
     */
    public function getId(): ?int {
        return $this->id;
    }

    /**
     * Set user identifier.
     *
     * @param int $id Executor identifier
     */
    public function setId(?int $id): static {
        $this->id = $id;

        return $this;
    }

    /**
     * Get user login.
     */
    public function getLogin(): string {
        return $this->login;
    }

    /**
     * Returns the fully qualified login of the user, including the organization name.
     *
     * @return string The fully qualified login in the format "login@organizationName"
     */
    public function getFullyQualifiedLogin(): string {
        return $this->login . '@' . $this->organizationName;
    }

    /**
     * Set user login.
     *
     * @param string $login Executor identifier
     */
    public function setLogin(string $login): static {
        $this->login = $login;

        return $this;
    }

    /**
     * Get user firstname.
     */
    public function getFirstname(): string {
        return $this->firstname;
    }

    /**
     * Set user firstname.
     *
     * @param string $firstname Executor firstname
     */
    public function setFirstname(string $firstname): static {
        $this->firstname = $firstname;

        return $this;
    }

    /**
     * Get user lastname.
     */
    public function getLastname(): string {
        return $this->lastname;
    }

    /**
     * Get user name.
     */
    public function getName(): string {
        return $this->firstname . ' ' . $this->lastname;
    }

    /**
     * Set user lastname.
     *
     * @param string $lastname Executor lastname
     */
    public function setLastname(string $lastname): static {
        $this->lastname = $lastname;

        return $this;
    }

    /**
     * Get user email.
     */
    public function getEmail(): string {
        return $this->email;
    }

    /**
     * Set user email.
     *
     * @param string $email Executor email
     */
    public function setEmail(string $email): static {
        $this->email = $email;

        return $this;
    }

    /**
     * Get user rank.
     */
    public function getRank(): Rank {
        return $this->rank;
    }

    /**
     * Set user rank.
     *
     * @param Rank $rank User rank
     */
    public function setRank(Rank $rank): static {
        $this->rank = $rank;

        return $this;
    }

    /**
     * Get user organization's name.
     */
    public function getOrganizationName(): string {
        return $this->organizationName;
    }

    /**
     * Set user organization's name.
     *
     * @param string $organizationName Organization name
     */
    public function setOrganizationName(string $organizationName): static {
        $this->organizationName = $organizationName;

        return $this;
    }

    /**
     * To string.
     */
    public function __toString(): string {
        return $this->firstname . ' ' . $this->lastname . ' (' . $this->email . ')';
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
