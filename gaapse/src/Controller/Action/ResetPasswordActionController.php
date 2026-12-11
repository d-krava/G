<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Controller\Action;

use Gaapse\Controller\View\ResetPasswordViewController;
use Gaapse\Entity\Enum\Action;
use Gaapse\Entity\User;
use Gaapse\Service\ResetPasswordService;
use Gaapse\Utils\ArrayUtils;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Log\LogLevel;

/**
 * ResetPasswordActionController class.
 *
 * @package Gaapse\Controller\Action
 *
 * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
class ResetPasswordActionController extends ActionController {
    public function __construct(ContainerInterface $container, private readonly ResetPasswordService $resetPasswordService) {
        parent::__construct($container);
    }

    /**
     * Handle request.
     *
     * @param Request  $request  The request
     * @param Response $response The response
     *
     * @return Response The response
     */
    public function handleRequest(Request $request, Response $response): Response {
        $params = $request->getParsedBody();
        $this->checkParams($request, $params);
        $fullyQualifiedLogin = strtolower((string) ArrayUtils::get($params, 'login'));

        $logContext = [
            'request'             => $request,
            'fullyQualifiedLogin' => $fullyQualifiedLogin,
        ];

        $successUrl = $this->routeParser->urlFor('reset_password_request_success');
        $failureUrl = $this->routeParser->urlFor('reset_password_request_failure');

        // Rate limiting
        if ($this->resetPasswordService->checkRateLimit($fullyQualifiedLogin)) {
            // Generic message to avoid enumeration
            $this->resetPasswordService->log(LogLevel::ERROR, 'handleRequest: user rate limit exceeded', $logContext);

            return $response->withHeader('Location', $successUrl)->withStatus(302);
        }

        // Search for the user
        $user = $this->resetPasswordService->findUser($fullyQualifiedLogin);
        if (!$user instanceof User) {
            // redirect to "fake" success page to avoid enumeration
            $this->resetPasswordService->log(LogLevel::ERROR, 'handleRequest: user not found', $logContext);

            return $response->withHeader('Location', $successUrl)->withStatus(302);
        }

        if ($user->isDeactivated()) {
            $this->resetPasswordService->log(LogLevel::ERROR, 'handleRequest: user is deactivated', $logContext);
            $this->flash->add('error', "Le compte de l'utilisateur est désactivé. Veuillez contacter l'administrateur.");

            return $response->withHeader('Location', $failureUrl)->withStatus(302);
        }

        // Discover communication channels
        $channels               = $this->resetPasswordService->discoverUserChannels($user);
        $logContext['channels'] = $channels;
        // If no channel available, redirect to failure
        if ([] === $channels) {
            $this->resetPasswordService->log(LogLevel::WARNING, 'handleRequest: no channel available', $logContext);

            return $response->withHeader('Location', $failureUrl)->withStatus(302);
        }

        // We generate a hash of the login from the first step of the form.
        // handleRequestCanal() uses this hash to verify that the login passed as parameter is the same as the one
        // passed in the first step of the form.
        $loginHash = password_hash($fullyQualifiedLogin, PASSWORD_DEFAULT);
        // If at least one channel available, ask the user to validate the sending channel
        $this->resetPasswordService->log(LogLevel::INFO, 'handleRequest: redirecting to canal choice form', $logContext);
        $viewController = $this->container->get(ResetPasswordViewController::class);
        $canalRequest   = $request->withParsedBody(
            [
                'form_hash' => $loginHash,
                'login'     => $fullyQualifiedLogin,
                'channels'  => $channels,
            ]
        );

        return $viewController->askRequestCanal($canalRequest, $response);
    }

    /**
     * Handle request canal.
     *
     * @param Request               $request  The request
     * @param Response              $response The response
     * @param array<string, string> $args     The arguments
     *
     * @return Response The response
     */
    public function handleRequestCanal(Request $request, Response $response, array $args = []): Response {
        $params = $request->getParsedBody();
        $this->checkParams($request, $params);
        $fullyQualifiedLogin = strtolower((string) ArrayUtils::get($params, 'login'));
        $channel             = ArrayUtils::get($params, 'channel');
        $formHash            = ArrayUtils::get($params, 'form_hash');

        $logContext = [
            'request'             => $request,
            'fullyQualifiedLogin' => $fullyQualifiedLogin,
        ];

        // We ensure that the login from the hidden field is the same as passed in the first step of the form.
        if (!password_verify($fullyQualifiedLogin, (string) $formHash)) {
            $this->resetPasswordService->log(LogLevel::ALERT, 'handleRequestCanal: login hash mismatched', $logContext + ['formHash' => $formHash]);
            $failureUrl = $this->routeParser->urlFor('reset_password_request_failure');

            return $response->withHeader('Location', $failureUrl)->withStatus(302);
        }

        // Search for the user
        $user = $this->resetPasswordService->findUser($fullyQualifiedLogin);
        if (!$user instanceof User) {
            $this->resetPasswordService->log(LogLevel::ERROR, 'handleRequestCanal: user not found', $logContext);
            $successUrl = $this->routeParser->urlFor('reset_password_request_success');

            return $response->withHeader('Location', $successUrl)->withStatus(302);
        }

        // Discover communication channels
        $channels = $this->resetPasswordService->discoverUserChannels($user);

        $logContext['channels']         = $channels;
        $logContext['selected_channel'] = $channel;

        // Check that the chosen channel is available
        if (!isset($channels[$channel])) {
            $this->resetPasswordService->log(LogLevel::WARNING, 'handleRequestCanal: channel not found', $logContext);
            $failureUrl = $this->routeParser->urlFor('reset_password_request_failure');

            return $response->withHeader('Location', $failureUrl)->withStatus(302);
        }

        unset($logContext['channels']);

        // Generate, store and send the token
        $this->resetPasswordService->generateTokenAndSend($user, $channel);

        $this->resetPasswordService->log(LogLevel::INFO, 'handleRequestCanal: token generated and sent', $logContext);
        // Generic success message
        $resetLinkSentUrl = $this->routeParser->urlFor('reset_password_link_sent');

        return $response->withHeader('Location', $resetLinkSentUrl)->withStatus(302);
    }

    /**
     * Handle reset.
     *
     * @param Request  $request  The request
     * @param Response $response The response
     * @param string   $token    The token
     *
     * @return Response The response
     */
    public function handleReset(Request $request, Response $response, string $token): Response {
        $data            = (array) $request->getParsedBody();
        $password        = $data['new-password'] ?? '';
        $passwordConfirm = $data['new-password_confirm'] ?? '';

        $logContext = [
            'request' => $request,
        ];

        // Validate reset data
        $validationResult = $this->resetPasswordService->validateResetData($token, $password, $passwordConfirm);

        // If validation failed, handle different types of errors
        if (!$validationResult['valid']) {
            $this->resetPasswordService->log(LogLevel::WARNING, 'handleReset: validation failed', $logContext + ['validationResult' => $validationResult]);

            return $this->handleResetValidationError($validationResult, $response);
        }

        // Destructure validation data
        ['token' => $resetToken, 'user' => $user] = $validationResult['tokenData'];

        if ($user->isDeactivated()) {
            $this->resetPasswordService->deleteToken($resetToken->getToken());
            $this->flash->add('error', "Le compte de l'utilisateur est désactivé. Veuillez contacter l'administrateur.");
            $this->resetPasswordService->log(LogLevel::ERROR, 'handleReset: password reset forbidden for deactivated user', $logContext + ['user' => $user]);
            $url = $this->routeParser->urlFor('reset_password_request_failure');

            return $response->withHeader('Location', $url)->withStatus(302);
        }

        $logContext['fullyQualifiedLogin'] = $user->getFullyQualifiedLogin();

        // Process password reset
        $processResult = $this->resetPasswordService->processPasswordReset(['token' => $resetToken, 'user' => $user], $password);

        // Check if processing failed
        if (!$processResult['success']) {
            $this->flash->add('error', $processResult['error']);
            $this->resetPasswordService->log(LogLevel::WARNING, 'handleReset: password reset failed', $logContext + ['processResult' => $processResult]);
            $url = $this->routeParser->urlFor('reset_password_form', ['token' => $resetToken->getToken()]);

            return $response->withHeader('Location', $url)->withStatus(302);
        }

        // Destructure processing data
        ['logMessage' => $logMessage] = $processResult;

        // Log the reset action
        $this->registerLog(
            Action::RESETPASSWORD,
            $logMessage,
            $user,
            $user->getOrganizationName(),
            $user
        );

        $this->resetPasswordService->log(LogLevel::INFO, 'handleReset: password reset successful', $logContext);
        $urlSuccess = $this->routeParser->urlFor('reset_password_form_success', ['token' => $resetToken->getToken()]);

        return $response->withHeader('Location', $urlSuccess)->withStatus(302);
    }

    /**
     * Handle reset validation error.
     *
     * @param array{valid: bool, error?: string, tokenData?: array{token: mixed, user: mixed}} $validationResult The validation result
     * @param Response                                                                         $response         The response
     *
     * @return Response The response
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    private function handleResetValidationError(array $validationResult, Response $response): Response {
        // If we have tokenData, it's a password validation error
        // that should redirect to the form with the token
        if (!empty($validationResult['tokenData']['token'])) {
            ['token' => $resetToken] = $validationResult['tokenData'];
            $url                     = $this->routeParser->urlFor('reset_password_form', ['token' => $resetToken->getToken()]);
            $this->flash->add('warning', $validationResult['error']);

            return $response->withHeader('Location', $url)->withStatus(302);
        }

        // Otherwise, it's a token error that should redirect to the request page
        $this->flash->add('error', $validationResult['error']);
        $url = $this->routeParser->urlFor('reset_password_request');

        return $response->withHeader('Location', $url)->withStatus(302);
    }
}
