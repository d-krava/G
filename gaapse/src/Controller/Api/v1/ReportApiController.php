<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Controller\Api\v1;

use Fig\Http\Message\StatusCodeInterface;
use Gaapse\Controller\Api\ApiController;
use Gaapse\Entity\Enum\AccountType;
use Gaapse\Entity\User;
use Gaapse\Lib\OrganizationDAO;
use Gaapse\Lib\UserDAO;
use Gaapse\Utils\APIUtils;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Report controller class to manage data reports.
 *
 * @package Gaapse\Controller\Api\v1
 *
 * @author  William BLANC-DIT-JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
final class ReportApiController extends ApiController {
    public function __construct(private readonly OrganizationDAO $organizationDao, private readonly UserDAO $userDao) {
    }

    /**
     * Get report organizations data.
     *
     * @param ServerRequestInterface $request  The request
     * @param ResponseInterface      $response The response
     *
     * @return ResponseInterface The response
     */
    #[OA\Get(
        path: '/rapport/collectivites',
        operationId: 'getReportOrganizationsData',
        description: "Liste des domaines gérés avec les informations comme le nombre d'utilisateurs, le nombre d'administrateurs, etc.",
        summary: 'Liste des collectivités avec les informations de base',
        tags: ['Rapport']
    )]
    #[OA\Response(response: StatusCodeInterface::STATUS_OK, description: 'Succès, liste des collectivités récupérée.', content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse'))]
    #[OA\Response(response: StatusCodeInterface::STATUS_UNAUTHORIZED, description: "Informations d'authentification invalides.")]
    #[OA\Response(response: StatusCodeInterface::STATUS_FORBIDDEN, description: "Vous n'êtes pas autorisé à accéder à cette ressource.")]
    #[OA\Response(response: StatusCodeInterface::STATUS_NOT_FOUND, description: 'Service introuvable ou non implémenté.')]
    #[OA\Response(response: StatusCodeInterface::STATUS_INTERNAL_SERVER_ERROR, description: "Une erreur interne s'est produite lors du traitement de votre requête.")]
    public function getReportOrganizationsData(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        $organizations = $this->organizationDao->getOrganizations();

        return APIUtils::writeResponse(
            response: $response,
            code: StatusCodeInterface::STATUS_OK,
            message: 'Liste des collectivités avec données.',
            startTime: $request->getAttribute('startTime'),
            success: true,
            results: $organizations['rows']
        );
    }

    /**
     * Get report organization account types data.
     *
     * @param ServerRequestInterface $request          The request
     * @param ResponseInterface      $response         The response
     * @param string                 $organizationName The organization name
     *
     * @return ResponseInterface The response
     */
    #[OA\Get(
        path: '/rapport/collectivite/{organizationName}/types-de-compte',
        operationId: 'getReportOrganizationAccountTypesData',
        description: "Nombre d'utilisateurs de la collectivité par type de compte.",
        summary: 'Type de compte dans la collectivité.',
        tags: ['Rapport']
    )]
    #[OA\Parameter(
        name: 'organizationName',
        description: 'Nom de la collectivité',
        in: 'path',
        required: true,
        schema: new OA\Schema(type: 'string')
    )]
    #[OA\Response(response: StatusCodeInterface::STATUS_OK, description: 'Succès, liste des types de compte récupérée.', content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse'))]
    #[OA\Response(response: StatusCodeInterface::STATUS_UNAUTHORIZED, description: "Informations d'authentification invalides.")]
    #[OA\Response(response: StatusCodeInterface::STATUS_FORBIDDEN, description: "Vous n'êtes pas autorisé à accéder à cette ressource.")]
    #[OA\Response(response: StatusCodeInterface::STATUS_NOT_FOUND, description: 'Service introuvable ou non implémenté.')]
    #[OA\Response(response: StatusCodeInterface::STATUS_INTERNAL_SERVER_ERROR, description: "Une erreur interne s'est produite lors du traitement de votre requête.")]
    public function getReportOrganizationAccountTypesData(ServerRequestInterface $request, ResponseInterface $response, string $organizationName): ResponseInterface {
        $startTime     = $request->getAttribute('startTime');
        $organizations = $this->organizationDao->getNameOfOrganizations();

        if (!in_array($organizationName, $organizations)) {
            return APIUtils::writeResponse(
                response: $response,
                code: StatusCodeInterface::STATUS_NOT_FOUND,
                message: 'La collectivité ' . $organizationName . " n'existe pas.",
                startTime: $startTime,
                success: false
            );
        }

        return APIUtils::writeResponse(
            response: $response,
            code: StatusCodeInterface::STATUS_OK,
            message: 'Liste des types de compte de la collectivité ' . $organizationName,
            startTime: $startTime,
            success: true,
            results: $this->getAccountTypes($organizationName)
        );
    }

    /**
     * Get report organization account list.
     *
     * @param ServerRequestInterface $request          The request
     * @param ResponseInterface      $response         The response
     * @param string                 $organizationName The organization name
     *
     * @return ResponseInterface The response
     */
    #[OA\Get(
        path: '/rapport/collectivite/{organizationName}/liste-utilisateurs',
        operationId: 'getReportOrganizationAccountList',
        description: 'Liste des utilisateurs de la collectivité.',
        summary: 'Liste des utilisateurs dans la collectivité.',
        security: [['api_key' => []]],
        tags: ['Rapport']
    )]
    #[OA\Parameter(
        name: 'organizationName',
        description: 'domaine de la collectivité',
        in: 'path',
        required: true,
        schema: new OA\Schema(type: 'string')
    )]
    #[OA\Response(response: StatusCodeInterface::STATUS_OK, description: 'Succès, liste des domaines récupérée.', content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse'))]
    #[OA\Response(response: StatusCodeInterface::STATUS_UNAUTHORIZED, description: "Informations d'authentification invalides.")]
    #[OA\Response(response: StatusCodeInterface::STATUS_FORBIDDEN, description: "Vous n'êtes pas autorisé à accéder à cette ressource.")]
    #[OA\Response(response: StatusCodeInterface::STATUS_NOT_FOUND, description: 'Service introuvable ou non implémenté.')]
    #[OA\Response(response: StatusCodeInterface::STATUS_INTERNAL_SERVER_ERROR, description: "Une erreur interne s'est produite lors du traitement de votre requête.")]
    public function getReportOrganizationAccountList(ServerRequestInterface $request, ResponseInterface $response, string $organizationName): ResponseInterface {
        $startTime     = $request->getAttribute('startTime');
        $organizations = $this->organizationDao->getNameOfOrganizations();
        if (!in_array($organizationName, $organizations)) {
            return APIUtils::writeResponse(
                response: $response,
                code: StatusCodeInterface::STATUS_NOT_FOUND,
                message: 'La collectivité ' . $organizationName . " n'existe pas.",
                startTime: $startTime,
                success: false
            );
        }

        $users = $this->userDao->getUsersByOrganization($organizationName);
        // remove useless logs
        array_walk($users, function (User $user, int|string $_key): void {
            $user->setLogs([]);
        });

        return APIUtils::writeResponse(
            response: $response,
            code: StatusCodeInterface::STATUS_OK,
            message: 'Liste des comptes utilisateurs de la collectivité ' . $organizationName,
            startTime: $startTime,
            success: true,
            results: $users
        );
    }

    /**
     * Get account types for an organization.
     *
     * @param string $organizationName Organization name
     *
     * @return array<string, int> Account types
     */
    private function getAccountTypes(string $organizationName): array {
        $users = $this->userDao->getUsersByOrganization($organizationName);

        $initCounts = [AccountType::AGENT->name => 0, AccountType::ELU->name => 0, AccountType::FONCTIONNEL->name => 0];

        $accountTypeList = array_map(fn (User $user): string => $user->getAccountType()->name, $users);
        $counts          = array_count_values($accountTypeList) + $initCounts;
        ksort($counts);

        return $counts;
    }
}
