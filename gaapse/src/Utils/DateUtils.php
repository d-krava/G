<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Utils;

use DateTime;
use Gaapse\Entity\Exception\GaapseException;

/**
 * Utils class to manipulate Date.
 *
 * @package Gaapse\Utils
 *
 * @author  William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
class DateUtils {
    /**
     * Function to output d/m/Y Date format from asserted Y-m-d string.
     *
     * Returns null if input empty
     * Returns d/m/Y string date if valid Datetime object could be created from Y-m-d input
     * Throws GaapseException otherwise
     *
     * @param string|null $inputDateString String representing a 'Y-m-d' formatted date
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return string|null Formatted date string or null
     *
     * @throws GaapseException
     */
    public static function formatDate(?string $inputDateString): ?string {
        if (in_array($inputDateString, [null, '', '0'], true)) {
            return null;
        }

        $inputDateTime = DateTime::createFromFormat('Y-m-d', $inputDateString);
        if ($inputDateTime instanceof DateTime) {
            return $inputDateTime->format('d/m/Y');
        }

        throw new GaapseException('Invalid input date format, expected Y-m-d.', 400);
    }
}
