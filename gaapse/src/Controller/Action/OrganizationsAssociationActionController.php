<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Controller\Action;

use Gaapse\Entity\Exception\GaapseException;
use Gaapse\Entity\OrganizationsAssociation;
use Gaapse\Lib\OrganizationsAssociationDAO;
use Gaapse\Utils\ArrayUtils;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Ramsey\Uuid\Rfc4122\UuidV7;

/**
 * OrganizationsAssociationActionController.
 *
 * @package Gaapse\Controller\Action
 *
 * @author  Xavier MADIOT <x.madiot@girondenumerique.fr>
 */
final class OrganizationsAssociationActionController extends ActionController {
    /**
     * Add organizations association.
     *
     * @param ServerRequestInterface $request  The request
     * @param ResponseInterface      $response The response
     *
     * @return ResponseInterface The response
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    public function add(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        $params = $request->getParsedBody();
        if ($this->checkParams($request, $params)) {
            $organisationsAssociation = $this->getOrganizationsAssociationFromRequest($request);
            $this->container->get(OrganizationsAssociationDAO::class)->addOrganizationsAssociation($organisationsAssociation);

            return $response->withHeader('Location', '/configuration')->withStatus(302);
        }

        return $response;
    }

    /**
     * Edit organizations association.
     *
     * @param ServerRequestInterface $request                      The request
     * @param ResponseInterface      $response                     The response
     * @param string                 $organizationsAssociationUuid The organizations association UUID
     *
     * @return ResponseInterface The response
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    public function edit(ServerRequestInterface $request, ResponseInterface $response, string $organizationsAssociationUuid): ResponseInterface {
        if (!UuidV7::isValid($organizationsAssociationUuid)) {
            return $response->withStatus(400);
        }

        $params = $request->getParsedBody();
        if ($this->checkParams($request, $params)) {
            $organizationsAssociation = $this->getOrganizationsAssociationFromRequest($request, $organizationsAssociationUuid);
            $this->container->get(OrganizationsAssociationDAO::class)->updateOrganizationsAssociation($organizationsAssociation);

            return $response->withHeader('Location', '/configuration')->withStatus(302);
        }

        return $response;
    }

    /**
     * Delete organizations association.
     *
     * @param ServerRequestInterface $request  The request
     * @param ResponseInterface      $response The response
     *
     * @return ResponseInterface The response
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    public function delete(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        $params = $request->getParsedBody();
        if ($this->checkParams($request, $params)) {
            $uuid = ArrayUtils::get($params, 'organizations-association-uuid');
            if (null !== $uuid && UuidV7::isValid($uuid)) {
                $this->container->get(OrganizationsAssociationDAO::class)->deleteOrganizationsAssociationByUuid($uuid);
            }

            return $response->withHeader('Location', '/configuration')->withStatus(302);
        }

        return $response;
    }

    /**
     * Load organizations associations.
     *
     * @param ServerRequestInterface $request  The request
     * @param ResponseInterface      $response The response
     *
     * @return ResponseInterface The response
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    public function load(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        $params = $request->getParsedBody();
        if ($this->checkParams($request, $params)) {
            $organizationsAssociations = $this->container->get(OrganizationsAssociationDAO::class)->getOrganizationsAssociations();
            $data                      = [
                'totalOrganizationsAssociations' => count($organizationsAssociations),
                'total'                          => count($organizationsAssociations),
                'rows'                           => $organizationsAssociations,
            ];
            $response->getBody()->write(json_encode($data));

            return $response->withHeader('Content-Type', 'application/json');
        }

        return $response;
    }

    /**
     * Build an OrganizationsAssociation from request body.
     *
     * @param string|null $uuidFromPath when provided (edit flow), use this UUID and ignore form; when null (add flow), use form UUID or generate new
     */
    private function getOrganizationsAssociationFromRequest(ServerRequestInterface $request, ?string $uuidFromPath = null): OrganizationsAssociation {
        $params                           = $request->getParsedBody();
        $organizationsAssociationFormData = $params['organizations-association'] ?? throw new GaapseException('Organizations association form data not found', 400);

        ['uuid' => $uuid, 'name' => $name, 'organizations' => $organizations, 'authorizedAdministrators' => $authorizedAdministrators] = $organizationsAssociationFormData + ['uuid' => null, 'name' => null, 'organizations' => [], 'authorizedAdministrators' => []];

        if (null !== $uuidFromPath) {
            $uuid = UuidV7::fromString($uuidFromPath);
        } elseif (null !== $uuid && UuidV7::isValid($uuid)) {
            $uuid = UuidV7::fromString($uuid);
        } else {
            $uuid = UuidV7::uuid7();
        }

        $organizationsAssociation = new OrganizationsAssociation();
        $organizationsAssociation->setUuid($uuid);
        $organizationsAssociation->setName((string) ($name ?? ''));
        $organizationsAssociation->setOrganizations($organizations);
        $organizationsAssociation->setAuthorizedAdministrators($authorizedAdministrators);

        return $organizationsAssociation;
    }
}
