<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Utils;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Parse OpenLDAP Generalized Time values used for last-connection timestamps.
 *
 * Typical lastbind attributes:
 * - authTimestamp — classic slapo-lastbind overlay (Gaapse default)
 * - pwdLastSuccess — OpenLDAP ≥ 2.6 native lastbind (set LDAP_LASTBIND_ATTRIBUTE accordingly)
 */
final class LdapTimestampUtils {
    /**
     * Parse LDAP Generalized Time (YYYYMMDDHHMMSSZ) to a Unix timestamp (UTC).
     *
     * @param string|null $ldapTimestamp LDAP timestamp in Generalized Time format
     *
     * @return int|null Unix timestamp or null if parsing fails
     */
    public static function parseGeneralizedTimeToUnix(?string $ldapTimestamp): ?int {
        if (null === $ldapTimestamp || '' === $ldapTimestamp) {
            return null;
        }

        $timestamp = rtrim($ldapTimestamp, 'Z');
        if (!preg_match('/^\d{14}$/', $timestamp)) {
            return null;
        }

        $dateTime = DateTimeImmutable::createFromFormat(
            '!YmdHis',
            $timestamp,
            new DateTimeZone('UTC'),
        );

        if (false === $dateTime) {
            return null;
        }

        return (int) $dateTime->format('U');
    }
}
