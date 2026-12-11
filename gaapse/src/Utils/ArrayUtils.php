<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Utils;

/**
 * Utils class to manipulate array.
 *
 * @package Gaapse\Utils
 *
 * @author  Xavier MADIOT <x.madiot@girondenumerique.fr>
 */
class ArrayUtils {
    /**
     * Get an item from an array.
     *
     * @param array<string, mixed> $array   Array in which item must be retrieved
     * @param string               $key     Item key in this array
     * @param mixed                $default Default value to return if key is not found
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     *
     * @return mixed The item value or default
     */
    public static function get(array $array, string $key, mixed $default = null): mixed {
        if (static::exists($array, $key)) {
            return $array[$key];
        }

        if (str_contains($key, '.')) {
            $array = static::findDot($array, $key);
            if (static::exists($array, $key)) {
                return $array[$key];
            }
        }

        return $default;
    }

    /**
     * Check if a key exists in an array.
     *
     * @param array<string, mixed> $array Array in which item must be retrieved
     * @param string               $key   Item key in this array
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     *
     * @return bool true if key exists, false otherwise
     */
    public static function exists(array $array, string $key): bool {
        return array_key_exists($key, $array);
    }

    /**
     * Find an array value in an array based on a relational key.
     *
     * @param array<string, mixed> $array Array in which item must be retrieved
     * @param string               $key   Item key in this array
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     *
     * @return array<string, mixed> Found array value
     */
    public static function findDot(array $array, string $key): array {
        $result = static::findFlatKey('.', $array, $key);

        return $result ? [$result['key'] => $result['value']] : [];
    }

    /**
     * Find the nested value of an array using the given separator-notation key.
     *
     * @param string               $separator Char separator
     * @param array<string, mixed> $array     Array in which item must be retrieved
     * @param string               $key       Item key in this array
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     *
     * @return array{key: string, value: mixed}|null Found array value or null
     */
    public static function findFlatKey(string $separator, array $array, string $key): ?array {
        $keysPath = [];
        $result   = null;
        if (str_contains($key, $separator)) {
            $keys  = explode($separator, $key);
            $value = $array;

            while ($keys) {
                $k = array_shift($keys);

                if (!array_key_exists($k, $value)) {
                    break;
                }

                $value      = $value[$k];
                $keysPath[] = $k;

                if ($key === implode($separator, $keysPath)) {
                    $result = [
                        'key'   => $key,
                        'value' => $value,
                    ];
                }

                // Stop the search if the next value is not an array
                if (!is_array($value)) {
                    break;
                }
            }
        }

        return $result;
    }

    /**
     * Check if an array is not null and not empty.
     *
     * @param array<string, mixed>|null $array Data array to check
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     *
     * @return bool true if array is not null and not empty, false otherwise
     */
    public static function arrayIsNotEmpty(?array $array): bool {
        return !is_null($array) && [] !== $array;
    }
}
