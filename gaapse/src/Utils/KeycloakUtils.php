<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Utils;

use Gaapse\App\Settings\SettingsInterface;

/**
 * Utils class to clear Keycloak Users Cache.
 *
 * @package Gaapse\Utils
 *
 * @author  William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
class KeycloakUtils {
    private readonly string $providerUrl;

    /**
     * Constructor.
     *
     * @param SettingsInterface $settings The settings
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function __construct(private readonly SettingsInterface $settings) {
        $this->providerUrl = $this->settings->get('oidc.provider_url');
    }

    /**
     * Clears Keycloak Users Cache.
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return bool true on success, false otherwise
     */
    public function clearUsersCache(): bool {
        $adminAccessToken = $this->getAccessToken();
        if (in_array($adminAccessToken, ['', '0', false], true)) {
            return false;
        }

        $headerParams            = ['Authorization: Bearer ' . $adminAccessToken];
        $clearUsersCacheEndpoint = sprintf(
            '%s/admin/%s/clear-user-cache',
            $this->getKeycloakBaseUrl(),
            $this->getKeycloakRealmPath()
        );

        $result = APIUtils::callUrl(
            $clearUsersCacheEndpoint,
            null,
            'POST',
            $headerParams,
            null,
            true
        );

        // Api response is null if successfull and not empty if an error occured;)
        if (!empty($result) && !empty($result->error)) {
            if ($this->settings->get('env.debug') && !empty($result->error)) {
                echo 'An error occured why Keycloak Users Cache Clearing';
            }

            return false;
        }

        return true;
    }

    /**
     * Return the keycloak base url from OIDC_PROVIDER_URL constant setting.
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return string The Keycloak base URL
     */
    private function getKeycloakBaseUrl(): string {
        return parse_url($this->providerUrl, PHP_URL_SCHEME) . '://' . parse_url($this->providerUrl, PHP_URL_HOST);
    }

    /**
     * Return the realm path from OIDC_PROVIDER_URL constant setting.
     *
     * @example 'realm/MyRealm'
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return string The realm path
     */
    private function getKeycloakRealmPath(): string {
        return trim(parse_url($this->providerUrl, PHP_URL_PATH), '/');
    }

    /**
     * Get a keycloak admin access token.
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return false|string The access token or false on failure
     */
    private function getAccessToken(): false|string {
        if (!$this->settings->get('oidc.connexion_enabled')) {
            return false;
        }

        $headerParams = ['Content-Type: application/x-www-form-urlencoded'];
        $params       = [
            'client_id'  => $this->settings->get('keycloak.admin_client_id'),
            'grant_type' => 'password',
            'username'   => $this->settings->get('keycloak.admin_user'),
            'password'   => $this->settings->get('keycloak.admin_password'),
        ];

        $tokenEndpointUrl = sprintf('%s/realms/master/protocol/openid-connect/token', $this->getKeycloakBaseUrl());

        $result = APIUtils::callUrl(
            $tokenEndpointUrl,
            null,
            'POST',
            $headerParams,
            http_build_query($params),
            false
        );

        if (is_object($result) && property_exists($result, 'access_token')) {
            return $result->access_token;
        }

        return false;
    }
}
