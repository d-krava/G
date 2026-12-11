<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Middleware\Authentication;

use Gaapse\App\Settings\SettingsInterface;
use Gaapse\Entity\Enum\Rank;
use Jumbojett\OpenIDConnectClient;
use Odan\Session\PhpSession;

/**
 * Middleware to check authentication and user rights.
 *
 * @package Gaapse\Middleware
 *
 * @author  William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
class LoggedInUserAuthMiddleware extends BaseAuthMiddleware {
    public function __construct(PhpSession $session, SettingsInterface $settings, OpenIDConnectClient $oidc) {
        parent::__construct($session, $settings, $oidc);
        $this->setRanks([Rank::ADMINGN, Rank::ADMIN, Rank::AGENT]);
    }
}
