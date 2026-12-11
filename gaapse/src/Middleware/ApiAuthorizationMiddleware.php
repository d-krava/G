<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Middleware;

use Gaapse\App\Settings\SettingsInterface;
use Gaapse\Entity\Exception\GaapseException;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use SensitiveParameter;

/**
 * Authorization middleware for API access.
 *
 * @package Gaapse\Middleware
 *
 * @author  William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
final readonly class ApiAuthorizationMiddleware implements MiddlewareInterface {
    public const string API_KEY_HEADER_NAME = 'X-Api-Key';

    private string $apiKey;

    public function __construct(ContainerInterface $container) {
        $this->apiKey = $container->get(SettingsInterface::class)->get('app.api_key');
    }

    /**
     * Process the request and check API authorization.
     *
     * @param ServerRequestInterface  $request The request instance
     * @param RequestHandlerInterface $handler The request handler instance
     *
     * @return ResponseInterface The response instance
     *
     * @throws GaapseException If authentication is missing or invalid
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface {
        /*
         * On utilise le header X-API-KEY au lieu de l'historique api_key car avec Apache 2.4 + cgi (php-fpm),
         * les headers contenant des underscores sont éliminés. ( probleme legacy des CGI)
         * De cette manière, le code peut s'executer comme attendu indifférement des contexte d'execution (apache + mod_php,
         * apache + php-fpm, nginx + php-fpm)
         * @see https://dev.to/thesameeric/dont-use-underscores-in-your-http-headers-gfp
         * @see https://www.grouparoo.com/blog/dont-use-underscores-in-http-headers
         *
         */
        if (!$request->hasHeader(self::API_KEY_HEADER_NAME)) {
            throw new GaapseException("Informations d'authentification manquantes.", 406);
        }

        $this->assertValidApiKey($request->getHeaderLine(self::API_KEY_HEADER_NAME));

        return $handler->handle($request);
    }

    /**
     * Ensures the provided API key matches the configured key (timing-safe comparison).
     *
     * @param string $providedKey Value of the X-Api-Key header
     *
     * @throws GaapseException If the key is invalid
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    private function assertValidApiKey(#[SensitiveParameter] string $providedKey): void {
        if (!hash_equals($this->apiKey, $providedKey)) {
            throw new GaapseException("Informations d'authentification invalides.", 401);
        }
    }
}
