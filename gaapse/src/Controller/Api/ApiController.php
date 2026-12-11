<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Controller\Api;

use Fig\Http\Message\StatusCodeInterface;
use OpenApi\Attributes as OA;
use OpenApi\Attributes\OpenApi;

/**
 * ApiController interface class to load commons object for API controllers.
 *
 * @package Gaapse\Controller\Api
 *
 * @author  Xavier MADIOT <x.madiot@girondenumerique.fr>
 */
#[OpenApi(security: [['api_key' => []]])]
#[OA\Info(
    version: '1.2.0',
    description: 'Service API Gaapse ' . OPENAPI_PROVIDER_FULLNAME . '.',
    title: 'API Gaapse ' . OPENAPI_PROVIDER
)]
#[OA\License(name: 'Apache 2.0', url: 'https://www.apache.org/licenses/LICENSE-2.0.html')]
#[OA\SecurityScheme(securityScheme: 'api_key', type: 'apiKey', name: 'X-Api-Key', in: 'header')]
// @see ApiAuthorizationMiddleware to find why we're using X-API-KEY and not api_key as header name
#[OA\Server(url: OPENAPI_SERVER, description: OPENAPI_SERVER_DESCRIPTION . OPENAPI_PROVIDER)]
abstract class ApiController {
    public const string PERSISTENT_PROBLEM = "Si le probl&egrave;me persiste, veuillez contacter l'administrateur de cette plateforme.";

    public const string BAD_REQUEST = 'Requête erronée, il se peut que le(s) paramètre(s) soi(en)t mal saisi(s).';

    /**
     * Get status code and message from service messages array.
     *
     * @param array<int, array<string, string>> $serviceMessages Service messages array
     * @param int                               $code            HTTP status code by reference
     * @param string                            $message         HTTP result message by reference
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    protected function setStatusCodeMessageFromService(array $serviceMessages, int &$code, string &$message): void {
        foreach ($serviceMessages as $item) {
            foreach ($item as $status => $msg) {
                switch ($status) {
                    case 'info':
                    case 'success':
                        $code = StatusCodeInterface::STATUS_OK;
                        break;
                    case 'warning':
                        $code = StatusCodeInterface::STATUS_NOT_ACCEPTABLE;
                        break;
                    case 'error':
                        $msg .= self::PERSISTENT_PROBLEM;
                        $code = StatusCodeInterface::STATUS_INTERNAL_SERVER_ERROR;
                        break;
                    default:
                        $code = StatusCodeInterface::STATUS_OK;
                }

                $message = strip_tags(html_entity_decode((string) $msg));
            }
        }
    }
}
