<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Controller\Action;

use Gaapse\Entity\Enum\Action;
use Gaapse\Entity\Exception\GaapseException;
use Gaapse\Entity\Exception\OrganizationAlreadyExistsException;
use Gaapse\Lib\OrganizationDAO;
use Gaapse\Service\OrganizationAssociationService;
use Gaapse\Service\OrganizationService;
use Gaapse\Utils\ArrayUtils;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * OrganizationActionController.
 *
 * @package Gaapse\Controller\Action
 *
 * @author  Alexis ZUCHER <a.zucher@girondenumerique.fr>
 */
final class OrganizationActionController extends ActionController {
    private readonly OrganizationDAO $organizationDao;

    private readonly OrganizationService $organizationService;

    public function __construct(ContainerInterface $container, private readonly OrganizationAssociationService $organizationAssociationService) {
        parent::__construct($container);
        $this->organizationDao     = $container->get(OrganizationDAO::class);
        $this->organizationService = $container->get(OrganizationService::class);
    }

    public function load(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        $organizations = $this->organizationDao->getOrganizations();
        $response->getBody()->write(json_encode($organizations));

        return $response->withHeader('Content-Type', 'application/json');
    }

    /**
     * Load delegated organizations for ADMIN users only.
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function loadDelegatedOrganizations(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        $delegatedNames = $this->organizationAssociationService->getOrganizationsByAuthorisedAdmin($this->user);
        $allowedNames   = array_fill_keys($delegatedNames, true);

        // Fast path: avoid loading and scanning cached organizations when no delegated domain exists.
        if ([] === $allowedNames) {
            $response->getBody()->write(json_encode([
                'totalUsers'            => 0,
                'totalDeactivatedUsers' => 0,
                'totalOrganizations'    => 0,
                'rows'                  => [],
            ]));

            return $response->withHeader('Content-Type', 'application/json');
        }

        $organizationsData = $this->organizationDao->getOrganizations();
        $filteredRows      = [];
        $totalUsers        = 0;
        $totalDeactivated  = 0;

        foreach ($organizationsData['rows'] as $organization) {
            // Stop scanning as soon as all delegated domains have been matched.
            if ([] === $allowedNames) {
                break;
            }

            if (!isset($allowedNames[$organization->getName()])) {
                continue;
            }

            unset($allowedNames[$organization->getName()]);
            $filteredRows[] = $organization;
            $totalUsers += $organization->getNumberOfUsers() ?? 0;
            $totalDeactivated += $organization->getNumberOfDeactivatedUsers() ?? 0;
        }

        $response->getBody()->write(json_encode([
            'totalUsers'            => $totalUsers,
            'totalDeactivatedUsers' => $totalDeactivated,
            'totalOrganizations'    => count($filteredRows),
            'rows'                  => $filteredRows,
        ]));

        return $response->withHeader('Content-Type', 'application/json');
    }

    /**
     * Add organization.
     *
     * @param ServerRequestInterface $request  The request
     * @param ResponseInterface      $response The response
     *
     * @return ResponseInterface The response
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     */
    public function add(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        $params = $request->getParsedBody();
        if ($this->checkParams($request, $params)) {
            $url               = ArrayUtils::get($params, 'current-url');
            $organizationName  = ArrayUtils::get($params, 'organization-name');
            $organizationSiret = ArrayUtils::get($params, 'siret-number');

            try {
                $result = $this->organizationService->create(
                    (string) $organizationName,
                    (string) $organizationSiret,
                    $this->user
                );
                $this->flash->add(
                    $result->fullySynced ? 'success' : 'warning',
                    htmlspecialchars($result->message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                );
            } catch (OrganizationAlreadyExistsException $alreadyExistsException) {
                $this->flash->add('warning', htmlspecialchars($alreadyExistsException->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
            } catch (GaapseException $gaapseException) {
                $this->flash->add('warning', htmlspecialchars($gaapseException->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
            }

            return $response->withHeader('Location', $url)->withStatus(302);
        }

        return $response;
    }

    /**
     * Edit organization siret.
     *
     * @param ServerRequestInterface $request  The request
     * @param ResponseInterface      $response The response
     *
     * @return ResponseInterface The response
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     */
    public function editSiret(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        $params = $request->getParsedBody();
        if ($this->checkParams($request, $params)) {
            $url               = ArrayUtils::get($params, 'current-url');
            $organizationName  = ArrayUtils::get($params, 'organization-name');
            $organizationSiret = ArrayUtils::get($params, 'siret-number');

            try {
                $result = $this->organizationService->updateSiret(
                    (string) $organizationName,
                    (string) $organizationSiret,
                    $this->user
                );
                $this->flash->add(
                    $result->fullySynced ? 'success' : 'warning',
                    htmlspecialchars($result->message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                );
            } catch (GaapseException $gaapseException) {
                $this->flash->add('warning', htmlspecialchars($gaapseException->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
            }

            return $response->withHeader('Location', $url)->withStatus(302);
        }

        return $response;
    }

    /**
     * Delete organization.
     *
     * @param ServerRequestInterface $request  The request
     * @param ResponseInterface      $response The response
     *
     * @return ResponseInterface The response
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     */
    public function delete(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        $params = $request->getParsedBody();
        if ($this->checkParams($request, $params)) {
            $url                = ArrayUtils::get($params, 'current-url');
            $organizationName   = ArrayUtils::get($params, 'organization-name');
            $deleteConfirmation = ArrayUtils::get($params, 'delete-confirmation');

            if (empty($deleteConfirmation) || 0 !== strcmp(strtolower((string) $deleteConfirmation), 'oui')) {
                $this->flash->add('warning', 'Il semblerait que vous ayez mal saisi la confirmation de suppression, ou vous ne confirmez pas celle-ci');
            } elseif ($this->organizationDao->deleteOrganization($organizationName)) {
                $logMessage = 'Le domaine ' . $organizationName . ' a été supprimée par ' . $this->user->getFirstname() . ' ' . $this->user->getLastname();
                $this->registerLog(Action::DELETEORGANIZATION, $logMessage, $this->user, $organizationName);
                $this->flash->add('success', 'Le domaine ' . $organizationName . ' a bien &eacute;t&eacute; supprim&eacute;');
            } else {
                $this->flash->add('warning', 'Le domaine ' . $organizationName . ' a &eacute;t&eacute; supprim&eacute; partiellement sur certains serveurs LDAP. Une incoh&eacute;rence temporaire est possible.');
            }

            return $response->withHeader('Location', $url)->withStatus(302);
        }

        return $response;
    }
}
