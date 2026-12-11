<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Controller\View;

use Gaapse\Controller\Controller;
use Gaapse\Entity\Enum\Rank;
use Gaapse\Entity\User;
use Gaapse\Service\OrganizationAssociationService;
use Psr\Container\ContainerInterface;
use Slim\Csrf\Guard;

/**
 * Interface ViewController
 * Interface for the different controllers to load common objects to all pages.
 *
 * @package Gaapse\Controller\View
 *
 * @author  Alexis ZUCHER <a.zucher@girondenumerique.fr>
 */
class ViewController extends Controller {
    protected Guard $csrf;

    public function __construct(ContainerInterface $container) {
        parent::__construct($container);

        $organizationAssociationService = $container->get(OrganizationAssociationService::class);

        // General properties
        $this->twig->getEnvironment()->addGlobal('domain', $this->settings->get('app.domain'));
        $this->twig->getEnvironment()->addGlobal('oidc_connexion_enabled', $this->settings->get('oidc.connexion_enabled'));
        $this->twig->getEnvironment()->addGlobal('help_enabled', $this->settings->get('help.enabled'));

        // Authenticated user
        $this->twig->getEnvironment()->addGlobal('user', $this->user);
        $administratedDomains = [];
        if ($this->user instanceof User && Rank::ADMIN === $this->user->getRank()) {
            $administratedDomains = $organizationAssociationService->getOrganizationsByAuthorisedAdmin($this->user);
        }

        $this->twig->getEnvironment()->addGlobal('administratedDomains', $administratedDomains);

        // add Flash messages
        $this->twig->getEnvironment()->addGlobal('flash', $this->session->getFlash()->all());

        // CSRF guard
        $this->csrf = $this->container->get('csrf');

        // CSRF tokens
        $csrfArray = [
            'keys'  => ['name' => $this->csrf->getTokenNameKey(), 'value' => $this->csrf->getTokenValueKey()],
            'name'  => $this->csrf->getTokenName(),
            'value' => $this->csrf->getTokenValue(),
        ];
        $this->twig->getEnvironment()->addGlobal('csrf', $csrfArray);

        // Assets cache busting
        if (!empty($this->settings->get('app.assets_cache_busting'))) {
            $this->twig->getEnvironment()->addGlobal('assets_cache_busting', '?v=' . $this->settings->get('app.assets_cache_busting'));
        }

        // gnSettings (for javascript)
        $this->twig->getEnvironment()->addGlobal('gnSettings', [
            'isUserLogged'   => $this->container->get('user') instanceof User,
            'env'            => $this->settings->get('env'),
            'passwordPolicy' => [
                'minLength' => $this->settings->get('password_policy.min_length'),
            ],
        ]);
    }
}
