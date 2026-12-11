<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Controller\View;

use Gaapse\Entity\ResetToken;
use Gaapse\Lib\ResetTokenDAO;
use Gaapse\Service\ResetPasswordService;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/**
 * Contrôleur pour l'affichage des vues de réinitialisation de mot de passe.
 *
 * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
class ResetPasswordViewController extends ViewController {
    public function __construct(ContainerInterface $container, private readonly ResetTokenDAO $tokenDAO, private readonly ResetPasswordService $resetPasswordService) {
        parent::__construct($container);
    }

    /**
     * Display reset password request form.
     *
     * @param Request  $request  The request
     * @param Response $response The response
     *
     * @return Response The response
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function showRequestForm(Request $request, Response $response): Response {
        $prefilledLogin = $request->getQueryParams()['login'] ?? false;

        return $this->twig->render($response, 'reset-password/reset-password-request.html.twig', [
            'title'          => 'Mot de passe oublié ?',
            'prefilledLogin' => $prefilledLogin,
        ]);
    }

    /**
     * Display reset password request canal form.
     *
     * @param Request  $request  The request
     * @param Response $response The response
     *
     * @return Response The response
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function askRequestCanal(Request $request, Response $response): Response {
        $data                = $request->getParsedBody();
        $channels            = $data['channels'] ?? [];
        $fullyQualifiedLogin = $data['login'] ?? '';
        $formHash            = $data['form_hash'] ?? '';

        return $this->twig->render(
            $response,
            'reset-password/reset-password-request-canal.html.twig',
            [
                'title'     => 'Réinitialisation de mot de passe',
                'channels'  => $channels,
                'login'     => $fullyQualifiedLogin,
                'form_hash' => $formHash,
            ]
        );
    }

    /**
     * Display reset password request failure.
     *
     * @param Request  $request  The request
     * @param Response $response The response
     *
     * @return Response The response
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function showRequestFailure(Request $request, Response $response): Response {
        return $this->twig->render($response, 'reset-password/reset-password-request-failure.html.twig', [
            'title' => 'Réinitialisation de mot de passe',
        ]);
    }

    /**
     * Display reset password request success.
     *
     * @param Request  $request  The request
     * @param Response $response The response
     *
     * @return Response The response
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function showRequestSuccess(Request $request, Response $response): Response {
        return $this->twig->render($response, 'reset-password/reset-password-request-success.html.twig', [
            'title' => 'Réinitialisation de mot de passe',
        ]);
    }

    /**
     * Display reset password request link sent.
     *
     * @param Request  $request  The request
     * @param Response $response The response
     *
     * @return Response The response
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function showRequestLinkSent(Request $request, Response $response): Response {
        $validityDuration = $this->resetPasswordService->getFormattedTokenValidity();

        return $this->twig->render($response, 'reset-password/reset-password-link-sent.html.twig', [
            'title'            => 'Lien envoyé avec succès',
            'validityDuration' => $validityDuration,
        ]);
    }

    /**
     * Display reset password form.
     *
     * @param Request  $request  The request
     * @param Response $response The response
     * @param string   $token    The token
     *
     * @return Response The response
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function showResetForm(Request $request, Response $response, string $token): Response {
        $resetToken = $this->tokenDAO->getToken($token);

        if (!$resetToken instanceof ResetToken) {
            $this->flash->add('error', 'Lien de réinitialisation invalide ou expiré.');
            $url = $this->routeParser->urlFor('reset_password_request');

            return $response->withHeader('Location', $url)->withStatus(302);
        }

        $username = $resetToken->getFullyQualifiedLogin();

        // TODO: Check usage quota if needed (e.g., maximum number of uses)
        return $this->twig->render(
            $response,
            'reset-password/reset-password-form.html.twig',
            [
                'title'    => 'Réinitialisation de mot de passe',
                'token'    => $token,
                'username' => $username,
            ]
        );
    }

    /**
     * Display reset password form success.
     *
     * @param Request  $request  The request
     * @param Response $response The response
     * @param string   $token    The token
     *
     * @return Response The response
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function showResetFormSuccess(Request $request, Response $response, string $token): Response {
        return $this->twig->render($response, 'reset-password/reset-password-form-success.html.twig', [
            'title' => 'Mot de passe modifié avec succès',
        ]);
    }
}
