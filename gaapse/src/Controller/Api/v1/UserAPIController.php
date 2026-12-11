<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Controller\Api\v1;

use Fig\Http\Message\StatusCodeInterface;
use Gaapse\Controller\Api\ApiController;
use Gaapse\Dto\UserApiRequest;
use Gaapse\Entity\Exception\GaapseException;
use Gaapse\Entity\Exception\UserAlreadyExistsException;
use Gaapse\Entity\User;
use Gaapse\Lib\OrganizationDAO;
use Gaapse\Lib\UserDAO;
use Gaapse\Service\UserApiService;
use Gaapse\Utils\APIUtils;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * User controller class to manage users.
 *
 * @package Gaapse\Controller\Api\v1
 *
 * @author  Alexis ZUCHER <a.zucher@girondenumerique.fr>
 */
final class UserAPIController extends ApiController {
    private const string MISSING_FIELD_ERROR_MESSAGE = 'Les champs obligatoires ne sont pas renseignés.';

    private const string ERROR_MESSAGE_400 = 'Requête erronée, il se peut que le(s) paramètre(s) soi(en)t mal saisi(s).';

    public function __construct(
        private readonly UserApiService $userApiService,
        private readonly UserDAO $userDao,
        private readonly OrganizationDAO $organizationDao,
    ) {
    }

    /**
     * Create a user.
     *
     * @param ServerRequestInterface $request  The request
     * @param ResponseInterface      $response The response
     *
     * @return ResponseInterface The response
     */
    #[OA\Post(
        path: '/utilisateur',
        operationId: 'addUser',
        description: "Service de création d'un utilisateur dans le serveur OpenLDAP du syndicat mixte Gironde Numérique régi par l'application GAAPSE.",
        summary: "Service de création d'un utilisateur",
        security: [['api_key' => []]],
        tags: ['Utilisateur']
    )]
    #[OA\RequestBody(
        description: 'Utilisateur à créer',
        required: true,
        content: new OA\JsonContent(
            properties: [
                new OA\Property(property: 'user', ref: '#/components/schemas/User'),
                new OA\Property(
                    property: 'executor',
                    description: "L'identifiant avec @domain de l'executant.",
                    type: 'string',
                    example: 'p.nom@ma-collectivite.fr'
                ),
            ]
        )
    )]
    #[OA\Response(
        response: StatusCodeInterface::STATUS_OK,
        description: "Succès, l'utilisateur a bien été créé",
        content: new OA\JsonContent(
            ref: '#/components/schemas/ApiResponse',
            example: [
                'code'    => StatusCodeInterface::STATUS_OK,
                'message' => "L'utilisateur Alice Dupont a bien été créé.",
                'success' => true,
                'results' => null,
                'time'    => 64,
            ]
        )
    )]
    #[OA\Response(response: StatusCodeInterface::STATUS_BAD_REQUEST, description: 'Requête erronée, il se peut que le(s) paramètre(s) soi(en)t mal saisi(s).')]
    #[OA\Response(response: StatusCodeInterface::STATUS_UNAUTHORIZED, description: "Informations d'authentification invalides.")]
    #[OA\Response(response: StatusCodeInterface::STATUS_FORBIDDEN, description: "Vous n'êtes pas autorisé à accéder à cette ressource.")]
    #[OA\Response(response: StatusCodeInterface::STATUS_NOT_FOUND, description: "L'organisation ou l'exécutant n'existe pas.")]
    #[OA\Response(
        response: StatusCodeInterface::STATUS_CONFLICT,
        description: "L'utilisateur existe déjà dans le domaine.",
        content: new OA\JsonContent(
            ref: '#/components/schemas/ApiResponse',
            example: [
                'code'    => StatusCodeInterface::STATUS_CONFLICT,
                'message' => "L'utilisateur Alice Dupont (alice) existe déjà dans le domaine exemple.fr",
                'success' => false,
                'results' => [
                    'login'            => 'alice',
                    'organizationName' => 'exemple.fr',
                ],
                'time'    => 25,
            ]
        )
    )]
    #[OA\Response(response: StatusCodeInterface::STATUS_INTERNAL_SERVER_ERROR, description: "Une erreur interne s'est produite lors du traitement de votre requête.")]
    public function addUser(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        $startTime = $request->getAttribute('startTime');

        try {
            $message = $this->userApiService->addUser(UserApiRequest::fromJson($request->getBody()->getContents()));
        } catch (UserAlreadyExistsException $userAlreadyExistsException) {
            return APIUtils::writeResponse(
                response: $response,
                code: StatusCodeInterface::STATUS_CONFLICT,
                message: $userAlreadyExistsException->getMessage(),
                startTime: $startTime,
                success: false,
                results: $userAlreadyExistsException->toResultsArray()
            );
        }

        return APIUtils::writeResponse(
            response: $response,
            code: StatusCodeInterface::STATUS_OK,
            message: $message,
            startTime: $startTime,
            success: true
        );
    }

    /**
     * Update user information, including optional password.
     *
     * @param ServerRequestInterface $request  The request
     * @param ResponseInterface      $response The response
     *
     * @return ResponseInterface The response
     */
    #[OA\Put(
        path: '/utilisateur',
        operationId: 'updateUser',
        description: "Service de modification des informations d'un utilisateur (mot de passe inclus) dans le serveur OpenLDAP du syndicat mixte Gironde Numérique régi par l'application GAAPSE. Le mot de passe, si il est renseigné, est aussi mis à jour sur les applications externes si le compte existe.",
        summary: "Service de modification des informations d'utilisateur, mot de passe inclus",
        security: [['api_key' => []]],
        tags: ['Utilisateur']
    )]
    #[OA\RequestBody(
        description: 'Utilisateur pour lequel les informations doivent être changé',
        required: true,
        content: new OA\JsonContent(
            properties: [
                new OA\Property(property: 'user', ref: '#/components/schemas/User'),
                new OA\Property(
                    property: 'executor',
                    description: "L'identifiant avec @domain de l'executant.",
                    type: 'string',
                    example: 'p.nom@ma-collectivite.fr'
                ),
            ]
        )
    )]
    #[OA\Response(response: 200, description: "Succès, le mot de passe de l'utilisateur a bien été modifié", content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse'))]
    #[OA\Response(response: 400, description: 'Requête erronée, il se peut que le(s) paramètre(s) soi(en)t mal saisi(s).')]
    #[OA\Response(response: 401, description: "Informations d'authentification invalides.")]
    #[OA\Response(response: 403, description: "Vous n'êtes pas autorisé à accéder à cette ressource.")]
    #[OA\Response(response: 404, description: 'Service introuvable ou non implémenté.')]
    #[OA\Response(response: 500, description: "Une erreur interne s'est produite lors du traitement de votre requête.")]
    public function updateUser(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        $message = $this->userApiService->updateUser(UserApiRequest::fromJson($request->getBody()->getContents()));

        return APIUtils::writeResponse(
            response: $response,
            code: StatusCodeInterface::STATUS_OK,
            message: $message,
            startTime: $request->getAttribute('startTime'),
            success: true
        );
    }

    /**
     * Update user password.
     *
     * @param ServerRequestInterface $request  The request
     * @param ResponseInterface      $response The response
     *
     * @return ResponseInterface The response
     */
    #[OA\Patch(
        path: '/utilisateur',
        operationId: 'updatePassword',
        description: "Service de modification du mot de passe d'un utilisateur dans le serveur OpenLDAP du syndicat mixte Gironde Numérique régi par l'application GAAPSE. Le changement de mot de passe est aussi appliqué sur les applications externes si le compte existe.",
        summary: "Service de modification de mot de passe d'un utilisateur",
        security: [['api_key' => []]],
        tags: ['Utilisateur']
    )]
    #[OA\RequestBody(
        description: 'Utilisateur pour lequel le mot de passe doit être changé',
        required: true,
        content: new OA\JsonContent(
            properties: [
                new OA\Property(property: 'user', ref: '#/components/schemas/User'),
                new OA\Property(
                    property: 'executor',
                    description: "L'identifiant avec @domain de l'executant.",
                    type: 'string',
                    example: 'p.nom@ma-collectivite.fr'
                ),
            ]
        )
    )]
    #[OA\Response(response: 200, description: "Succès, le mot de passe de l'utilisateur a bien été modifié", content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse'))]
    #[OA\Response(response: 400, description: 'Requête erronée, il se peut que le(s) paramètre(s) soi(en)t mal saisi(s).')]
    #[OA\Response(response: 401, description: "Informations d'authentification invalides.")]
    #[OA\Response(response: 403, description: "Vous n'êtes pas autorisé à accéder à cette ressource.")]
    #[OA\Response(response: 404, description: 'Service introuvable ou non implémenté.')]
    #[OA\Response(response: 500, description: "Une erreur interne s'est produite lors du traitement de votre requête.")]
    public function updatePassword(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        $message = $this->userApiService->updatePassword(UserApiRequest::fromJson($request->getBody()->getContents()));

        return APIUtils::writeResponse(
            response: $response,
            code: StatusCodeInterface::STATUS_OK,
            message: $message,
            startTime: $request->getAttribute('startTime'),
            success: true
        );
    }

    /**
     * Get user signature image info.
     *
     * @param ServerRequestInterface $request  The request
     * @param ResponseInterface      $response The response
     *
     * @return ResponseInterface The response
     */
    #[OA\Post(
        path: '/utilisateur/signature',
        operationId: 'getSignatureInfos',
        description: "Service de récupération de l'image signature d'un utilisateur sur le serveur OpenLDAP.",
        summary: "Service de récupération de l'image signature d'un utilisateur",
        security: [['api_key' => []]],
        tags: ['Utilisateur']
    )]
    #[OA\RequestBody(
        description: "Couple login / organizationName de l'utilisateur dont on veut récupérer l'image de signature.",
        required: true,
        content: new OA\JsonContent(
            required: ['login', 'organizationName'],
            properties: [
                new OA\Property(
                    property: 'login',
                    title: 'Login',
                    description: "Login court de l'utilisateur (uid LDAP, sans le domaine ; ex. j.dupont)",
                    type: 'string',
                    example: 'j.dupont'
                ),
                new OA\Property(
                    property: 'organizationName',
                    title: 'OrganizationName',
                    description: "Organisation de l'utilisateur (nom de domaine de la collectivité)",
                    type: 'string',
                    example: 'macollectivite.fr'
                ),
            ]
        )
    )]
    #[OA\Response(response: 200, description: "Succès, l'image signature de l'utilisateur (ou son absence) a bien été récupérée.", content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse'))]
    #[OA\Response(response: 400, description: 'Requête erronée, il se peut que le(s) paramètre(s) soi(en)t mal saisi(s).')]
    #[OA\Response(response: 401, description: "Informations d'authentification invalides.")]
    #[OA\Response(response: 403, description: "Vous n'êtes pas autorisé à accéder à cette ressource.")]
    #[OA\Response(response: 404, description: 'Service introuvable ou non implémenté.')]
    #[OA\Response(response: 500, description: "Une erreur interne s'est produite lors du traitement de votre requête.")]
    public function getSignatureInfos(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        $params = json_decode($request->getBody()->getContents());

        if (!isset($params->login) || !isset($params->organizationName)) {
            throw new GaapseException(self::MISSING_FIELD_ERROR_MESSAGE, StatusCodeInterface::STATUS_BAD_REQUEST);
        }

        $login            = strtolower(trim($params->login));
        $organizationName = strtolower(trim($params->organizationName));

        if ('' === $login || '0' === $login || '' === $organizationName || '0' === $organizationName) {
            throw new GaapseException(self::ERROR_MESSAGE_400, StatusCodeInterface::STATUS_BAD_REQUEST);
        }

        $organizationNames = $this->organizationDao->getNameOfOrganizations();
        if (!in_array($organizationName, $organizationNames, true)) {
            throw new GaapseException("L'organisation " . $organizationName . " n'existe pas.", StatusCodeInterface::STATUS_NOT_FOUND);
        }

        $user = $this->userDao->getUser($organizationName, $login);

        if (!$user instanceof User) {
            throw new GaapseException("L'utilisateur " . $login . " n'existe pas dans l'organisation " . $organizationName . '.', StatusCodeInterface::STATUS_NOT_FOUND);
        }

        $signatureInfos = $this->userDao->getUserSignatureInfos($user);

        return APIUtils::writeResponse(
            response: $response,
            code: StatusCodeInterface::STATUS_OK,
            message: "L'image signature de l'utilisateur (ou son absence) a bien été récupérée.",
            startTime: $request->getAttribute('startTime'),
            success: true,
            results: $signatureInfos
        );
    }
}
