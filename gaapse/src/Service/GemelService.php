<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2024 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Service;

use Fig\Http\Message\StatusCodeInterface;
use Gaapse\App\Helper;
use Gaapse\Entity\Exception\GaapseException;
use Gaapse\Entity\User;
use Gaapse\Lib\Cache\AppTagAwareCachePoolInterface;
use Gaapse\Middleware\ApiAuthorizationMiddleware;
use Gaapse\Utils\APIUtils;
use Slim\Psr7\Uri;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * Utils class to use GEMEL API.
 *
 * @package Gaapse\Service
 *
 * @author  Xavier MADIOT <x.madiot@girondenumerique.fr>
 */
class GemelService {
    public const string GEMEL_MAILBOX_ACTIVATE = 'activate';

    public const string GEMEL_MAILBOX_DEACTIVATE = 'deactivate';

    public const string GEMEL_ADMINISTRATION_PATH = '/administration';

    /**
     * Get mail domain list.
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     *
     * @return array<int, string> Mail domain list
     */
    public static function getMailDomains(): array {
        $cache = Helper::service(AppTagAwareCachePoolInterface::class);

        // The callable will only be executed on a cache miss.
        return $cache->get('mail_domains', function (ItemInterface $item) {
            $item->expiresAfter(3600);
            $mailDomains = [];
            if (Helper::isGemelEnabled()) {
                $result = APIUtils::callUrl(
                    Helper::getGemelApiUrl() . '/maildomain/list',
                    null,
                    'GET',
                    [ApiAuthorizationMiddleware::API_KEY_HEADER_NAME . ': ' . Helper::config('app.api_key')]
                );

                if (is_object($result) && StatusCodeInterface::STATUS_OK === $result->code && $result->success) {
                    $mailDomains = json_decode($result->results);
                }

                if (is_object($result) && StatusCodeInterface::STATUS_INTERNAL_SERVER_ERROR === $result->code && !$result->success) {
                    throw new GaapseException($result->message);
                }
            }

            return $mailDomains;
        });
    }

    /**
     * Function to get user mailboxes active.
     *
     * @param string $organizationName Organization name
     *
     * @return list<string>
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     *
     * @throws GaapseException API call error
     */
    public static function getActiveMailboxes(string $organizationName): array {
        $activeMailboxes = [];
        if (Helper::isGemelEnabled()) {
            $result = APIUtils::callUrl(
                Helper::getGemelApiUrl() . '/mailboxes/active?organizationName=' . $organizationName,
                null,
                'GET',
                [ApiAuthorizationMiddleware::API_KEY_HEADER_NAME . ': ' . Helper::config('app.api_key')]
            );

            if (is_object($result) && StatusCodeInterface::STATUS_OK === $result->code && $result->success) {
                $activeMailboxes = json_decode($result->results);
            }

            if (is_object($result) && StatusCodeInterface::STATUS_INTERNAL_SERVER_ERROR === $result->code && !$result->success) {
                throw new GaapseException($result->message);
            }
        }

        return $activeMailboxes;
    }

    /**
     * Build GEMEL organisation administration URL.
     *
     * @param string|null $organizationName The organization name
     *
     * @return string|null The GEMEL organisation administration URL
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public static function buildGemelOrganisationAdministrationUrl(?string $organizationName = null): ?string {
        if (Helper::isGemelEnabled()) {
            $gemelApiUrl    = Helper::getGemelApiUrl();
            $parsed         = parse_url((string) $gemelApiUrl);
            $parsed['path'] = '/' . trim(sprintf('/%s/%s', self::GEMEL_ADMINISTRATION_PATH, $organizationName), '/');

            // To prevent notice on array destructuring when missing key, we merge defaults
            $parsedDefaults                                                          = array_fill_keys(['scheme', 'host', 'port', 'path'], null);
            ['scheme' => $scheme, 'host' => $host, 'port' => $port, 'path' => $path] = $parsed + $parsedDefaults;
            $uri                                                                     = new Uri($scheme, $host, $port, $path);

            return $uri->__toString();
        }

        return null;
    }

    /**
     * Build GEMEL account URL.
     *
     * @return string|null The GEMEL account URL
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public static function buildGemelAccountUrl(): ?string {
        if (Helper::isGemelEnabled()) {
            $gemelApiUrl    = Helper::getGemelApiUrl();
            $parsed         = parse_url((string) $gemelApiUrl);
            $parsed['path'] = '/compte';

            // To prevent notice on array destructuring when missing key, we merge defaults
            $parsedDefaults                                                          = array_fill_keys(['scheme', 'host', 'port', 'path'], null);
            ['scheme' => $scheme, 'host' => $host, 'port' => $port, 'path' => $path] = $parsed + $parsedDefaults;
            $uri                                                                     = new Uri($scheme, $host, $port, $path);

            return $uri->__toString();
        }

        return null;
    }

    /**
     * Function to change mailbox status.
     *
     * @param string $organizationName Organization name
     * @param string $login            User login
     * @param ?User  $executor         Executor
     * @param string $targetAction     Target action
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     *
     * @throws GaapseException API call error
     */
    public static function changeMailboxStatus(string $organizationName, string $login, ?User $executor, ?string $targetAction = null): bool {
        if (Helper::isGemelEnabled()) {
            if (!in_array($targetAction, [self::GEMEL_MAILBOX_ACTIVATE, self::GEMEL_MAILBOX_DEACTIVATE], true)) {
                throw new GaapseException('Action sur la boîte mail non autorisée.');
            }

            if (!$executor instanceof User) {
                throw new GaapseException('Exécuteur manquant.');
            }

            $formattedParams = [
                'user'     => [
                    'login'            => $login,
                    'organizationName' => $organizationName,
                ],
                'executor' => $executor->getLogin() . '@' . $executor->getOrganizationName(),
            ];
            $params = json_encode($formattedParams, JSON_FORCE_OBJECT | JSON_UNESCAPED_UNICODE);
            $result = APIUtils::callUrl(
                Helper::getGemelApiUrl() . '/mailbox/' . $targetAction,
                null,
                'PATCH',
                [ApiAuthorizationMiddleware::API_KEY_HEADER_NAME . ': ' . Helper::config('app.api_key')],
                $params,
                true
            );

            if (is_object($result) && StatusCodeInterface::STATUS_OK === $result->code && $result->success) {
                return true;
            }

            if (is_object($result) && StatusCodeInterface::STATUS_INTERNAL_SERVER_ERROR === $result->code && !$result->success) {
                throw new GaapseException($result->message);
            }

            return false;
        }

        return true;
    }

    /**
     * Function to change multiple mailboxes status.
     *
     * @param string             $organizationName Organization name
     * @param array<int, string> $logins           array of user logins
     * @param ?User              $executor         Executor
     * @param string             $targetAction     target action
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     *
     * @throws GaapseException API call error
     */
    public static function changeMailboxesStatus(string $organizationName, array $logins, ?User $executor, ?string $targetAction = null): bool {
        if (Helper::isGemelEnabled()) {
            if (!in_array($targetAction, [self::GEMEL_MAILBOX_ACTIVATE, self::GEMEL_MAILBOX_DEACTIVATE], true)) {
                throw new GaapseException('Action sur les boîtes mail non autorisée.');
            }

            if (!$executor instanceof User) {
                throw new GaapseException('Exécuteur manquant.');
            }

            $users = [];
            foreach ($logins as $login) {
                $users[] = [
                    'login'            => $login,
                    'organizationName' => $organizationName,
                ];
            }

            $formattedParams = [
                'users'    => $users,
                'executor' => $executor->getLogin() . '@' . $executor->getOrganizationName(),
            ];
            $params = json_encode($formattedParams, JSON_FORCE_OBJECT | JSON_UNESCAPED_UNICODE);
            $result = APIUtils::callUrl(
                Helper::getGemelApiUrl() . '/mailboxes/' . $targetAction,
                null,
                'PATCH',
                [ApiAuthorizationMiddleware::API_KEY_HEADER_NAME . ': ' . Helper::config('app.api_key')],
                $params,
                true
            );

            if (is_object($result) && StatusCodeInterface::STATUS_OK === $result->code && $result->success) {
                return true;
            }

            if (is_object($result) && StatusCodeInterface::STATUS_INTERNAL_SERVER_ERROR === $result->code && !$result->success) {
                throw new GaapseException($result->message);
            }

            return false;
        }

        return true;
    }
}
