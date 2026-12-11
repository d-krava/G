<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Dto;

use Fig\Http\Message\StatusCodeInterface;
use Gaapse\Entity\Exception\GaapseException;
use JsonException;
use stdClass;

/**
 * Parsed payload for collectivité API create / SIRET update endpoints.
 *
 * @package Gaapse\Dto
 *
 * @author  William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
final readonly class OrganizationApiRequest {
    private const string ERROR_MESSAGE_400 = 'Requête erronée, il se peut que le(s) paramètre(s) soi(en)t mal saisi(s).';

    private const string MISSING_FIELD_ERROR_MESSAGE = 'Les champs obligatoires ne sont pas renseignés.';

    /**
     * @param non-empty-string $name
     * @param non-empty-string $siret
     * @param non-empty-string $executorLogin
     * @param non-empty-string $executorOrganizationName
     */
    public function __construct(
        public string $name,
        public string $siret,
        public string $executorLogin,
        public string $executorOrganizationName,
    ) {
    }

    /**
     * Parse JSON body into a typed create request (name + siret required in body).
     *
     * @throws GaapseException
     */
    public static function fromJson(string $jsonBody): self {
        $params = self::decodePayload($jsonBody);

        $organizationParams = $params->organization;
        $name               = strtolower(trim((string) ($organizationParams->name ?? '')));
        $siret              = self::extractSiret($organizationParams);

        if ('' === $name || '' === $siret) {
            throw new GaapseException(self::MISSING_FIELD_ERROR_MESSAGE, StatusCodeInterface::STATUS_BAD_REQUEST);
        }

        return self::fromParts($name, $siret, $params->executor);
    }

    /**
     * Parse JSON body for a SIRET patch; organization name comes from the path.
     *
     * @throws GaapseException
     */
    public static function fromJsonForSiretPatch(string $jsonBody, string $organizationNameFromPath): self {
        $params = self::decodePayload($jsonBody);

        $name  = strtolower(trim($organizationNameFromPath));
        $siret = self::extractSiret($params->organization);

        if ('' === $name || '' === $siret) {
            throw new GaapseException(self::MISSING_FIELD_ERROR_MESSAGE, StatusCodeInterface::STATUS_BAD_REQUEST);
        }

        return self::fromParts($name, $siret, $params->executor);
    }

    /**
     * @throws GaapseException
     */
    private static function decodePayload(string $jsonBody): stdClass {
        try {
            $params = json_decode($jsonBody, false, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw new GaapseException(self::ERROR_MESSAGE_400, StatusCodeInterface::STATUS_BAD_REQUEST, $jsonException);
        }

        if (!$params instanceof stdClass || !isset($params->organization, $params->executor)) {
            throw new GaapseException(self::ERROR_MESSAGE_400, StatusCodeInterface::STATUS_BAD_REQUEST);
        }

        if (!$params->organization instanceof stdClass || !is_string($params->executor) || '' === trim($params->executor)) {
            throw new GaapseException(self::ERROR_MESSAGE_400, StatusCodeInterface::STATUS_BAD_REQUEST);
        }

        return $params;
    }

    private static function extractSiret(stdClass $organizationParams): string {
        return preg_replace('/\s+/', '', (string) ($organizationParams->siret ?? '')) ?? '';
    }

    /**
     * @param non-empty-string $name
     * @param non-empty-string $siret
     *
     * @throws GaapseException
     */
    private static function fromParts(string $name, string $siret, string $executor): self {
        $executorParts = explode('@', trim($executor), 2);
        if (2 !== count($executorParts) || '' === $executorParts[0] || '' === $executorParts[1]) {
            throw new GaapseException(self::ERROR_MESSAGE_400, StatusCodeInterface::STATUS_BAD_REQUEST);
        }

        return new self(
            name: $name,
            siret: $siret,
            executorLogin: strtolower(trim($executorParts[0])),
            executorOrganizationName: strtolower(trim($executorParts[1])),
        );
    }
}
