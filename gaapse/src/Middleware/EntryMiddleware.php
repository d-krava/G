<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Middleware;

use DI\Container;
use Gaapse\App\Helper;
use Gaapse\App\Settings\SettingsInterface;
use Jumbojett\OpenIDConnectClient;
use Odan\Session\PhpSession;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Middleware to initialize session and Flash messages.
 *
 * @package Gaapse\Middleware
 *
 * @author  William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
class EntryMiddleware implements MiddlewareInterface {
    protected float $startTime;

    public function __construct(protected ContainerInterface $container, protected PhpSession $session, private readonly SettingsInterface $settings, protected OpenIDConnectClient $oidc) {
        $this->startTime = microtime(true) * 1000;
    }

    /**
     * Process the request.
     *
     * @param ServerRequestInterface  $request The request instance
     * @param RequestHandlerInterface $handler The request handler instance
     *
     * @return ResponseInterface The response instance
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface {
        Helper::setCurrentRequest($request);

        if ($this->shouldSessionBeStarted($request)) {
            $this->session->start();
        }

        assert($this->container instanceof Container);

        if (is_null($this->container->get('user'))) {
            $this->container->set('user', function () {
                if ($this->session->has('user')) {
                    $user = unserialize($this->session->get('user'));
                    // we must check if user has idToken, because,
                    // he might be connected with legacy connection, without token
                    if ($this->settings->get('oidc.connexion_enabled') && $user->getIdToken()) {
                        // check if token is still valid
                        $data = $this->oidc->introspectToken($user->getIdToken());
                        if (!$data->active) {
                            // the token is no longer usable
                            $this->session->destroy();
                            $this->session->start();
                            $this->session->regenerateId();

                            return null;
                        }

                        $res = $this->oidc->refreshToken($user->getRefreshToken());
                        $user->setIdToken($res->id_token);
                        $user->setAccessToken($res->access_token);
                        $user->setRefreshToken($res->refresh_token);

                        $this->session->set('user', serialize($user));

                        $data = $this->oidc->introspectToken($user->getIdToken());
                        $this->session->set('exp', $data->exp);
                    }

                    return $user;
                }

                return null;
            });
        }

        $request  = $request->withAttribute('startTime', $this->startTime);
        $response = $handler->handle($request);

        // if session is not started  this won't break.
        $this->session->save();

        return $response;
    }

    /**
     * Checks if the request is an API route.
     *
     * @param ServerRequestInterface $request The request instance
     *
     * @return bool true if the route is an API route, false otherwise
     */
    private function isApiRoute(ServerRequestInterface $request): bool {
        return str_starts_with($request->getUri()->getPath(), '/api/v1/');
    }

    /**
     * We should not start session
     * - if already started
     * - if on an api route.
     *
     * @param ServerRequestInterface $request The request instance
     *
     * @return bool true if session should be started, false otherwise
     */
    private function shouldSessionBeStarted(ServerRequestInterface $request): bool {
        if ($this->session->isStarted()) {
            return false;
        }

        return !$this->isApiRoute($request);
    }
}
