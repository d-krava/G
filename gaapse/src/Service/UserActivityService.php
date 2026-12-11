<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Service;

use DateTimeImmutable;
use DateTimeInterface;
use Gaapse\Entity\Enum\ActivityStatus;

/**
 * Resolves user activity status from last connection date and inactivity thresholds.
 *
 * @package Gaapse\Service
 *
 * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
final class UserActivityService {
    /**
     * Return the number of full months since last connection, or null if never connected.
     *
     * @param DateTimeInterface|null $lastConnection User last connection date, or null
     * @param DateTimeInterface|null $now            Reference date for "now" (for testing); defaults to real now
     *
     * @return int|null Number of months of inactivity, or null
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function getMonthsOfInactivity(?DateTimeInterface $lastConnection, ?DateTimeInterface $now = null): ?int {
        if (!$lastConnection instanceof DateTimeInterface) {
            return null;
        }

        $ref  = $now ?? new DateTimeImmutable('now');
        $diff = $lastConnection->diff($ref);

        return $diff->y * 12 + $diff->m;
    }

    /**
     * Resolve activity status from last connection and inactivity thresholds (in months).
     *
     * @param DateTimeInterface|null $lastConnection        User last connection date, or null
     * @param int                    $shortInactivityMonths Short inactivity threshold (months)
     * @param int                    $longInactivityMonths  Long inactivity threshold (months)
     * @param DateTimeInterface|null $now                   Reference date for "now" (for testing); defaults to real now
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function resolveStatus(
        ?DateTimeInterface $lastConnection,
        int $shortInactivityMonths,
        int $longInactivityMonths,
        ?DateTimeInterface $now = null,
    ): ActivityStatus {
        $months = $this->getMonthsOfInactivity($lastConnection, $now);

        return match (true) {
            null === $months                 => ActivityStatus::NEVER_CONNECTED,
            $months > $longInactivityMonths  => ActivityStatus::LONG_INACTIVITY,
            $months > $shortInactivityMonths => ActivityStatus::SHORT_INACTIVITY,
            default                          => ActivityStatus::ACTIVE,
        };
    }
}
