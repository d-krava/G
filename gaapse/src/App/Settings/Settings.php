<?php

declare(strict_types=1);

namespace Gaapse\App\Settings;

/**
 * Stores the application configuration array.
 *
 * @package Gaapse\App\Settings
 *
 * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
class Settings implements SettingsInterface {
    /**
     * @param array<string, mixed> $settings
     */
    public function __construct(private array $settings) {
    }

    /**
     * Returns the value of a configuration key.
     * Supports nested keys using dot notation to traverse the tree.
     *
     * Example:
     * $conf = new Settings([
     *     'key' => [
     *         'subkey' => 'subvalue',
     *     ],
     *     'plain' => 'value',
     * ]);
     * $conf->get('plain')        returns 'value'
     * $conf->get('key')          returns ['subkey' => 'subvalue']
     * $conf->get('key.subkey')   returns 'subvalue'
     *
     * @param string $key configuration key to read (dot notation allowed)
     *
     * @return mixed|null null when the key does not exist
     */
    public function get(string $key = ''): mixed {
        if ('' === $key || '0' === $key) {
            return null;
        }

        $parts = explode('.', $key);
        if (1 === count($parts)) {
            return $this->settings[$key] ?? null;
        }

        $key_exists = false;
        $value      = $this->getValue($this->settings, $parts, $key_exists);

        return $key_exists ? $value : null;
    }

    /**
     * Retrieves a reference to a nested value within an array of any depth.
     * Inspired by Drupal\Component\Utility\NestedArray.
     *
     * @see https://github.com/drupal/drupal/blob/9.5.x/core/lib/Drupal/Component/Utility/NestedArray.php
     * @see https://github.com/drupal/drupal/blob/9.5.x/core/lib/Drupal/Core/Config/Config.php
     *
     * @param array<string, mixed> $array      source array to inspect
     * @param array<int, string>   $parents    ordered path of keys to follow
     * @param bool                 $key_exists flag set to true when the path exists, false otherwise
     *
     * @return mixed reference to the located value, or null when missing
     */
    private function &getValue(array &$array, array $parents, bool &$key_exists): mixed {
        $ref = &$array;
        foreach ($parents as $parent) {
            if (is_array($ref) && (isset($ref[$parent]) || array_key_exists($parent, $ref))) {
                $ref = &$ref[$parent];
            } else {
                $key_exists = false;
                $null       = null;

                return $null;
            }
        }

        $key_exists = true;

        return $ref;
    }
}
