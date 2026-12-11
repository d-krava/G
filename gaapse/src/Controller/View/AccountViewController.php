<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Controller\View;

use Gaapse\Entity\Enum\Rank;
use Gaapse\Lib\UserDAO;
use Gaapse\Service\GemelService;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * AccountViewController to display account GUI.
 *
 * @package Gaapse\Controller\View
 *
 * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
 */
final class AccountViewController extends ViewController {
    public const string MY_ACCOUNT_TITLE = 'Mon compte';

    private readonly UserDAO $userDao;

    public function __construct(ContainerInterface $container) {
        parent::__construct($container);
        $this->userDao = $container->get(UserDAO::class);
    }

    /**
     * Display account page.
     *
     * @param ServerRequestInterface $request  The request
     * @param ResponseInterface      $response The response
     *
     * @return ResponseInterface The response
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     */
    public function __invoke(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        $arrayUserAdvancedSettings = $this->userDao->getUserAdvancedSettings($this->user);
        if (!is_null($this->user)) {
            if (Rank::ADMINGN === $this->user->getRank()) {
                $breadcrumb = ['/administration' => 'Domaines', '#' => self::MY_ACCOUNT_TITLE];
            } elseif (Rank::ADMIN === $this->user->getRank()) {
                $breadcrumb = ['/administration/' . $this->user->getOrganizationName() => 'Mon domaine', '#' => self::MY_ACCOUNT_TITLE];
            } elseif (Rank::AGENT === $this->user->getRank()) {
                $breadcrumb = ['#' => self::MY_ACCOUNT_TITLE];
            }
        }

        $arraySignatureInfos = $this->userDao->getUserSignatureInfos($this->user);

        $mailboxesActive = GemelService::getActiveMailboxes($this->user->getOrganizationName());

        $gemelAccountUrl = in_array($this->user->getLogin(), $mailboxesActive) ? GemelService::buildGemelAccountUrl() : false;

        return $this->twig->render($response, 'account.html.twig', [
            'currentUrl'       => $request->getUri()->getPath(),
            'title'            => self::MY_ACCOUNT_TITLE,
            'breadcrumb'       => $breadcrumb ?? [],
            'organizationName' => $this->user->getOrganizationName(),
            'userSettings'     => $arrayUserAdvancedSettings,
            'signatureInfos'   => $arraySignatureInfos,
            'gemelAccountUrl'  => $gemelAccountUrl,
        ]);
    }
}
