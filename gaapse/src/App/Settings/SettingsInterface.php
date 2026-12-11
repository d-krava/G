<?php

declare(strict_types=1);

namespace Gaapse\App\Settings;

/**
 * SettingsInterface interface.
 *
 * @package Gaapse\App\Settings
 *
 * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
interface SettingsInterface {
    public function get(string $key = ''): mixed;
}
