<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Controller\Api\v1;

use Fig\Http\Message\StatusCodeInterface;
use Gaapse\Controller\Api\ApiController;
use Gaapse\Dto\OrganizationApiRequest;
use Gaapse\Entity\Exception\OrganizationAlreadyExistsException;
use Gaapse\Entity\Organization;
use Gaapse\Lib\OrganizationDAO;
use Gaapse\Service\OrganizationService;
use Gaapse\Utils\APIUtils;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Organization controller class to manage organization.
 *
 * @package Gaapse\Controller\Api\v1
 *
 * @author  Xavier MADIOT <x.madiot@girondenumerique.fr>
 */
final class OrganizationAPIController extends ApiController {
    public function __construct(
        private readonly OrganizationDAO $organizationDao,
        private readonly OrganizationService $organizationService,
    ) {
    }

    /**
     * Create an organization.
     *
     * @param ServerRequestInterface $request  The request
     * @param ResponseInterface      $response The response
     *
     * @return ResponseInterface The response
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    #[OA\Post(
        path: '/collectivite',
        operationId: 'addOrganization',
        description: "Service de création d'une collectivité sur le serveur OpenLDAP du syndicat mixte Gironde Numérique régi par l'application GAAPSE. Le numéro SIRET est obligatoire.",
        summary: "Service de création d'une collectivité",
        security: [['api_key' => []]],
        tags: ['Collectivité']
    )]
    #[OA\RequestBody(
        description: 'Collectivité à créer',
        required: true,
        content: new OA\JsonContent(
            required: ['organization', 'executor'],
            properties: [
                new OA\Property(
                    property: 'organization',
                    required: ['name', 'siret'],
                    properties: [
                        new OA\Property(
                            property: 'name',
                            description: 'Nom de domaine de la collectivité',
                            type: 'string',
                            example: 'exemple.fr'
                        ),
                        new OA\Property(
                            property: 'siret',
                            description: 'Numéro SIRET (14 chiffres)',
                            type: 'string',
                            example: '12345678901234'
                        ),
                    ],
                    type: 'object'
                ),
                new OA\Property(
                    property: 'executor',
                    description: "L'identifiant avec @domain de l'exécutant (Administrateur GN).",
                    type: 'string',
                    example: 'p.nom@ma-collectivite.fr'
                ),
            ]
        )
    )]
    #[OA\Response(
        response: StatusCodeInterface::STATUS_CREATED,
        description: 'Succès, la collectivité a bien été créée.',
        content: new OA\JsonContent(
            ref: '#/components/schemas/ApiResponse',
            example: [
                'code'    => StatusCodeInterface::STATUS_CREATED,
                'message' => 'La collectivité exemple.fr a bien été créée.',
                'success' => true,
                'results' => [
                    'name'  => 'exemple.fr',
                    'siret' => '12345678901234',
                ],
                'time'    => 85,
            ]
        )
    )]
    #[OA\Response(
        response: StatusCodeInterface::STATUS_BAD_REQUEST,
        description: 'Requête erronée, il se peut que le(s) paramètre(s) soi(en)t mal saisi(s).',
        content: new OA\JsonContent(
            ref: '#/components/schemas/ApiResponse',
            example: [
                'code'    => StatusCodeInterface::STATUS_BAD_REQUEST,
                'message' => 'Le numéro SIRET doit contenir 14 chiffres.',
                'success' => false,
                'results' => null,
                'time'    => 12,
            ]
        )
    )]
    #[OA\Response(
        response: StatusCodeInterface::STATUS_UNAUTHORIZED,
        description: "Informations d'authentification invalides.",
        content: new OA\JsonContent(
            ref: '#/components/schemas/ApiResponse',
            example: [
                'code'    => StatusCodeInterface::STATUS_UNAUTHORIZED,
                'message' => "Informations d'authentification invalides.",
                'success' => false,
                'results' => null,
                'time'    => 3,
            ]
        )
    )]
    #[OA\Response(
        response: StatusCodeInterface::STATUS_FORBIDDEN,
        description: "Vous n'êtes pas autorisé à accéder à cette ressource.",
        content: new OA\JsonContent(
            ref: '#/components/schemas/ApiResponse',
            example: [
                'code'    => StatusCodeInterface::STATUS_FORBIDDEN,
                'message' => "Vous n'êtes pas autorisé à accéder à cette ressource.",
                'success' => false,
                'results' => null,
                'time'    => 18,
            ]
        )
    )]
    #[OA\Response(
        response: StatusCodeInterface::STATUS_NOT_FOUND,
        description: "L'exécutant n'existe pas.",
        content: new OA\JsonContent(
            ref: '#/components/schemas/ApiResponse',
            example: [
                'code'    => StatusCodeInterface::STATUS_NOT_FOUND,
                'message' => "L'exécutant p.nom@ma-collectivite.fr n'existe pas.",
                'success' => false,
                'results' => null,
                'time'    => 22,
            ]
        )
    )]
    #[OA\Response(
        response: StatusCodeInterface::STATUS_CONFLICT,
        description: 'La collectivité existe déjà.',
        content: new OA\JsonContent(
            ref: '#/components/schemas/ApiResponse',
            example: [
                'code'    => StatusCodeInterface::STATUS_CONFLICT,
                'message' => 'La collectivité exemple.fr existe déjà.',
                'success' => false,
                'results' => [
                    'name'  => 'exemple.fr',
                    'siret' => '98765432109876',
                ],
                'time'    => 30,
            ]
        )
    )]
    #[OA\Response(response: StatusCodeInterface::STATUS_INTERNAL_SERVER_ERROR, description: "Une erreur interne s'est produite lors du traitement de votre requête.")]
    public function addOrganization(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        $startTime = $request->getAttribute('startTime');

        try {
            $result = $this->organizationService->createFromApi(
                OrganizationApiRequest::fromJson($request->getBody()->getContents())
            );
        } catch (OrganizationAlreadyExistsException $organizationAlreadyExistsException) {
            return APIUtils::writeResponse(
                response: $response,
                code: StatusCodeInterface::STATUS_CONFLICT,
                message: $organizationAlreadyExistsException->getMessage(),
                startTime: $startTime,
                success: false,
                results: $organizationAlreadyExistsException->toResultsArray()
            );
        }

        $response = APIUtils::writeResponse(
            response: $response,
            code: StatusCodeInterface::STATUS_CREATED,
            message: $result->message,
            startTime: $startTime,
            success: true,
            results: $result->toResultsArray()
        );

        return $response->withHeader(
            'Location',
            '/api/v1/collectivite/' . rawurlencode($result->name)
        );
    }

    /**
     * Update organization SIRET.
     *
     * @param ServerRequestInterface $request          The request
     * @param ResponseInterface      $response         The response
     * @param string                 $organizationName The organization name
     *
     * @return ResponseInterface The response
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    #[OA\Patch(
        path: '/collectivite/{organizationName}',
        operationId: 'updateOrganizationSiret',
        description: "Service de modification du numéro SIRET d'une collectivité sur le serveur OpenLDAP du syndicat mixte Gironde Numérique régi par l'application GAAPSE.",
        summary: "Service de modification du SIRET d'une collectivité",
        security: [['api_key' => []]],
        tags: ['Collectivité']
    )]
    #[OA\Parameter(
        name: 'organizationName',
        description: 'Nom de la collectivité',
        in: 'path',
        required: true,
        schema: new OA\Schema(type: 'string')
    )]
    #[OA\RequestBody(
        description: 'SIRET à appliquer à la collectivité',
        required: true,
        content: new OA\JsonContent(
            required: ['organization', 'executor'],
            properties: [
                new OA\Property(
                    property: 'organization',
                    required: ['siret'],
                    properties: [
                        new OA\Property(
                            property: 'siret',
                            description: 'Numéro SIRET (14 chiffres)',
                            type: 'string',
                            example: '12345678901234'
                        ),
                    ],
                    type: 'object'
                ),
                new OA\Property(
                    property: 'executor',
                    description: "L'identifiant avec @domain de l'exécutant (Administrateur GN).",
                    type: 'string',
                    example: 'p.nom@ma-collectivite.fr'
                ),
            ]
        )
    )]
    #[OA\Response(
        response: StatusCodeInterface::STATUS_OK,
        description: 'Succès, le SIRET a bien été modifié.',
        content: new OA\JsonContent(
            ref: '#/components/schemas/ApiResponse',
            example: [
                'code'    => StatusCodeInterface::STATUS_OK,
                'message' => 'Le SIRET du domaine exemple.fr a bien été modifié.',
                'success' => true,
                'results' => [
                    'name'  => 'exemple.fr',
                    'siret' => '12345678901234',
                ],
                'time'    => 47,
            ]
        )
    )]
    #[OA\Response(
        response: StatusCodeInterface::STATUS_BAD_REQUEST,
        description: 'Requête erronée, il se peut que le(s) paramètre(s) soi(en)t mal saisi(s).',
        content: new OA\JsonContent(
            ref: '#/components/schemas/ApiResponse',
            example: [
                'code'    => StatusCodeInterface::STATUS_BAD_REQUEST,
                'message' => 'Le numéro SIRET doit contenir 14 chiffres.',
                'success' => false,
                'results' => null,
                'time'    => 9,
            ]
        )
    )]
    #[OA\Response(
        response: StatusCodeInterface::STATUS_UNAUTHORIZED,
        description: "Informations d'authentification invalides.",
        content: new OA\JsonContent(
            ref: '#/components/schemas/ApiResponse',
            example: [
                'code'    => StatusCodeInterface::STATUS_UNAUTHORIZED,
                'message' => "Informations d'authentification invalides.",
                'success' => false,
                'results' => null,
                'time'    => 2,
            ]
        )
    )]
    #[OA\Response(
        response: StatusCodeInterface::STATUS_FORBIDDEN,
        description: "Vous n'êtes pas autorisé à accéder à cette ressource.",
        content: new OA\JsonContent(
            ref: '#/components/schemas/ApiResponse',
            example: [
                'code'    => StatusCodeInterface::STATUS_FORBIDDEN,
                'message' => "Vous n'êtes pas autorisé à accéder à cette ressource.",
                'success' => false,
                'results' => null,
                'time'    => 15,
            ]
        )
    )]
    #[OA\Response(
        response: StatusCodeInterface::STATUS_NOT_FOUND,
        description: "La collectivité ou l'exécutant n'existe pas.",
        content: new OA\JsonContent(
            ref: '#/components/schemas/ApiResponse',
            examples: [
                'collectivite_introuvable' => new OA\Examples(
                    example: 'collectivite_introuvable',
                    summary: 'Collectivité introuvable',
                    value: [
                        'code'    => StatusCodeInterface::STATUS_NOT_FOUND,
                        'message' => 'Collectivité (exemple.fr) introuvable.',
                        'success' => false,
                        'results' => null,
                        'time'    => 20,
                    ]
                ),
                'executant_introuvable'    => new OA\Examples(
                    example: 'executant_introuvable',
                    summary: 'Exécutant introuvable',
                    value: [
                        'code'    => StatusCodeInterface::STATUS_NOT_FOUND,
                        'message' => "L'exécutant p.nom@ma-collectivite.fr n'existe pas.",
                        'success' => false,
                        'results' => null,
                        'time'    => 21,
                    ]
                ),
            ]
        )
    )]
    #[OA\Response(response: StatusCodeInterface::STATUS_INTERNAL_SERVER_ERROR, description: "Une erreur interne s'est produite lors du traitement de votre requête.")]
    public function updateOrganizationSiret(ServerRequestInterface $request, ResponseInterface $response, string $organizationName): ResponseInterface {
        $startTime = $request->getAttribute('startTime');
        $result    = $this->organizationService->updateSiretFromApi(
            OrganizationApiRequest::fromJsonForSiretPatch($request->getBody()->getContents(), $organizationName)
        );

        return APIUtils::writeResponse(
            response: $response,
            code: StatusCodeInterface::STATUS_OK,
            message: $result->message,
            startTime: $startTime,
            success: true,
            results: $result->toResultsArray()
        );
    }

    /**
     * Get organizations.
     *
     * @param ServerRequestInterface $request  The request
     * @param ResponseInterface      $response The response
     *
     * @return ResponseInterface The response
     */
    #[OA\Get(
        path: '/collectivite',
        operationId: 'getOrganizations',
        description: 'Service de récupération de la liste des collectivités référencées sur le serveur OpenLDAP du syndicat mixte Gironde Numérique.',
        summary: 'Service de récupération de la liste des collectivités',
        tags: ['Collectivité']
    )]
    #[OA\Response(
        response: StatusCodeInterface::STATUS_OK,
        description: 'Succès, liste des collectivités récupérée.',
        content: new OA\JsonContent(
            ref: '#/components/schemas/ApiResponse',
            example: [
                'code'    => StatusCodeInterface::STATUS_OK,
                'message' => 'Liste des collectivités récupérées.',
                'success' => true,
                'results' => [
                    'exemple.fr',
                    'autre-collectivite.fr',
                ],
                'time'    => 35,
            ]
        )
    )]
    #[OA\Response(response: StatusCodeInterface::STATUS_UNAUTHORIZED, description: "Informations d'authentification invalides.")]
    #[OA\Response(response: StatusCodeInterface::STATUS_FORBIDDEN, description: "Vous n'êtes pas autorisé à accéder à cette ressource.")]
    #[OA\Response(response: StatusCodeInterface::STATUS_NOT_FOUND, description: 'Service introuvable ou non implémenté.')]
    #[OA\Response(response: StatusCodeInterface::STATUS_INTERNAL_SERVER_ERROR, description: "Une erreur interne s'est produite lors du traitement de votre requête.")]
    public function getOrganizations(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        $startTime     = $request->getAttribute('startTime');
        $organizations = $this->organizationDao->getNameOfOrganizations();

        return APIUtils::writeResponse(
            response: $response,
            code: StatusCodeInterface::STATUS_OK,
            message: 'Liste des collectivités récupérées.',
            startTime: $startTime,
            success: true,
            results: $organizations
        );
    }

    /**
     * Get organization by name.
     *
     * @param ServerRequestInterface $request          The request
     * @param ResponseInterface      $response         The response
     * @param string                 $organizationName The organization name
     *
     * @return ResponseInterface The response
     */
    #[OA\Get(
        path: '/collectivite/{organizationName}',
        operationId: 'getOrganizationByName',
        description: "Service de récupération d'une collectivité référencée sur le serveur OpenLDAP du syndicat mixte Gironde Numérique.",
        summary: "Service de récupération d'une collectivité",
        tags: ['Collectivité']
    )]
    #[OA\Parameter(
        name: 'organizationName',
        description: 'Nom de la collectivité',
        in: 'path',
        required: true,
        schema: new OA\Schema(type: 'string')
    )]
    #[OA\Response(
        response: StatusCodeInterface::STATUS_OK,
        description: 'Succès, collectivité récupérée.',
        content: new OA\JsonContent(
            ref: '#/components/schemas/ApiResponse',
            example: [
                'code'    => StatusCodeInterface::STATUS_OK,
                'message' => 'Collectivité trouvée.',
                'success' => true,
                'results' => [
                    'name'                     => 'exemple.fr',
                    'siret'                    => '12345678901234',
                    'numberOfUsers'            => 12,
                    'numberOfAdmins'           => 2,
                    'numberOfDeactivatedUsers' => 1,
                    'isMailDomain'             => true,
                ],
                'time'    => 28,
            ]
        )
    )]
    #[OA\Response(response: StatusCodeInterface::STATUS_UNAUTHORIZED, description: "Informations d'authentification invalides.")]
    #[OA\Response(response: StatusCodeInterface::STATUS_FORBIDDEN, description: "Vous n'êtes pas autorisé à accéder à cette ressource.")]
    #[OA\Response(
        response: StatusCodeInterface::STATUS_NOT_FOUND,
        description: 'Collectivité introuvable.',
        content: new OA\JsonContent(
            ref: '#/components/schemas/ApiResponse',
            example: [
                'code'    => StatusCodeInterface::STATUS_NOT_FOUND,
                'message' => 'Collectivité (exemple.fr) introuvable.',
                'success' => false,
                'results' => null,
                'time'    => 14,
            ]
        )
    )]
    #[OA\Response(response: StatusCodeInterface::STATUS_INTERNAL_SERVER_ERROR, description: "Une erreur interne s'est produite lors du traitement de votre requête.")]
    public function getOrganizationByName(ServerRequestInterface $request, ResponseInterface $response, string $organizationName): ResponseInterface {
        $startTime = $request->getAttribute('startTime');
        if ('' === $organizationName || '0' === $organizationName) {
            return APIUtils::writeResponse(
                response: $response,
                code: StatusCodeInterface::STATUS_BAD_REQUEST,
                message: 'Nom de la collectivité manquant.',
                startTime: $startTime,
                success: false
            );
        }

        $organization = $this->organizationDao->getOrganizationByName($organizationName);
        if (!$organization instanceof Organization) {
            return APIUtils::writeResponse(
                response: $response,
                code: StatusCodeInterface::STATUS_NOT_FOUND,
                message: sprintf('Collectivité (%s) introuvable.', $organizationName),
                startTime: $startTime,
                success: false
            );
        }

        return APIUtils::writeResponse(
            response: $response,
            code: StatusCodeInterface::STATUS_OK,
            message: 'Collectivité trouvée.',
            startTime: $startTime,
            success: true,
            results: $organization->jsonSerialize()
        );
    }
}
