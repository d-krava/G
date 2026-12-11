<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Entity;

use DateTimeImmutable;
use DateTimeZone;
use Gaapse\Entity\Enum\ActivityStatus;
use JsonSerializable;
use Stringable;

/**
 * Class Activity.
 *
 * @package Gaapse\Entity
 *
 * @author  Xavier MADIOT <x.madiot@girondenumerique.fr>
 */
class Activity implements Stringable, JsonSerializable {
    /**
     * Fields construtor.
     *
     * @param ActivityStatus         $status      Activity status
     * @param DateTimeImmutable|null $warningDate Inactivity advertisement email sending date
     */
    public function __construct(private ActivityStatus $status, private ?DateTimeImmutable $warningDate = null) {
    }

    /**
     * Get activity status.
     */
    public function getStatus(): ActivityStatus {
        return $this->status;
    }

    /**
     * Set activity status.
     *
     * @param ActivityStatus $status Activity status
     */
    public function setStatus(ActivityStatus $status): self {
        $this->status = $status;

        return $this;
    }

    /**
     * Get inactivity advertisement email sending date.
     */
    public function getWarningDate(): ?DateTimeImmutable {
        return $this->warningDate;
    }

    /**
     * Set inactivity advertisement email sending date.
     *
     * @param DateTimeImmutable|null $warningDate Inactivity advertisement email sending date
     */
    public function setWarningDate(?DateTimeImmutable $warningDate): self {
        $this->warningDate = $warningDate;

        return $this;
    }

    /**
     * To string.
     */
    public function __toString(): string {
        return $this->warningDate?->format('Y-m-d H:i:s') ?? '';
    }

    /**
     * JSON serialization.
     *
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array {
        $all                = get_object_vars($this);
        $all['warningDate'] = $this->warningDate?->setTimezone(new DateTimeZone('UTC'))->format(DateTimeImmutable::ATOM);

        return $all;
    }
}
