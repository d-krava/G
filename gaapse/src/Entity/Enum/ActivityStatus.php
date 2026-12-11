<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Entity\Enum;

enum ActivityStatus: int {
    /**
     * Status for active user.
     */
    case ACTIVE = 0;
    /**
     * Status for an user who has never logged in.
     */
    case NEVER_CONNECTED = 1;
    /**
     * Status for an user who has exceeded the short inactivity time.
     */
    case SHORT_INACTIVITY = 2;
    /**
     * Status for an user who has exceeded the long inactivity time.
     */
    case LONG_INACTIVITY = 3;
}
