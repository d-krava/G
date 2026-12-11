<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Middleware\Authentication;

use Gaapse\App\Settings\SettingsInterface;
use Gaapse\Entity\Enum\Rank;
use Jumbojett\OpenIDConnectClient;
use Odan\Session\PhpSession;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Exception\HttpUnauthorizedException;
use Slim\Psr7\Response;

/**
 * Middleware to check authentication and user rights.
 *
 * @package Gaapse\Middleware
 *
 * @author  William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
abstract class BaseAuthMiddleware implements MiddlewareInterface {
    /**
     * @var Rank[]|null
     */
    protected ?array $ranks = null;

    public function __construct(protected PhpSession $session, private readonly SettingsInterface $settings, protected OpenIDConnectClient $oidc) {
    }

    /**
     * Process the request and check authentication.
     *
     * @param ServerRequestInterface  $request The request instance
     * @param RequestHandlerInterface $handler The request handler instance
     *
     * @return ResponseInterface The response instance
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface {
        $user = null;
        if ($this->session->has('user')) {
            $user = unserialize($this->session->get('user'));
            // we must check if user has idToken, because, he might be connected with legacy connection, without token
            if ($this->settings->get('oidc.connexion_enabled') && $user->getIdToken()) {
                $data = $this->oidc->introspectToken($user->getIdToken());
                if (!$data->active) {
                    // the token is no longer usable
                    $this->session->destroy();
                    $this->session->start();
                    $this->session->regenerateId();

                    $response = new Response();

                    return $response->withStatus(302)->withHeader('Location', '/');
                }
            }
        }

        if (is_null($user) || (count($this->ranks) && !in_array($user->getRank(), $this->ranks))) {
            if (str_contains($request->getUri()->getPath(), 'action/')) {
                throw new HttpUnauthorizedException($request);
            }

            /** Store where to redirect after login */
            $redirectAfterLogin = $request->getUri()->getPath();
            $this->session->set('redirectAfterLogin', $redirectAfterLogin);

            $response = new Response();

            return $response->withStatus(302)->withHeader('Location', '/connexion');
        }

        return $handler->handle($request);
    }

    /**
     * setRanks.
     *
     * @param array<int, Rank> $ranks The ranks to set
     */
    protected function setRanks(?array $ranks = []): void {
        $this->ranks = $ranks;
    }
}
