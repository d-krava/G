<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Controller\View;

use Gaapse\Entity\OrganizationsAssociation;
use Gaapse\Lib\OrganizationDAO;
use Gaapse\Lib\OrganizationsAssociationDAO;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * OrganizationsAssociationViewController to display organizations associations edition page.
 *
 * @package Gaapse\Controller\View
 *
 * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
 */
final class OrganizationsAssociationViewController extends ViewController {
    private readonly OrganizationDAO $organizationDao;

    private readonly OrganizationsAssociationDAO $organizationsAssociationDao;

    public function __construct(ContainerInterface $container) {
        parent::__construct($container);
        $this->organizationDao             = $container->get(OrganizationDAO::class);
        $this->organizationsAssociationDao = $container->get(OrganizationsAssociationDAO::class);
    }

    public function create(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        $organizations = $this->organizationDao->getNameOfOrganizations();
        $formActionUrl = $this->routeParser->urlFor('action_add_organizations_association');

        return $this->twig->render($response, 'organizations-association-edition.html.twig', [
            'currentUrl'               => $request->getUri()->getPath(),
            'organizations'            => $organizations,
            'organizationsAssociation' => null,
            'formActionUrl'            => $formActionUrl,
            'title'                    => "Cr&eacute;ation d'un regroupement de collectivit&eacute;s",
            'breadcrumb'               => ['/configuration' => 'Configuration', '#' => "Cr&eacute;ation d'un regroupement de collectivit&eacute;s"],
        ]);
    }

    public function edit(ServerRequestInterface $request, ResponseInterface $response, string $organizationsAssociationUuid): ResponseInterface {
        $association = $this->organizationsAssociationDao->getOrganizationsAssociationByUuid($organizationsAssociationUuid);
        if (!$association instanceof OrganizationsAssociation) {
            return $response->withStatus(404);
        }

        $organizations = $this->organizationDao->getNameOfOrganizations();
        $formActionUrl = $this->routeParser->urlFor('action_edit_organizations_association', ['organizationsAssociationUuid' => $association->getUuid()->toString()]);

        return $this->twig->render($response, 'organizations-association-edition.html.twig', [
            'currentUrl'               => $request->getUri()->getPath(),
            'organizations'            => $organizations,
            'organizationsAssociation' => $association,
            'formActionUrl'            => $formActionUrl,
            'title'                    => "&Eacute;dition d'un regroupement de collectivit&eacute;s : " . $association->getName(),
            'breadcrumb'               => ['/configuration' => 'Configuration', '#' => "&Eacute;dition d'un regroupement de collectivit&eacute;s"],
        ]);
    }
}
