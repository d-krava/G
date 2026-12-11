<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Dto;

use Fig\Http\Message\StatusCodeInterface;
use Gaapse\Entity\Exception\GaapseException;
use JsonException;
use SensitiveParameter;
use stdClass;

/**
 * Parsed payload for utilisateur API mutation endpoints.
 *
 * @package Gaapse\Dto
 *
 * @author  William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
final readonly class UserApiRequest {
    private const string ERROR_MESSAGE_400 = 'Requête erronée, il se peut que le(s) paramètre(s) soi(en)t mal saisi(s).';

    private const string MISSING_FIELD_ERROR_MESSAGE = 'Les champs obligatoires ne sont pas renseignés.';

    /**
     * @param non-empty-string $login
     * @param non-empty-string $organizationName
     * @param non-empty-string $executorLogin
     * @param non-empty-string $executorOrganizationName
     */
    public function __construct(
        public string $login,
        public string $organizationName,
        public string $executorLogin,
        public string $executorOrganizationName,
        public ?string $firstname,
        public ?string $lastname,
        public ?string $email,
        public ?string $rankName,
        public ?string $accountTypeKey,
        #[SensitiveParameter]
        public ?string $password,
    ) {
    }

    /**
     * Parse JSON body into a typed request.
     *
     * @throws GaapseException
     */
    public static function fromJson(string $jsonBody): self {
        try {
            $params = json_decode($jsonBody, false, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw new GaapseException(self::ERROR_MESSAGE_400, StatusCodeInterface::STATUS_BAD_REQUEST, $jsonException);
        }

        if (!$params instanceof stdClass || !isset($params->user, $params->executor)) {
            throw new GaapseException(self::ERROR_MESSAGE_400, StatusCodeInterface::STATUS_BAD_REQUEST);
        }

        if (!$params->user instanceof stdClass || !is_string($params->executor) || '' === trim($params->executor)) {
            throw new GaapseException(self::ERROR_MESSAGE_400, StatusCodeInterface::STATUS_BAD_REQUEST);
        }

        $userParams       = $params->user;
        $login            = strtolower(trim((string) ($userParams->login ?? '')));
        $organizationName = strtolower(trim((string) ($userParams->organizationName ?? '')));

        if ('' === $login || '' === $organizationName) {
            throw new GaapseException(self::MISSING_FIELD_ERROR_MESSAGE, StatusCodeInterface::STATUS_BAD_REQUEST);
        }

        $executorParts = explode('@', trim($params->executor), 2);
        if (2 !== count($executorParts) || '' === $executorParts[0] || '' === $executorParts[1]) {
            throw new GaapseException(self::ERROR_MESSAGE_400, StatusCodeInterface::STATUS_BAD_REQUEST);
        }

        $password = isset($userParams->password) ? (string) $userParams->password : null;
        if (null !== $password && '' === $password) {
            $password = null;
        }

        return new self(
            login: $login,
            organizationName: $organizationName,
            executorLogin: strtolower(trim($executorParts[0])),
            executorOrganizationName: strtolower(trim($executorParts[1])),
            firstname: self::optionalString($userParams->firstname ?? null),
            lastname: self::optionalString($userParams->lastname ?? null),
            email: self::optionalString($userParams->email ?? null),
            rankName: self::optionalString($userParams->rank ?? null),
            accountTypeKey: self::optionalString($userParams->accountType ?? null),
            password: $password,
        );
    }

    private static function optionalString(mixed $value): ?string {
        if (!is_string($value) && !is_numeric($value)) {
            return null;
        }

        $trimmed = trim((string) $value);

        return '' === $trimmed ? null : $trimmed;
    }
}
