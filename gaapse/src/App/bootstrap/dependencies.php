<?php

// SPDX-FileCopyrightText: 2024 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

declare(strict_types=1);

use DI\ContainerBuilder;
use Gaapse\App\Error\CsrfFailureHandler;
use Gaapse\App\Error\ErrorHandler;
use Gaapse\App\Error\Renderers\HtmlErrorRenderer;
use Gaapse\App\Error\Renderers\JsonErrorRenderer;
use Gaapse\App\Helper;
use Gaapse\App\Logger\LoggerFactory;
use Gaapse\App\Settings\SettingsInterface;
use Gaapse\Console\DeactivateUser;
use Gaapse\Console\DomainsLogs;
use Gaapse\Console\FlagAndDeactivateInactiveUsers;
use Gaapse\Console\ManageOpenLdap;
use Gaapse\Console\MinifyAssetsCommand;
use Gaapse\Console\PersonalizeAppCommand;
use Gaapse\Console\RobotLogsPurge;
use Gaapse\Console\SwaggerGenerateCommand;
use Gaapse\Console\SynchronizePastellAccountWithGaapse;
use Gaapse\Console\UpdatePassword;
use Gaapse\Lib\Cache\AppTagAwareCachePoolInterface;
use Gaapse\Lib\Cache\NullAppTagAwareCachePool;
use Gaapse\Lib\LogDAO;
use Gaapse\Lib\RedisConnection;
use Gaapse\Lib\ResetTokenDAO;
use Gaapse\Lib\TwigExtension;
use Gaapse\Lib\UserDAO;
use Gaapse\Service\AdministratedDomainsProviderInterface;
use Gaapse\Service\OrganizationAssociationService;
use Gaapse\Service\ResetPasswordService;
use Jumbojett\OpenIDConnectClient;
use Monolog\Formatter\LineFormatter;
use Monolog\Handler\RotatingFileHandler;
use Monolog\Logger;
use Monolog\Processor\PsrLogMessageProcessor;
use Odan\Session\FlashInterface;
use Odan\Session\PhpSession;
use Odan\Session\SessionInterface;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Log\LoggerInterface;
use Slim\App;
use Slim\Csrf\Guard;
use Slim\Factory\AppFactory;
use Slim\Interfaces\RouteParserInterface;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Views\Twig;
use Symfony\Component\Console\Application;
use Twig\Extension\DebugExtension;
use Twig\Extra\String\StringExtension;

use function DI\autowire;
use function DI\create;
use function DI\Factory;
use function DI\get;
use function DI\value;

return function (ContainerBuilder $containerBuilder): void {
    $containerBuilder->addDefinitions([
        App::class                                   => Factory(AppFactory::createFromContainer(...)),
        Helper::class                                => autowire(),
        ErrorHandler::class                          => function (App $app, LoggerInterface $logger): ErrorHandler {
            $errorHandler = new ErrorHandler($app->getCallableResolver(), $app->getResponseFactory(), $logger);
            $errorHandler->registerErrorRenderer('text/html', HtmlErrorRenderer::class);
            $errorHandler->registerErrorRenderer('application/json', JsonErrorRenderer::class);

            return $errorHandler;
        },
        SessionInterface::class                      => DI\factory(
            // Odan\Session\PhpSession is configured via constructor options (no setOptions()).
            fn (SettingsInterface $settings): PhpSession => new PhpSession($settings->get('session'))
        ),
        // Alias to reuse the same session instance for concrete-type injections.
        PhpSession::class                            => get(SessionInterface::class),
        RouteParserInterface::class                  => fn (App $app): RouteParserInterface => $app->getRouteCollector()->getRouteParser(),
        LoggerFactory::class                         => autowire(),
        LoggerInterface::class                       => DI\factory(function (SettingsInterface $settings): Logger {
            $logger = new Logger($settings->get('logger.name'));

            $filename            = sprintf('%s/%s.log', $settings->get('logger.path'), $settings->get('logger.name'));
            $rotatingFileHandler = new RotatingFileHandler($filename, 0, $settings->get('logger.level'), true, 0o777);

            // The last "true" here tells monolog to remove empty []'s
            $rotatingFileHandler->setFormatter(new LineFormatter(null, null, false, true));

            $logger->pushHandler($rotatingFileHandler);

            // Processes a log record's message according to PSR-3 rules, replacing {foo} with the value from $context['foo']
            $psr3LogProcessor = new PsrLogMessageProcessor(null, true);
            $logger->pushProcessor($psr3LogProcessor);

            return $logger;
        }),
        OpenIDConnectClient::class                   => create(OpenIDConnectClient::class)
            ->constructor(
                factory(fn (SettingsInterface $settings): string => $settings->get('oidc.provider_url')),
                factory(fn (SettingsInterface $settings): string => $settings->get('oidc.client_id')),
                factory(fn (SettingsInterface $settings): string => $settings->get('oidc.client_secret')),
            )
            ->method('addScope', factory(fn (SettingsInterface $settings): array => $settings->get('oidc.scopes')))
            ->method('setVerifyHost', factory(fn (SettingsInterface $settings): bool => $settings->get('oidc.ssl_verify')))
            ->method('setVerifyPeer', factory(fn (SettingsInterface $settings): bool => $settings->get('oidc.ssl_verify')))
            ->lazy(),
        ResponseFactoryInterface::class              => create(ResponseFactory::class),
        'csrf'                                       => autowire(Guard::class)
            ->method('setPersistentTokenMode', true)
            ->method('setFailureHandler', value(new CsrfFailureHandler())),

        'cache'                                      => get(AppTagAwareCachePoolInterface::class),
        AppTagAwareCachePoolInterface::class         => function (SettingsInterface $settings, RedisConnection $redisConnection): AppTagAwareCachePoolInterface {
            if (false === $settings->get('cache.symfony_enabled')) {
                return new NullAppTagAwareCachePool();
            }

            return $redisConnection->getCache();
        },
        'view'                                       => get(Twig::class),
        Twig::class                                  => function (SettingsInterface $settings, Helper $helper): Twig {
            if (!$settings->get('env.development')) {
                $view = Twig::create(
                    $settings->get('twig.templates_path'),
                    [
                        'cache' => $settings->get('twig.cache_path'),
                    ]
                );
            } else {
                $view = Twig::create($settings->get('twig.templates_path'), ['debug' => $settings->get('env.debug')]);
                $view->addExtension(new DebugExtension());
            }

            $view->addExtension(new TwigExtension());
            $view->addExtension(new StringExtension());

            $view->getEnvironment()->addGlobal('helper', $helper);
            if (\defined('GAAPSE_VERSION')) {
                $view->getEnvironment()->addGlobal('GaapseVersion', GAAPSE_VERSION);
            }

            if (!empty($settings->get('app.personalization'))) {
                $view->getEnvironment()->addGlobal('personalization', $settings->get('app.personalization'));
            }

            return $view;
        },
        // Odan\Session provides the flash storage implementation.
        'flash'                                      => DI\factory(
            // Use dynamic method call to avoid false positives from the IDE/static analyzer.
            fn (PhpSession $session): FlashInterface => $session->{'getFlash'}()
        ),
        'user'                                       => fn (): null => null,
        'organizations'                              => fn (): null => null,
        'Gaapse\Lib\*'                               => autowire(),
        'Gaapse\Service\*'                           => autowire(),
        AdministratedDomainsProviderInterface::class => get(OrganizationAssociationService::class),
        LogDAO::class                                => autowire()->lazy(),
        OrganizationAssociationService::class        => autowire()->lazy(),
        ResetTokenDAO::class                         => autowire()->lazy(),
        ResetPasswordService::class                  => autowire()->lazy(),
        UserDAO::class                               => autowire()
            ->constructorParameter('currentLoggedInUser', get('user')),
    ]);

    if ('cli' === PHP_SAPI) {
        $containerBuilder->addDefinitions([
            'console'          => fn (): array => ['commands' => [
                ManageOpenLdap::class,
                FlagAndDeactivateInactiveUsers::class,
                UpdatePassword::class,
                DeactivateUser::class,
                DomainsLogs::class,
                RobotLogsPurge::class,
                MinifyAssetsCommand::class,
                PersonalizeAppCommand::class,
                SwaggerGenerateCommand::class,
                SynchronizePastellAccountWithGaapse::class,
            ]],

            Application::class => function (ContainerInterface $container): Application {
                $application = new Application();
                foreach ($container->get('console')['commands'] as $class) {
                    $application->addCommand($container->get($class));
                }

                return $application;
            },
        ]);
    }
};
