<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Utils;

use Gaapse\Entity\ApiResponse;
use Psr\Http\Message\ResponseInterface;
use SensitiveParameter;
use stdClass;

/**
 * Utils class to call API endpoints through cURL.
 *
 * @package Gaapse\Utils
 *
 * @author  Alexis ZUCHER <a.zucher@girondenumerique.fr>
 */
class APIUtils {
    /**
     * Call an url.
     *
     * @param string       $url            Endpoint domain URL
     * @param string       $authentication Service authentication
     * @param string       $method         (optional) HTTP method, GET by default
     * @param list<string> $headerParams   (optional) parameter in header of the request
     * @param string       $params         (optional) Parameters as string, null by default
     * @param bool         $isParamsJson   (optional) Flag to know if paramters are passed as JSON object or string, false by default
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     *
     * @return array<int|string, mixed>|stdClass|string result of the request http
     */
    public static function callUrl(string $url, #[SensitiveParameter] ?string $authentication = null, string $method = 'GET', ?array $headerParams = null, ?string $params = null, bool $isParamsJson = false): mixed {
        $headerHttp = [];
        $ch         = curl_init();
        $options    = [
            CURLOPT_URL            => $url,
            CURLOPT_HEADER         => false,
            CURLOPT_HTTP_VERSION   => CURL_HTTP_VERSION_1_1,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_SSL_VERIFYPEER => false,
        ];

        curl_setopt_array($ch, $options);
        if ($isParamsJson) {
            $headerHttp[] = 'Cache-Control: no-cache';
            $headerHttp[] = 'content-type:application/json;charset=utf-8';
        }

        if (!is_null($headerParams)) {
            foreach ($headerParams as $headerParam) {
                $headerHttp[] = $headerParam;
            }
        }

        if ([] !== $headerHttp) {
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headerHttp);
        }

        if (!is_null($params)) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $params);
        }

        if (!is_null($authentication)) {
            curl_setopt($ch, CURLOPT_USERPWD, $authentication);
        }

        $rawResponse = curl_exec($ch);
        if (false === $rawResponse || 0 !== curl_errno($ch)) {
            $error = curl_error($ch);

            return '' !== $error ? $error : 'Unknown cURL error';
        }

        $response = json_decode($rawResponse);
        if (JSON_ERROR_NONE !== json_last_error()) {
            return $rawResponse;
        }

        return $response;
    }

    /**
     * Prepare response object with status, header and object results in JSON format.
     *
     * @param ResponseInterface        $response  Response from Slim framework routing
     * @param int                      $code      HTTP status code
     * @param string                   $message   Query status message
     * @param float                    $startTime Query start time to calculate query execution time
     * @param bool                     $success   (optional) Flag to indicate if the query was successful
     * @param string|array<mixed>|null $results   (optional) Results JSON encoded as string
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    public static function writeResponse(ResponseInterface $response, int $code, string $message, float $startTime, ?bool $success = true, string|array|null $results = null): ResponseInterface {
        $apiResponse = new ApiResponse($code, $message, $success, $results);
        $apiResponse->setTime((int) round(microtime(true) * 1000 - $startTime));
        $response->getBody()->write(json_encode($apiResponse->jsonSerialize(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        return $response->withStatus($code)->withHeader('Content-Type', 'application/json');
    }
}
