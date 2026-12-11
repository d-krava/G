<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2024 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Controller\Action;

use Gaapse\Controller\Controller;
use Gaapse\Utils\ArrayUtils;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Exception\HttpBadRequestException;

/**
 * ActionController interface class to load commons object for action controllers.
 *
 * @package Gaapse\Controller\Action
 *
 * @author  Xavier MADIOT <x.madiot@girondenumerique.fr>
 */
abstract class ActionController extends Controller {
    public const string JSON_CONTENT = 'application/json';

    public const string PERSISTENT_PROBLEM = "<br />Si le probl&egrave;me persiste, veuillez contacter l'administrateur de cette plateforme.";

    /**
     * Check if a params array from HTML form is empty.
     *
     * @param ServerRequestInterface $request HTTP input request
     * @param array<string, string>  $params  HTML form values as array
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     *
     * @throws HttpBadRequestException When array is null or empty
     */
    protected function checkParams(ServerRequestInterface $request, array $params): bool {
        if (ArrayUtils::arrayIsNotEmpty($params)) {
            return true;
        }

        throw new HttpBadRequestException($request);
    }

    /**
     * Display flash messages for messages array set in a complex service.
     *
     * @param array<int, array<string, string>> $messages Messages set in an array as $status => $messageText
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    protected function setFlashMessages(array $messages): void {
        foreach ($messages as $item) {
            foreach ($item as $status => $message) {
                if ('error' == $status) {
                    $message .= self::PERSISTENT_PROBLEM;
                }

                $this->flash->add($status, $message);
            }
        }
    }
}
