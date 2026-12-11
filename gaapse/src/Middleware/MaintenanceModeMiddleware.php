<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2023 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Middleware;

use Gaapse\App\Settings\SettingsInterface;
use Gaapse\Entity\Enum\Rank;
use Gaapse\Entity\User;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\App;
use Slim\Views\Twig;

/**
 * Middleware to handle maintenance mode.
 *
 * This middleware checks if maintenance mode is enabled and shows a maintenance page
 * for all users except global administrators. Authentication routes remain accessible
 * during maintenance to allow users to log in.
 *
 * @package Gaapse\Middleware
 *
 * @author  William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
class MaintenanceModeMiddleware implements MiddlewareInterface {
    protected Twig $twig;

    protected ?User $user = null;

    /**
     * Constructor.
     *
     * @param ContainerInterface $container The container instance
     * @param SettingsInterface  $settings  The settings instance
     */
    public function __construct(protected ContainerInterface $container, protected SettingsInterface $settings) {
        $this->twig = $this->container->get('view');
        $this->user = $this->container->get('user');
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
        $response = $handler->handle($request);

        if ($this->settings->get('app.maintenance_mode.enabled')) {
            // Check if this is an authentication-related route that should always be accessible
            if ($this->isAuthenticationRoute($request)) {
                return $response;
            }

            // Check if user should bypass maintenance mode
            if ($this->shouldBypassMaintenance()) {
                return $response;
            }

            $response = $this->container->get(App::class)->getResponseFactory()->createResponse();
            $response = $response->withStatus(503)->withHeader('Retry-After', 60 * 5);

            return $this->twig->render($response, 'maintenance.html.twig', [
                'currentUrl' => $request->getUri()->getPath(),
                'title'      => 'Site en maintenance',
                'message'    => $this->settings->get('app.maintenance_mode.message'),
                'breadcrumb' => ['#' => 'Site en maintenance'],
            ]);
        }

        return $response;
    }

    /**
     * Check if the current user should bypass maintenance mode (if bypass allowed).
     *
     * Only GN administrators can bypass maintenance mode.
     *
     * @return bool True if user should bypass maintenance mode, false otherwise
     */
    private function shouldBypassMaintenance(): bool {
        return
            $this->settings->get('app.maintenance_mode.admin_bypass')
            && $this->user instanceof User
            && Rank::ADMINGN === $this->user->getRank();
    }

    /**
     * Check if the current route is an authentication-related route that should always be accessible.
     *
     * @param ServerRequestInterface $request The request instance
     *
     * @return bool True if the route is an authentication route, false otherwise
     */
    private function isAuthenticationRoute(ServerRequestInterface $request): bool {
        $path = $request->getUri()->getPath();

        // Authentication routes that should always be accessible during maintenance
        $authRoutes = [
            '/connexion',                    // Login page
            '/action/login',                 // Login action
            '/action/logout',                // Logout action
            '/action/openid-connect',        // OpenID Connect
            '/action/check-sso',             // SSO check
            '/action/refresh-sso',           // SSO refresh
        ];

        return array_any($authRoutes, fn (string $authRoute): bool => str_starts_with($path, $authRoute));
    }
}
