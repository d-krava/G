<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2023 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Controller\View;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Classe LegalDisclaimerViewController to render application legal disclaimer page.
 *
 * @package Reporting\Controller\View
 *
 * @author  Xavier MADIOT <x.madiot@girondenumerique.fr>
 */
final class LegalDisclaimerViewController extends ViewController {
    public function __invoke(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        return $this->twig->render($response, 'legal-disclaimer.html.twig', [
            'currentUrl' => $request->getUri()->getPath(),
            'title'      => 'Mentions légales',
            'breadcrumb' => ['#' => 'Mentions légales'],
        ]);
    }
}
