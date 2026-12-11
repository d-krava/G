<?php

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

declare(strict_types=1);

namespace Gaapse\Controller\Action;

use Gaapse\App\Helper;
use Gaapse\Entity\User;
use Gaapse\Service\GitlabService;
use Gaapse\Utils\ArrayUtils;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * ErrorActionController class to report errors to GitLab.
 *
 * @package Gaapse\Controller\Action
 *
 * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
 */
final class ErrorActionController extends ActionController {
    public function __construct(
        ContainerInterface $container,
        private readonly GitlabService $gitlabService,
    ) {
        parent::__construct($container);
    }

    /**
     * Create a GitLab issue from the error page form.
     *
     * @param ServerRequestInterface $request  Slim HTTP request from HTML page
     * @param ResponseInterface      $response Slim HTTP response
     */
    public function report(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        $params = $request->getParsedBody() ?? [];

        if ($this->checkParams($request, $params)) {
            $errorCode   = (string) ArrayUtils::get($params, 'error-code', '500');
            $errorUrl    = (string) ArrayUtils::get($params, 'error-url', '');
            $userComment = trim((string) ArrayUtils::get($params, 'user-comment', ''));
            $technical   = trim((string) ArrayUtils::get($params, 'technical-details', ''));

            $title = sprintf(
                'Erreur %s sur %s',
                $errorCode,
                '' !== $errorUrl ? $errorUrl : 'URL inconnue'
            );

            $descriptionParts = [Helper::config('app.name') . ' - Version ' . GAAPSE_VERSION];
            if ($this->user instanceof User) {
                $descriptionParts[] = 'Utilisateur : ' . $this->user->__toString();
            } else {
                $descriptionParts[] = 'Utilisateur : non connecté ou anonyme';
            }

            if ('' !== $userComment) {
                $descriptionParts[] = "Commentaire de l'utilisateur :\n" . nl2br($userComment);
            }

            if ('' !== $technical) {
                $descriptionParts[] = $technical;
            }

            $description = implode("\n\n---\n\n", $descriptionParts);

            if ($this->gitlabService->createIssue($title, $description)) {
                $this->flash->add('success', "Votre ticket d'incident a &eacute;t&eacute; soumis aux &eacute;quipes techniques.");
            } else {
                $this->flash->add('error', "Impossible de soumettre votre ticket d'incident aux &eacute;quipes techniques." . self::PERSISTENT_PROBLEM);
            }
        }

        $url = $this->settings->get('app.domain') . '/';

        return $response->withHeader('Location', $url)->withStatus(302);
    }
}
