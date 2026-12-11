<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\App\Error;

use Psr\Http\Message\ServerRequestInterface;
use Slim\Exception\HttpForbiddenException;

/**
 * Turns a failed CSRF check into a reload hint instead of a generic bad request.
 */
final class CsrfFailureHandler {
    public const string EXPIRED_PAGE_MESSAGE = 'Cette page a expiré. Rechargez-la, puis renvoyez le formulaire.';

    public function __invoke(ServerRequestInterface $request): never {
        throw new HttpForbiddenException($request, self::EXPIRED_PAGE_MESSAGE);
    }
}
