<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Service;

use Gaapse\App\Settings\SettingsInterface;
use Gaapse\Utils\APIUtils;
use Psr\Log\LoggerInterface;
use stdClass;

/**
 * Service class to consume Pastell API.
 *
 * @package Gaapse\Service
 *
 * @author  Xavier MADIOT <x.madiot@girondenumerique.fr>
 */
final readonly class PastellService {
    private string $pastellApiUrl;

    private string $authentication;

    public function __construct(
        SettingsInterface $settings,
        private LoggerInterface $logger,
    ) {
        $this->pastellApiUrl  = rtrim((string) $settings->get('pastell.api_url'), '/');
        $pastellUsername      = (string) $settings->get('pastell.username');
        $pastellPassword      = (string) $settings->get('pastell.password');
        $this->authentication = $pastellUsername . ':' . $pastellPassword;
    }

    /**
     * List all entities accessible in Pastell.
     *
     * @return list<stdClass>
     */
    public function getAllEntities(): array {
        $response = APIUtils::callUrl($this->pastellApiUrl . '/entite', $this->authentication);
        if (!is_array($response)) {
            $this->logger->error('PastellService::listEntities invalid response type');

            return [];
        }

        return array_values(array_filter($response, fn (mixed $entity): bool => $entity instanceof stdClass));
    }

    /**
     * Get a Pastell entity by id.
     *
     * @param string $idEntity Pastell entity id
     */
    public function getEntityById(string $idEntity): ?stdClass {
        $response = APIUtils::callUrl(
            $this->pastellApiUrl . '/entite/' . rawurlencode($idEntity),
            $this->authentication
        );

        if ($response instanceof stdClass) {
            return $response;
        }

        $this->logger->warning('PastellService::getEntityById invalid response type for entity ' . $idEntity);

        return null;
    }

    /**
     * List users for one Pastell entity.
     *
     * @param string $idEntity Pastell entity id
     *
     * @return list<stdClass>
     */
    public function getUsersByEntity(string $idEntity): array {
        $response = APIUtils::callUrl(
            $this->pastellApiUrl . '/utilisateur?id_e=' . rawurlencode($idEntity),
            $this->authentication
        );
        if (!is_array($response)) {
            $this->logger->warning('PastellService::listUsersByEntity invalid response type for entity ' . $idEntity);

            return [];
        }

        return array_values(array_filter($response, fn (mixed $user): bool => $user instanceof stdClass));
    }
}
