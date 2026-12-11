<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Controller\View;

use Gaapse\Entity\Enum\AccountType;
use Gaapse\Entity\Enum\Rank;
use Gaapse\Entity\OrganizationsAssociation;
use Gaapse\Entity\User;
use Gaapse\Lib\ApplicationDAO;
use Gaapse\Lib\OrganizationDAO;
use Gaapse\Lib\OrganizationsAssociationDAO;
use Gaapse\Service\DomainAuthorizationPolicy;
use Gaapse\Service\GemelService;
use Gaapse\Service\OrganizationAssociationService;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Ramsey\Uuid\UuidInterface;
use Slim\Exception\HttpNotFoundException;
use Slim\Exception\HttpUnauthorizedException;

/**
 * AdministrationViewController to display administration.
 *
 * @package Gaapse\Controller\View
 *
 * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
 */
final class AdministrationViewController extends ViewController {
    private const string ADMINISTRATION_PATH = '/administration';

    private const string MODIFICATION_HISTORY_TITLE = 'Historique des modifications';

    public function __construct(
        ContainerInterface $container,
        private readonly OrganizationDAO $organizationDao,
        private readonly ApplicationDAO $applicationDao,
        private readonly DomainAuthorizationPolicy $domainAuthorizationPolicy,
        private readonly OrganizationAssociationService $organizationAssociationService
    ) {
        parent::__construct($container);
    }

    /**
     * Display domains administration.
     *
     * @param ServerRequestInterface $request  The request
     * @param ResponseInterface      $response The response
     *
     * @return ResponseInterface The response
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     */
    public function displayDomainsAdministration(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        $organizations = $this->organizationDao->getOrganizations();

        return $this->twig->render($response, 'admin-domain.html.twig', [
            'currentUrl'        => $request->getUri()->getPath(),
            'title'             => 'Administration des domaines',
            'breadcrumb'        => ['#' => 'Domaines'],
            'organizations'     => $organizations,
            'gemelAdminBaseUrl' => GemelService::buildGemelOrganisationAdministrationUrl(),
        ]);
    }

    /**
     * Display delegated organizations administration list for domain administrators.
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function displayDelegatedOrganizationsAdministration(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        $organizations = $this->buildDelegatedOrganizationsPayload($this->user);

        return $this->twig->render($response, 'admin-delegated-domains.html.twig', [
            'currentUrl'        => $request->getUri()->getPath(),
            'title'             => 'Mes organisations déléguées',
            'breadcrumb'        => ['#' => 'Mes organisations déléguées'],
            'organizations'     => $organizations,
            'gemelAdminBaseUrl' => GemelService::buildGemelOrganisationAdministrationUrl(),
        ]);
    }

    /**
     * Display delegated organizations history for domain administrators.
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function displayDelegatedOrganizationsHistory(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        return $this->twig->render($response, 'history.html.twig', [
            'currentUrl'  => $request->getUri()->getPath(),
            'title'       => self::MODIFICATION_HISTORY_TITLE,
            'breadcrumb'  => [$this->routeParser->urlFor('delegated_domains') => 'Mes organisations déléguées', '#' => self::MODIFICATION_HISTORY_TITLE],
            'logsAjaxUrl' => $this->routeParser->urlFor('action_load_delegated_logs'),
        ]);
    }

    /**
     * Display organization administration.
     *
     * @param ServerRequestInterface $request          The request
     * @param ResponseInterface      $response         The response
     * @param string                 $organizationName The organization name
     *
     * @return ResponseInterface The response
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     */
    public function displayOrganizationAdministration(ServerRequestInterface $request, ResponseInterface $response, string $organizationName): ResponseInterface {
        if ($this->user instanceof User) {
            if (Rank::ADMIN === $this->user->getRank()) {
                $breadcrumb = ['#' => 'Mon domaine : ' . $organizationName];
            } elseif (Rank::ADMINGN === $this->user->getRank()) {
                $breadcrumb = [self::ADMINISTRATION_PATH => 'Domaines', '#' => $organizationName];
            }
        }

        if ($this->user instanceof User && !$this->domainAuthorizationPolicy->canAdministerOrganization($this->user, $organizationName)) {
            throw new HttpUnauthorizedException($request);
        }

        $organizationsNames        = $this->container->get(OrganizationDAO::class)->getNameOfOrganizations();
        $flippedOrganizationsNames = array_flip($organizationsNames);
        if (!isset($flippedOrganizationsNames[$organizationName])) {
            throw new HttpNotFoundException($request, 'La collectivité ' . $organizationName . " n'existe pas.");
        }

        $mailDomains   = GemelService::getMailDomains();
        $isMailDomain  = in_array($organizationName, $mailDomains);
        $gemelAdminUrl = $isMailDomain ? GemelService::buildGemelOrganisationAdministrationUrl($organizationName) : null;

        $organization = $this->organizationDao->getOrganizationByName($organizationName);

        $organizationsAssociationsForUserForm = [];
        if (Rank::ADMINGN === $this->user->getRank()) {
            foreach ($this->container->get(OrganizationsAssociationDAO::class)->getOrganizationsAssociations() as $association) {
                if (!$association instanceof OrganizationsAssociation) {
                    continue;
                }

                $uuid = $association->getUuid();
                if (!$uuid instanceof UuidInterface) {
                    continue;
                }

                $organizationsAssociationsForUserForm[] = [
                    'uuid' => $uuid->toString(),
                    'name' => $association->getName(),
                ];
            }
        }

        return $this->twig->render($response, 'admin-organization.html.twig', [
            'currentUrl'                           => $request->getUri()->getPath(),
            'title'                                => 'Administration du domaine : ' . $organizationName,
            'breadcrumb'                           => $breadcrumb ?? [],
            'applications'                         => $this->applicationDao->getApplications(),
            'rankEnumFQCN'                         => Rank::class,
            'accountTypeEnumFQCN'                  => AccountType::class,
            'organizationName'                     => $organizationName,
            'organization'                         => $organization,
            'isMailDomain'                         => $isMailDomain,
            'gemelAdminUrl'                        => $gemelAdminUrl,
            'logs'                                 => $this->logDao->getLogsByDomain($organizationName),
            'organizationsAssociationsForUserForm' => $organizationsAssociationsForUserForm,
            'globalAdministrator'                  => true,
        ]);
    }

    /**
     * Display organization as domain administrator.
     *
     * @param ServerRequestInterface $request          The request
     * @param ResponseInterface      $response         The response
     * @param string                 $organizationName The organization name
     *
     * @return ResponseInterface The response
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     */
    public function displayOrganizationAsDomainAdministrator(ServerRequestInterface $request, ResponseInterface $response, string $organizationName): ResponseInterface {
        $mailDomains   = GemelService::getMailDomains();
        $isMailDomain  = in_array($organizationName, $mailDomains);
        $gemelAdminUrl = $isMailDomain ? GemelService::buildGemelOrganisationAdministrationUrl($organizationName) : null;

        return $this->twig->render($response, 'admin-organization.html.twig', [
            'currentUrl'          => $request->getUri()->getPath(),
            'title'               => 'Administration du domaine : ' . $organizationName,
            'breadcrumb'          => ['#' => 'Mon domaine'],
            'applications'        => $this->applicationDao->getApplications(),
            'rankEnumFQCN'        => Rank::class,
            'accountTypeEnumFQCN' => AccountType::class,
            'organizationName'    => $organizationName,
            'isMailDomain'        => $isMailDomain,
            'gemelAdminUrl'       => $gemelAdminUrl,
        ]);
    }

    /**
     * Display history.
     *
     * @param ServerRequestInterface $request  The request
     * @param ResponseInterface      $response The response
     *
     * @return ResponseInterface The response
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     */
    public function displayHistory(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        return $this->twig->render($response, 'history.html.twig', [
            'currentUrl' => $request->getUri()->getPath(),
            'title'      => self::MODIFICATION_HISTORY_TITLE,
            'breadcrumb' => [self::ADMINISTRATION_PATH => 'Domaines', '#' => self::MODIFICATION_HISTORY_TITLE],
        ]);
    }

    /**
     * Display domain history.
     *
     * @param ServerRequestInterface $request          The request
     * @param ResponseInterface      $response         The response
     * @param string                 $organizationName The organization name
     *
     * @return ResponseInterface The response
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     */
    public function displayDomainHistory(ServerRequestInterface $request, ResponseInterface $response, string $organizationName): ResponseInterface {
        if ($this->user instanceof User && !$this->domainAuthorizationPolicy->canAdministerOrganization($this->user, $organizationName)) {
            throw new HttpUnauthorizedException($request);
        }

        return $this->twig->render($response, 'history.html.twig', [
            'currentUrl'       => $request->getUri()->getPath(),
            'title'            => self::MODIFICATION_HISTORY_TITLE,
            'breadcrumb'       => [self::ADMINISTRATION_PATH => 'Domaines', '/administration/' . $organizationName => $organizationName, '#' => self::MODIFICATION_HISTORY_TITLE],
            'organizationName' => $organizationName,
        ]);
    }

    /**
     * Build delegated organizations payload from cached organization list.
     *
     * @return array{totalUsers: int, totalDeactivatedUsers: int, totalOrganizations: int, rows: array<int, mixed>}
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    private function buildDelegatedOrganizationsPayload(User $user): array {
        $delegatedNames = $this->organizationAssociationService->getOrganizationsByAuthorisedAdmin($user);
        $allowedNames   = array_fill_keys($delegatedNames, true);

        $allOrganizations = $this->organizationDao->getOrganizations();
        $rows             = [];
        $totalUsers       = 0;
        $totalDeactivated = 0;

        foreach ($allOrganizations['rows'] as $organization) {
            if (!isset($allowedNames[$organization->getName()])) {
                continue;
            }

            $rows[] = $organization;
            $totalUsers += $organization->getNumberOfUsers() ?? 0;
            $totalDeactivated += $organization->getNumberOfDeactivatedUsers() ?? 0;
        }

        return [
            'totalUsers'            => $totalUsers,
            'totalDeactivatedUsers' => $totalDeactivated,
            'totalOrganizations'    => count($rows),
            'rows'                  => $rows,
        ];
    }
}
