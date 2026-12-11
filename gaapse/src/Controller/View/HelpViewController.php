<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Controller\View;

use Gaapse\Service\HelpCenterService;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * HelpViewController to display the online help center.
 *
 * @package Gaapse\Controller\View
 *
 * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
 */
final class HelpViewController extends ViewController {
    private readonly HelpCenterService $helpCenterService;

    public function __construct(ContainerInterface $container) {
        parent::__construct($container);
        $this->helpCenterService = $container->get(HelpCenterService::class);
    }

    /**
     * Rendering help center page controller.
     *
     * @param ServerRequestInterface $request  Slim HTTP request from HTML page
     * @param ResponseInterface      $response Slim HTTP response
     */
    public function __invoke(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        $help = $this->helpCenterService->load();

        return $this->twig->render($response, 'help.html.twig', [
            'currentUrl' => $request->getUri()->getPath(),
            'title'      => $help->title,
            'breadcrumb' => ['#' => $help->title],
            'help'       => $help,
        ]);
    }
}
