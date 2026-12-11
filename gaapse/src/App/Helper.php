<?php

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

declare(strict_types=1);

namespace Gaapse\App;

use Gaapse\App\Settings\SettingsInterface;
use Gaapse\Entity\Exception\GaapseException;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Factory\ServerRequestCreatorFactory;

/**
 * Helper class.
 *
 * @package Gaapse\App
 *
 * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
class Helper {
    protected static ?ServerRequestInterface $currentRequest = null;

    protected static ?ContainerInterface $container = null;

    /**
     * Constructor.
     *
     * @param ContainerInterface $container The container
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function __construct(ContainerInterface $container) {
        Helper::setContainer($container);
    }

    /**
     * Sets a new global container.
     *
     * @param ContainerInterface $container A new container instance to replace the current
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public static function setContainer(ContainerInterface $container): void {
        static::$container = $container;
    }

    /**
     * Unsets the global container.
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public static function unsetContainer(): void {
        static::$container = null;
    }

    /**
     * Returns the currently active global container.
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return ContainerInterface The container
     *
     * @throws GaapseException
     */
    public static function getContainer(): ContainerInterface {
        if (!static::hasContainer()) {
            throw new GaapseException(self::class . '::$container is not initialized yet. ' . self::class . '::setContainer() must be called with a real container.');
        }

        return static::$container;
    }

    /**
     * Returns true if the container has been initialized, false otherwise.
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return bool true if container is initialized, false otherwise
     */
    public static function hasContainer(): bool {
        return static::$container instanceof ContainerInterface;
    }

    /**
     * Retrieves a service from the container.
     *
     * Use this method if the desired service is not one of those with a dedicated
     * accessor method below. If it is listed below, those methods are preferred
     * as they can return useful type hints.
     *
     * @param string $id The ID of the service to retrieve
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return mixed The specified service
     */
    public static function service(string $id): mixed {
        return static::getContainer()->get($id);
    }

    /**
     * Get configuration value by name.
     *
     * @param string $name Configuration name
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return mixed Configuration value
     */
    public static function config(string $name): mixed {
        return static::service(SettingsInterface::class)->get($name);
    }

    /**
     * Get application domain.
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return string Application domain
     */
    public static function getAppDomain(): string {
        return static::config('app.domain');
    }

    /**
     * Get service name.
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return string Service name
     */
    public static function getServiceName(): string {
        return static::config('app.personalization.service_name');
    }

    /**
     * Check if debug mode is enabled.
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return bool true if debug is enabled, false otherwise
     */
    public static function isDebugEnabled(): bool {
        return static::config('env.debug');
    }

    /**
     * Check if the request is an API route.
     *
     * @param ServerRequestInterface $request The request to check
     *
     * @return bool true if the request is an API route, false otherwise
     */
    public static function isApiRequest(?ServerRequestInterface $request = null): bool {
        $request ??= static::getCurrentRequest();

        return str_starts_with($request->getUri()->getPath(), '/api/v1/');
    }

    /**
     * Get GEMEL API URL.
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return string|null GEMEL API URL
     */
    public static function getGemelApiUrl(): ?string {
        return static::config('app.gemel_api_url');
    }

    /**
     * Check if GEMEL is enabled.
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     *
     * @return bool true if GEMEL is enabled, false otherwise
     */
    public static function isGemelEnabled(): bool {
        return !is_null(static::config('app.gemel_api_url'));
    }

    /**
     * Set current HTTP request.
     *
     * @param ServerRequestInterface $serverRequest The request to set
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public static function setCurrentRequest(ServerRequestInterface $serverRequest): void {
        if (!static::$currentRequest instanceof ServerRequestInterface) {
            static::$currentRequest = $serverRequest;
        }
    }

    /**
     * Get current HTTP request.
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return ServerRequestInterface Current HTTP request
     */
    public static function getCurrentRequest(): ServerRequestInterface {
        if (!static::$currentRequest instanceof ServerRequestInterface) {
            $serverRequestCreator   = ServerRequestCreatorFactory::create();
            static::$currentRequest = $serverRequestCreator->createServerRequestFromGlobals();
        }

        return static::$currentRequest;
    }
}
