<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Controller\View;

use Gaapse\Service\GitlabReleasesResult;
use Gaapse\Service\GitlabService;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * ChangeLogViewController to display change log page.
 *
 * @package Gaapse\Controller\View
 *
 * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
final class ChangeLogViewController extends ViewController {
    public function __construct(
        ContainerInterface $container,
        private readonly GitlabService $gitlabService,
    ) {
        parent::__construct($container);
    }

    /**
     * Rendering change log page controller.
     *
     * @param ServerRequestInterface $request  Slim HTTP request from HTML page
     * @param ResponseInterface      $response Slim HTTP response
     */
    public function __invoke(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        $releasesResult = $this->gitlabService->getReleasesResult();

        return $this->twig->render($response, 'changelog.html.twig', [
            'currentUrl'    => $request->getUri()->getPath(),
            'title'         => 'Journal des modifications',
            'breadcrumb'    => ['#' => 'Journal des modifications'],
            'releases'      => $releasesResult->releases,
            'releasesError' => $this->releasesErrorMessage($releasesResult),
        ]);
    }

    private function releasesErrorMessage(GitlabReleasesResult $result): ?string {
        if (!$result->hasFailed()) {
            return null;
        }

        $error = (string) $result->error;
        if (str_contains($error, '401')) {
            return "GitLab refuse le jeton d'accès configuré.";
        }

        if (str_contains($error, '404')) {
            return "Ce projet GitLab n'est pas visible sans authentification. "
                . "Rendez-le public, ou renseignez un jeton d'accès valide.";
        }

        if (str_starts_with($error, 'Adresse de')) {
            return $error;
        }

        return "Le journal des modifications n'a pas pu être chargé depuis GitLab.";
    }
}
