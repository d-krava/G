<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Controller\View;

use Gaapse\Lib\ApplicationDAO;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * ConfigurationViewController to display global configuration page.
 *
 * @package Gaapse\Controller\View
 *
 * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
 */
final class ConfigurationViewController extends ViewController {
    private const string EDIT_ORGANIZATIONS_ASSOCIATION_UUID_PLACEHOLDER = '__ORGANIZATIONS_ASSOCIATION_UUID__';

    /**
     * Display configuration page.
     *
     * @param ServerRequestInterface $request  The request
     * @param ResponseInterface      $response The response
     *
     * @return ResponseInterface The response
     */
    public function displayConfiguration(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        $editOrganizationsAssociationUrlTemplate = $this->routeParser->urlFor('edit_organizations_association', [
            'organizationsAssociationUuid' => self::EDIT_ORGANIZATIONS_ASSOCIATION_UUID_PLACEHOLDER,
        ]);

        return $this->twig->render($response, 'configuration.html.twig', [
            'currentUrl'                                  => $request->getUri()->getPath(),
            'title'                                       => 'Administration',
            'breadcrumb'                                  => ['#' => 'Administration'],
            'editOrganizationsAssociationUrlTemplate'     => $editOrganizationsAssociationUrlTemplate,
            'editOrganizationsAssociationUuidPlaceholder' => self::EDIT_ORGANIZATIONS_ASSOCIATION_UUID_PLACEHOLDER,
        ]);
    }

    /**
     * Display users by application page.
     *
     * @param ServerRequestInterface $request         The request
     * @param ResponseInterface      $response        The response
     * @param string                 $applicationCode The application code
     *
     * @return ResponseInterface The response
     */
    public function displayUsersByApplication(ServerRequestInterface $request, ResponseInterface $response, string $applicationCode): ResponseInterface {
        $application = $this->container->get(ApplicationDAO::class)->getApplicationByCode($applicationCode);

        return $this->twig->render($response, 'users-by-application.html.twig', [
            'currentUrl'  => $request->getUri()->getPath(),
            'title'       => "Utilisateurs de l'application " . $application->getName(),
            'breadcrumb'  => ['/configuration' => 'Administration', '#' => "Utilisateurs de l'application " . $application->getName()],
            'application' => $application,
        ]);
    }
}
