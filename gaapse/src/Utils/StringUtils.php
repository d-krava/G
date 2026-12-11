<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Utils;

use SensitiveParameter;
use Symfony\Component\String\AbstractUnicodeString;
use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * Utils class to manipulate string.
 *
 * @package Gaapse\Utils
 *
 * @author  Alexis ZUCHER <a.zucher@girondenumerique.fr>
 */
class StringUtils {
    /**
     * Function to delete accents.
     *
     * @param string $string to delete accents
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     *
     * @return string The string without accents
     */
    public static function deleteAccents(string $string): string {
        $utf8 = [
            '/[áàâãªä]/u' => 'a',
            '/[ÁÀÂÃÄ]/u'  => 'A',
            '/[ÍÌÎÏ]/u'   => 'I',
            '/[íìîï]/u'   => 'i',
            '/[éèêë]/u'   => 'e',
            '/[ÉÈÊË]/u'   => 'E',
            '/[óòôõºö]/u' => 'o',
            '/[ÓÒÔÕÖ]/u'  => 'O',
            '/[úùûü]/u'   => 'u',
            '/[ÚÙÛÜ]/u'   => 'U',
            '/ç/'         => 'c',
            '/Ç/'         => 'C',
            '/ñ/'         => 'n',
            '/Ñ/'         => 'N',
            '/–/'         => '-', // UTF-8 hyphen to "normal" hyphen
            '/[’‘‹›‚]/u'  => ' ', // Literally a single quote
            '/[“”«»„]/u'  => ' ', // Double quote
            '/ /'         => ' ', // Nonbreaking space (equiv. to 0x160)
        ];

        return preg_replace(array_keys($utf8), array_values($utf8), $string);
    }

    /**
     * Function to hash a string password with salt.
     *
     * @param string $password String password to hash
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     *
     * @return string The hashed password with salt
     */
    public static function hashPasswordWithSalt(#[SensitiveParameter] string $password): string {
        $salt = substr(
            str_shuffle(str_repeat('ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789', 4)),
            0,
            4
        );

        return '{SSHA}' . base64_encode(sha1($password . $salt, true) . $salt);
    }

    /**
     * Function to hash password for Samba.
     *
     * @param string $password User password to hash
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     *
     * @return string The hashed Samba NT password
     */
    public static function hashSambaNtPassword(#[SensitiveParameter] string $password): string {
        return strtoupper(hash('md4', mb_convert_encoding($password, 'UTF-16LE', 'UTF-8')));
    }

    /**
     * Function to generate Samba ID.
     *
     * @param string $organizationName Organization name
     * @param int    $uid              LDAP User id
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     *
     * @return string The generated Samba ID
     */
    public static function generateSambaID(string $organizationName, int $uid): string {
        $brut = hash('md5', $organizationName, true);

        $d1 = substr($brut, 0, 4);
        $d2 = substr($brut, 4, 4);
        $d3 = substr($brut, 8, 4);

        $r1 = unpack('L', $d1);
        $r2 = unpack('L', $d2);
        $r3 = unpack('L', $d3);

        return 'S-1-5-21-' . $r1[1] . '-' . $r2[1] . '-' . $r3[1] . '-' . $uid;
    }

    /**
     * Check if a string haystack begins with a specific string needle.
     *
     * @param string $haystack String haystack to test
     * @param string $needle   String needle for test
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     *
     * @return bool true if haystack begins with needle, false otherwise
     */
    public static function startsWith(string $haystack, string $needle): bool {
        return 0 === substr_compare($haystack, $needle, 0, strlen($needle));
    }

    /**
     * Check if a string haystack ends with a specific string needle.
     *
     * @param string $haystack String haystack to test
     * @param string $needle   String needle for test
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     *
     * @return bool true if haystack ends with needle, false otherwise
     */
    public static function endsWith(string $haystack, string $needle): bool {
        return str_ends_with($haystack, $needle);
    }

    /**
     * Checks if a string is in UTF-8 encoding.
     *
     * @param string $string The string to check
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return bool true if string is UTF-8, false otherwise
     */
    public static function isUtf8(string $string): bool {
        return '' === $string || preg_match('//u', $string);
    }

    /**
     * Masks the central characters of an email or phone number for privacy.
     *
     * For emails: keeps the first character and domain visible, masks the middle
     * For phone numbers: keeps the first 2 and last 2 digits visible
     *
     * @param string $input    The email or phone number to mask
     * @param string $maskChar The character to use for masking (default: '*')
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return string The masked string
     */
    public static function maskCentralCharacters(string $input, string $maskChar = '*'): string {
        if ('' === $input || '0' === $input) {
            return $input;
        }

        // Check if it's an email (contains @)
        if (str_contains($input, '@')) {
            return self::maskEmail($input, $maskChar);
        }

        // Check if it's a phone number (contains only digits, spaces, dashes, dots, plus)
        if (preg_match('/^[\d\s\-\.\+\(\)]+$/', $input)) {
            return self::maskPhoneNumber($input, $maskChar);
        }

        // For other strings, mask the middle portion
        return self::maskGenericString($input, $maskChar);
    }

    /**
     * Function to generate password.
     *
     * @param int $number Number of characters to generate
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     */
    public static function generateRandomPassword(int $number): string {
        $password = '';
        $possible = 'AaBbCcDdEeFfGgHhiJjKkLMmNnPpQqRrSsTtUuVvWwXxYyZz@#!?/\\\$*_-+123456789';
        $score    = 0;
        while ($score < intval(3)) {
            $password = '';
            $score    = 0;
            for ($i = 0; $i < $number; ++$i) {
                $password .= $possible[random_int(0, strlen($possible) - 1)];
            }

            if (1 == preg_match('|[A-Z]+|', $password)) {
                ++$score;
            }

            if (1 == preg_match('|[a-z]+|', $password)) {
                ++$score;
            }

            if (1 == preg_match('|[0-9]+|', $password)) {
                ++$score;
            }

            if (1 == preg_match('|[@#!?_$*/\\\;:,\.+-]+|', $password)) {
                ++$score;
            }
        }

        return $password;
    }

    /**
     * Masks an email address, keeping the first character and domain visible.
     *
     * @param string $email    The email to mask
     * @param string $maskChar The character to use for masking
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return string The masked email
     */
    private static function maskEmail(string $email, string $maskChar): string {
        $parts = explode('@', $email);
        if (2 !== count($parts)) {
            return $email; // Invalid email format
        }

        $localPart = $parts[0];
        $domain    = $parts[1];

        // Mask the local part (before @)
        if (strlen($localPart) <= 2) {
            $maskedLocal = $localPart;
        } else {
            $firstChar    = substr($localPart, 0, 1);
            $lastChar     = substr($localPart, -1, 1);
            $maskedMiddle = str_repeat($maskChar, strlen($localPart) - 2);
            $maskedLocal  = $firstChar . $maskedMiddle . $lastChar;
        }

        // Mask the domain part (after @)
        $maskedDomain = $domain;
        if (strlen($domain) > 4) {
            $tld              = substr($domain, strpos($domain, '.'));
            $domainWithoutTld = substr($domain, 0, -strlen($tld));
            $firstChar        = substr($domainWithoutTld, 0, 2);
            $lastChar         = substr($domainWithoutTld, -2, 2);
            $maskedMiddle     = str_repeat($maskChar, strlen($domainWithoutTld) - 4);
            $maskedDomain     = $firstChar . $maskedMiddle . $lastChar . $tld;
        }

        return $maskedLocal . '@' . $maskedDomain;
    }

    /**
     * Masks a phone number, keeping the first 2 and last 2 digits visible.
     *
     * @param string $phone    The phone number to mask
     * @param string $maskChar The character to use for masking
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return string The masked phone number
     */
    private static function maskPhoneNumber(string $phone, string $maskChar): string {
        // Remove all non-digit characters for processing
        $digitsOnly = preg_replace('/[^\d]/', '', $phone);

        if (strlen((string) $digitsOnly) <= 4) {
            return $phone; // Too short to mask meaningfully
        }

        // Keep first 2 and last 2 digits
        $first        = substr((string) $digitsOnly, 0, 2);
        $last         = substr((string) $digitsOnly, -2);
        $middleLength = strlen((string) $digitsOnly) - 4;
        $maskedMiddle = str_repeat($maskChar, $middleLength);

        $maskedDigits = $first . $maskedMiddle . $last;

        // Restore original formatting by replacing digits in the original string
        $result     = $phone;
        $digitIndex = 0;
        for ($i = 0; $i < strlen($phone); ++$i) {
            if (is_numeric($phone[$i])) {
                $result[$i] = $maskedDigits[$digitIndex];
                ++$digitIndex;
            }
        }

        return sprintf('%s%s %s%s %s%s %s%s %s%s', ...str_split($result));
    }

    /**
     * Masks a generic string, keeping the first and last characters visible.
     *
     * @param string $input    The string to mask
     * @param string $maskChar The character to use for masking
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return string The masked string
     */
    private static function maskGenericString(string $input, string $maskChar): string {
        if (strlen($input) <= 2) {
            return $input;
        }

        $firstChar    = substr($input, 0, 1);
        $lastChar     = substr($input, -1);
        $middleLength = strlen($input) - 2;
        $maskedMiddle = str_repeat($maskChar, $middleLength);

        return $firstChar . $maskedMiddle . $lastChar;
    }

    /**
     * Shortcut to Symfony Slugger method
     * In some contexts, such as URLs and file/directory names, it's not safe to use any Unicode character.
     * A slugger transforms a given string into another string that only includes safe ASCII characters.
     *
     * @param string $string    String to slug
     * @param string $separator Optional separator, - by default
     * @param string $locale    Optional locale, null by default
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public static function slug(string $string, string $separator = '-', ?string $locale = null): AbstractUnicodeString {
        $slugger = new AsciiSlugger();

        return $slugger->slug($string, $separator, $locale);
    }
}
