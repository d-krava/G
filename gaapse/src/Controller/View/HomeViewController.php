<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Controller\View;

use Gaapse\Lib\OrganizationDAO;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * HomeViewController to display home page of Gaapse.
 *
 * @package Gaapse\Controller\View
 *
 * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
 */
final class HomeViewController extends ViewController {
    private readonly OrganizationDAO $organizationDao;

    public function __construct(ContainerInterface $container) {
        parent::__construct($container);
        $this->organizationDao = $container->get(OrganizationDAO::class);
    }

    public function __invoke(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        return $this->twig->render($response, 'home.html.twig', [
            'currentUrl'    => $request->getUri()->getPath(),
            'organizations' => $this->organizationDao->getNameOfOrganizations(),
            'title'         => 'Accueil',
            'breadcrumb'    => null,
        ]);
    }
}
