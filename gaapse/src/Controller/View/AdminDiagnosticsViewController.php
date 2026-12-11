<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Controller\View;

use Gaapse\Service\AdminDiagnosticsService;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * ADMINGN-only private diagnostics page (requirements, connectivity, proxy / IP).
 */
final class AdminDiagnosticsViewController extends ViewController {
    public function __construct(
        ContainerInterface $container,
        private readonly AdminDiagnosticsService $adminDiagnosticsService,
    ) {
        parent::__construct($container);
    }

    public function display(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        return $this->twig->render($response, 'admin-diagnostics.html.twig', [
            'currentUrl'   => $request->getUri()->getPath(),
            'title'        => 'Diagnostics',
            'breadcrumb'   => ['#' => 'Diagnostics'],
            'requirements' => $this->adminDiagnosticsService->collectRequirements(),
            'connections'  => $this->adminDiagnosticsService->collectConnections($this->settings),
            'proxy'        => $this->adminDiagnosticsService->collectProxy($request, $this->settings),
        ]);
    }
}
