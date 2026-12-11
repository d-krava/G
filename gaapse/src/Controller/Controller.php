<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Controller;

use Gaapse\App\Settings\SettingsInterface;
use Gaapse\Entity\Enum\Action;
use Gaapse\Entity\Executor;
use Gaapse\Entity\Log;
use Gaapse\Entity\User;
use Gaapse\Lib\Cache\AppTagAwareCachePoolInterface;
use Gaapse\Lib\LogDAO;
use Monolog\Logger;
use Odan\Session\FlashInterface;
use Odan\Session\SessionInterface;
use Odan\Session\SessionManagerInterface;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Slim\Interfaces\RouteParserInterface;
use Slim\Views\Twig;

/**
 * Interface Controller
 * Interface for different controllers for loading common objects.
 *
 * @package Gaapse\Controller
 *
 * @author  Alexis ZUCHER <a.zucher@girondenumerique.fr>
 */
class Controller {
    protected SessionInterface&SessionManagerInterface $session;

    protected FlashInterface $flash;

    protected Twig $twig;

    protected ?User $user;

    protected AppTagAwareCachePoolInterface $cache;

    protected LogDAO $logDao;

    protected Logger $logger;

    protected SettingsInterface $settings;

    protected RouteParserInterface $routeParser;

    /**
     * Constructor.
     *
     * @param ContainerInterface $container The container
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     */
    public function __construct(protected ContainerInterface $container) {
        // Session
        $this->session = $this->container->get(SessionInterface::class);

        // Flash messages
        $this->flash = $this->container->get('flash');

        // Twig view
        $this->twig = $this->container->get('view');

        // Authenticated user
        $this->user = $this->container->get('user');

        // Redis cache
        $this->cache = $this->container->get(AppTagAwareCachePoolInterface::class);

        // Log DAO
        $this->logDao = $this->container->get(LogDAO::class);

        // Application Settings
        $this->settings = $this->container->get(SettingsInterface::class);

        // Application logger
        $this->logger = $container->get(LoggerInterface::class);

        $this->routeParser = $this->container->get(RouteParserInterface::class);
    }

    /**
     * Add a log line in Redis database.
     *
     * @param Action $action        Enum action type
     * @param string $message       Log message
     * @param User   $user          The user who performs the action
     * @param string $domain        The domain concerned by the action
     * @param User   $concernedUser The user who is concerned by the action
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     *
     * @return bool true on success, false otherwise
     */
    protected function registerLog(Action $action, string $message, User $user, string $domain, ?User $concernedUser = null): bool {
        $executor = Executor::createFromUser($user);

        return $this->logDao->addLog(new Log($action, $message, $executor, $domain, $concernedUser));
    }
}
