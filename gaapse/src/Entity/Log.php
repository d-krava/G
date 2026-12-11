<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Entity;

use Gaapse\Entity\Enum\Action;
use JsonSerializable;
use Stringable;

/**
 * Class Log.
 *
 * @package Gaapse\Entity
 *
 * @author  Xavier MADIOT <x.madiot@girondenumerique.fr>
 */
class Log implements Stringable, JsonSerializable {
    /**
     * Log date.
     */
    private ?string $date = null;

    /**
     * Fields construtor.
     *
     * @param Action   $action                    Enum action type
     * @param string   $message                   Log message
     * @param Executor $executor                  The user whor perform the action
     * @param string   $concernedOrganizationName The domain concerned by the action
     * @param User     $concernedUser             The person concerned by the action
     */
    public function __construct(private Action $action, private string $message, private Executor $executor, private string $concernedOrganizationName, private ?User $concernedUser) {
    }

    /**
     * Get the person who is concerned by the action.
     */
    public function getConcernedUser(): ?User {
        return $this->concernedUser;
    }

    /**
     * Set the person who is concerned by the action.
     *
     * @param User $concernedUser The person who is concerned by the action
     */
    public function setConcernedUser(User $concernedUser): self {
        $this->concernedUser = $concernedUser;

        return $this;
    }

    /**
     * Get the domain who is concerned by the action.
     */
    public function getConcernedOrganizationName(): string {
        return $this->concernedOrganizationName;
    }

    /**
     * Set the domain who is concerned by the action.
     *
     * @param string $concernedOrganizationName The domain who is concerned by the action
     */
    public function setConcernedOrganizationName(string $concernedOrganizationName): self {
        $this->concernedOrganizationName = $concernedOrganizationName;

        return $this;
    }

    /**
     * Get the person performing the action.
     */
    public function getExecutor(): Executor {
        return $this->executor;
    }

    /**
     * Set the person performing the action.
     *
     * @param Executor $executor The person performing the action
     */
    public function setExecutor(Executor $executor): self {
        $this->executor = $executor;

        return $this;
    }

    /**
     * Get user Action (Add, Update, Delete...).
     */
    public function getAction(): Action {
        return $this->action;
    }

    /**
     * Set user Action (Add, Update, Delete...).
     *
     * @param Action $action User Action (Add, Update, Delete...)
     */
    public function setAction(Action $action): self {
        $this->action = $action;

        return $this;
    }

    /**
     * Get log message.
     */
    public function getMessage(): string {
        return $this->message;
    }

    /**
     * Set log message.
     *
     * @param string $message Log message
     */
    public function setMessage(string $message): self {
        $this->message = $message;

        return $this;
    }

    /**
     * Get log date.
     */
    public function getDate(): ?string {
        return $this->date;
    }

    /**
     * Set log date.
     *
     * @param string $date Log date
     */
    public function setDate(string $date): self {
        $this->date = $date;

        return $this;
    }

    /**
     * To string.
     */
    public function __toString(): string {
        return $this->action->value . ' - ' . $this->message . ' le ' . $this->date;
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
