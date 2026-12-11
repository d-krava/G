<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Utils;

/**
 * Utils class to manipulate values form dotEnv.
 *
 * @package Gaapse\Utils
 *
 * @author   William Blanc dit Jolicoeur <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
class EnvUtils {
    public const string ITEM_DEFAULT_SEPARATOR = ' ';

    public const string KEYVALUE_DEFAULT_SEPARATOR = ':';

    /**
     * Return the boolean of the input handling 'true', 'false', 'yes', 'no', 'on', 'off' strings.
     * All other inputs will return false.
     *
     * @param mixed $value The value to evaluate
     *
     * @author William Blanc dit Jolicoeur <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return bool The boolean value of the input
     */
    public static function evalBool(mixed $value): bool {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? false;
    }

    /**
     * Take a string from .env 'item1 item2 item3' and return a php array of values ['item1', 'item2', 'item3'].
     *
     * @param mixed  $value         The value to convert
     * @param string $itemSeparator Item separator
     *
     * @author William Blanc dit Jolicoeur <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return array<int, string> Array of values
     */
    public static function toValueArray(mixed $value, string $itemSeparator = self::ITEM_DEFAULT_SEPARATOR): array {
        $items = explode($itemSeparator, trim((string) $value));

        return array_values(array_filter($items));
    }

    /**
     * Take a string from .env 'key1:value1 key2:value2'
     * and return a php keyed array ['key1' => 'value1', 'key2' => 'value2'].
     *
     * @param mixed  $value             The value to convert
     * @param string $itemSeparator     Item separator
     * @param string $keyValueSeparator Key-value separator
     *
     * @author William Blanc dit Jolicoeur <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return array<string, string> Keyed array
     */
    public static function toKeyedArray(
        mixed $value,
        string $itemSeparator = self::ITEM_DEFAULT_SEPARATOR,
        string $keyValueSeparator = self::KEYVALUE_DEFAULT_SEPARATOR,
    ): array {
        $items      = self::toValueArray($value, $itemSeparator);
        $keyedArray = [];
        foreach ($items as $item) {
            [$key, $val]      = explode($keyValueSeparator, $item);
            $keyedArray[$key] = $val;
        }

        return $keyedArray;
    }
}
