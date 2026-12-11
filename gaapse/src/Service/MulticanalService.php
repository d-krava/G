<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2024 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Service;

use Fig\Http\Message\StatusCodeInterface;
use Gaapse\App\Helper;
use Gaapse\Entity\Exception\GaapseException;
use Gaapse\Middleware\ApiAuthorizationMiddleware;
use Gaapse\Utils\APIUtils;
use Html2Text\Html2Text;
use Psr\Log\LoggerInterface;
use stdClass;

/**
 * Utils class to use GN Multicanal API.
 *
 * @package Gaapse\Service
 *
 * @author  Xavier MADIOT <x.madiot@girondenumerique.fr>
 */
class MulticanalService {
    /**
     * Consume GN Multicanal API to send an email.
     *
     * @param string             $object  Email object
     * @param string             $message Email message
     * @param array<int, string> $emails  Email recipients
     * @param string             $from    Email sender
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     *
     * @return bool true on success, false otherwise
     *
     * @throws GaapseException
     */
    public static function sendEmail(string $object, string $message, array $emails, string $from): bool {
        $email                  = new stdClass();
        $email->object          = $object;
        $email->body            = $message;
        $email->emails          = $emails;
        $email->replyTo         = $from;
        $email->replyToEmail    = $from;
        $email->organization    = 'girondenumerique.fr';
        $email->customMailerKey = strtolower((string) Helper::config('app.name'));

        if (empty(Helper::config('app.multicanal_api_url'))) {
            $logger = Helper::getContainer()->get(LoggerInterface::class);
            $logger->warning('GN Multicanal API URL is not configured.');
            $logger->warning(
                'le message "{message}" aurait du être envoyé à {emails}.',
                [
                    'message' => new Html2Text($message)->getText(),
                    'emails'  => implode(', ', $emails),
                ]
            );

            return true;
        }

        $result = APIUtils::callUrl(
            Helper::config('app.multicanal_api_url') . '/send/email',
            null,
            'POST',
            [ApiAuthorizationMiddleware::API_KEY_HEADER_NAME . ': ' . Helper::config('app.api_key')],
            json_encode($email),
            true
        );

        if (is_object($result) && StatusCodeInterface::STATUS_OK === $result->code && $result->success) {
            return true;
        }

        if (is_object($result) && StatusCodeInterface::STATUS_INTERNAL_SERVER_ERROR === $result->code && !$result->success) {
            throw new GaapseException($result->message);
        }

        throw new GaapseException("Une erreur est survenue lors de l'appel à l'API Multicanal pour l'envoi de l'email.");
    }

    /**
     * Consume GN Multicanal API to send a SMS.
     *
     * @param string $message     SMS message
     * @param string $mobilePhone Mobile phone number
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     *
     * @return bool true on success, false otherwise
     *
     * @throws GaapseException
     */
    public static function sendSMS(string $message, string $mobilePhone): bool {
        $smsToSend                  = new stdClass();
        $smsToSend->mobiles         = [$mobilePhone];
        $smsToSend->message         = $message;
        $smsToSend->organization    = 'girondenumerique.fr';
        $smsToSend->applicationCode = strtolower((string) Helper::config('app.name'));

        $result = APIUtils::callUrl(
            Helper::config('app.multicanal_api_url') . '/send/sms',
            null,
            'POST',
            [ApiAuthorizationMiddleware::API_KEY_HEADER_NAME . ': ' . Helper::config('app.api_key')],
            json_encode($smsToSend),
            true
        );

        if (is_object($result) && StatusCodeInterface::STATUS_OK === $result->code && $result->success) {
            return true;
        }

        if (is_object($result) && StatusCodeInterface::STATUS_INTERNAL_SERVER_ERROR === $result->code && !$result->success) {
            throw new GaapseException($result->message);
        }

        throw new GaapseException("Une erreur est survenue lors de l'appel à l'API ComClic pour l'envoi du SMS.");
    }
}
