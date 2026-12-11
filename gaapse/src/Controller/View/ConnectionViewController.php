<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Controller\View;

use Gaapse\Entity\Enum\Rank;
use Gaapse\Utils\ArrayUtils;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * ConnectionViewController to display login.
 *
 * @package Gaapse\Controller\View
 *
 * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
 */
final class ConnectionViewController extends ViewController {
    /**
     * Display connection page.
     *
     * @param ServerRequestInterface $request          The request
     * @param ResponseInterface      $response         The response
     * @param string                 $organizationName The organization name
     *
     * @return ResponseInterface The response
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     */
    public function __invoke(ServerRequestInterface $request, ResponseInterface $response, ?string $organizationName = null): ResponseInterface {
        if (!is_null($this->user)) {
            if (
                !in_array($organizationName, [null, '', '0'], true)
                && (Rank::ADMIN === $this->user->getRank() || Rank::ADMINGN === $this->user->getRank())
            ) {
                $url = '/administration/' . $organizationName;
            } elseif (Rank::ADMINGN === $this->user->getRank()) {
                $url = '/administration';
            } else {
                $url = '/compte';
            }

            return $response->withHeader('Location', $url)->withStatus(302);
        }

        if ($this->settings->get('oidc.connexion_enabled')) {
            if (!in_array($organizationName, [null, '', '0'], true)) {
                return $response->withStatus(302)->withHeader('Location', '/action/openid-connect/' . urlencode($organizationName));
            }

            return $response->withStatus(302)->withHeader('Location', '/action/openid-connect');
        }

        return $this->twig->render($response, 'connection.html.twig', [
            'currentUrl'   => $request->getUri()->getPath(),
            'title'        => 'Connexion',
            'breadcrumb'   => ['#' => 'Connexion'],
            'organization' => $organizationName,
        ]);
    }

    /**
     * Display legacy connection page.
     *
     * @param ServerRequestInterface $request  The request
     * @param ResponseInterface      $response The response
     * @param array<string, string>  $args     The arguments
     *
     * @return ResponseInterface The response
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     */
    public function legacyConnection(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface {
        $organization = ArrayUtils::get($args, 'organization');
        if (!is_null($this->user)) {
            if (
                !empty($organization)
                && (Rank::ADMIN === $this->user->getRank() || Rank::ADMINGN === $this->user->getRank())
            ) {
                $url = '/administration/' . $organization;
            } elseif (Rank::ADMINGN === $this->user->getRank()) {
                $url = '/administration';
            } else {
                $url = '/compte';
            }

            return $response->withHeader('Location', $url)->withStatus(302);
        }

        return $this->twig->render($response, 'connection.html.twig', [
            'currentUrl'   => $request->getUri()->getPath(),
            'title'        => 'Connexion Legacy',
            'breadcrumb'   => ['#' => 'Connexion'],
            'organization' => $organization,
        ]);
    }
}
