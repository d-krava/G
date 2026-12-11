<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Controller\Action;

use Gaapse\Entity\Log;
use Gaapse\Entity\User;
use Gaapse\Service\DomainAuthorizationPolicy;
use Gaapse\Service\OrganizationAssociationService;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Exception\HttpUnauthorizedException;
use Slim\Psr7\Stream;

/**
 * LogActionController.
 *
 * @package Gaapse\Controller\Action
 *
 * @author  Alexis ZUCHER <a.zucher@girondenumerique.fr>
 */
final class LogActionController extends ActionController {
    public function __construct(
        ContainerInterface $container,
        private readonly DomainAuthorizationPolicy $domainAuthorizationPolicy,
        private readonly OrganizationAssociationService $organizationAssociationService
    ) {
        parent::__construct($container);
    }

    /**
     * Load logs.
     *
     * @param ServerRequestInterface $request  The request
     * @param ResponseInterface      $response The response
     *
     * @return ResponseInterface The response
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     */
    public function loadLogs(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        /** retrieve cached json file handler of all domains logs, then stream it in the response */
        $fh     = $this->logDao->getCachedDomainsLogs();
        $stream = new Stream($fh);

        return $response->withBody($stream)
            ->withHeader('Content-Type', 'application/json')
        ;
    }

    /**
     * Load logs by domain.
     *
     * @param ServerRequestInterface $request          The request
     * @param ResponseInterface      $response         The response
     * @param string                 $organizationName The organization name
     *
     * @return ResponseInterface The response
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     */
    public function loadLogsDomain(ServerRequestInterface $request, ResponseInterface $response, string $organizationName): ResponseInterface {
        if ($this->user instanceof User && !$this->domainAuthorizationPolicy->canAdministerOrganization($this->user, $organizationName)) {
            throw new HttpUnauthorizedException($request);
        }

        $logs = $this->logDao->getLogsByDomain($organizationName);
        $data = ['total' => count($logs), 'totalNotFiltered' => count($logs), 'rows' => $logs];
        $response->getBody()->write(json_encode($data));

        return $response->withHeader('Content-Type', 'application/json');
    }

    /**
     * Load logs by domain.
     *
     * @param ServerRequestInterface $request          The request
     * @param ResponseInterface      $response         The response
     * @param string                 $organizationName The organization name
     * @param int                    $uid              The user ID
     *
     * @return ResponseInterface The response
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     */
    public function loadUserLogs(ServerRequestInterface $request, ResponseInterface $response, string $organizationName, int $uid): ResponseInterface {
        if ($this->user instanceof User && !$this->domainAuthorizationPolicy->canAdministerOrganization($this->user, $organizationName)) {
            throw new HttpUnauthorizedException($request);
        }

        $logs = $this->logDao->getLogsByUser($organizationName, $uid);
        $response->getBody()->write(json_encode($logs));

        return $response->withHeader('Content-Type', 'application/json');
    }

    /**
     * Load logs for delegated organizations for ADMIN users only.
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function loadDelegatedDomainsLogs(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        $delegatedOrganizations = $this->organizationAssociationService->getOrganizationsByAuthorisedAdmin($this->user);
        $logs                   = [];

        foreach ($delegatedOrganizations as $organizationName) {
            $domainLogs = $this->logDao->getLogsByDomain($organizationName) ?? [];
            foreach ($domainLogs as $log) {
                $logs[] = $log;
            }
        }

        usort($logs, static fn (Log $a, Log $b): int => strcmp((string) $b->getDate(), (string) $a->getDate()));

        $response->getBody()->write(json_encode([
            'total'            => count($logs),
            'totalNotFiltered' => count($logs),
            'rows'             => $logs,
        ]));

        return $response->withHeader('Content-Type', 'application/json');
    }
}
