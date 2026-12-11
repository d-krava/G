<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Middleware\Authentication;

use Odan\Session\SessionInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Interfaces\RouteParserInterface;
use Slim\Psr7\Response;

/**
 * Middleware to log out user if he is authenticated and redirect to this initially requested path.
 *
 * @author  William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
class AnonymousOnlyAuthMiddleware implements MiddlewareInterface {
    public function __construct(protected SessionInterface $session, private readonly RouteParserInterface $routeParser) {
    }

    /**
     * Process the request and redirect authenticated users to logout.
     *
     * @param ServerRequestInterface  $request The request instance
     * @param RequestHandlerInterface $handler The request handler instance
     *
     * @return ResponseInterface The response instance
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface {
        if ($this->session->has('user')) {
            $response  = new Response();
            $logoutUrl = $this->routeParser->urlFor(
                'logout',
                [],
                ['redirectAfterLogout' => $request->getUri()->getPath()]
            );

            return $response->withStatus(302)->withHeader('Location', $logoutUrl);
        }

        return $handler->handle($request);
    }
}
