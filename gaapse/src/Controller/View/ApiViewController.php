<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Controller\View;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * ApiViewController to display Api UI.
 *
 * @package Gaapse\Controller\View
 *
 * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
 */
final class ApiViewController extends ViewController {
    public const string SWAGGER_JSON_FILE_PUBLIC_URI = '/resources/api/v1/swagger.json';

    public function __invoke(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        $swaggerJsonFileMtime = filemtime($this->settings->get('app.public_dir') . self::SWAGGER_JSON_FILE_PUBLIC_URI);

        return $this->twig->render($response, 'api.html.twig', [
            'currentUrl'           => $request->getUri()->getPath(),
            'title'                => 'Documentation API',
            'breadcrumb'           => ['#' => 'Documentation API'],
            'swaggerJsonPublicUri' => self::SWAGGER_JSON_FILE_PUBLIC_URI,
            'swaggerJsonFileMtime' => $swaggerJsonFileMtime,
        ]);
    }
}
