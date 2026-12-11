<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2024 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Utils;

use Fig\Http\Message\StatusCodeInterface;
use Gaapse\App\Helper;
use Gaapse\Entity\Exception\GaapseException;
use Gaapse\Middleware\ApiAuthorizationMiddleware;

/**
 * Utils class to use GN URL minifier API.
 *
 * @package Gaapse\Utils
 *
 * @author  Xavier MADIOT <x.madiot@girondenumerique.fr>
 */
class UrlMinifierUtils {
    /**
     * Consume GNUrlMinifier API to minify an URL.
     *
     * @param string $url URL to minify
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     *
     * @return string The minified URL
     *
     * @throws GaapseException
     */
    public static function getReducedUrl(string $url): string {
        $result = APIUtils::callUrl(
            Helper::config('app.shortener_url') . '/api/v1/reduce',
            null,
            'POST',
            [ApiAuthorizationMiddleware::API_KEY_HEADER_NAME . ': ' . Helper::config('app.api_key')],
            $url,
            true
        );

        if (is_object($result) && StatusCodeInterface::STATUS_OK === $result->code && $result->success) {
            return $result->results;
        }

        if (is_object($result) && StatusCodeInterface::STATUS_INTERNAL_SERVER_ERROR === $result->code && !$result->success) {
            throw new GaapseException($result->message);
        }

        throw new GaapseException("Une erreur est survenue lors de l'appel au réducteur d'URL.");
    }

    /**
     * Consume GNUrlMinifier API to get a base64 encoded QRCode image URL.
     *
     * @param string $url URL to transform on QR code image
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     *
     * @return string The base64 encoded QR code image URL
     *
     * @throws GaapseException
     */
    public static function getQRCode(string $url): string {
        $result = APIUtils::callUrl(
            Helper::config('app.shortener_url') . '/api/v1/qr',
            null,
            'POST',
            [ApiAuthorizationMiddleware::API_KEY_HEADER_NAME . ': ' . Helper::config('app.api_key')],
            $url,
            true
        );

        if (is_object($result) && StatusCodeInterface::STATUS_OK === $result->code && $result->success) {
            return $result->results;
        }

        if (is_object($result) && StatusCodeInterface::STATUS_INTERNAL_SERVER_ERROR === $result->code && !$result->success) {
            throw new GaapseException($result->message);
        }

        throw new GaapseException("Une erreur est survenue lors de l'appel au générateur de QR code.");
    }
}
