<?php

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

declare(strict_types=1);

use Gaapse\App\Error\ErrorHandler;
use Gaapse\App\Settings\SettingsInterface;
use Psr\Log\LoggerInterface;
use Slim\App;

// Application version, update before release
define('GAAPSE_VERSION', '1.0.3');

// Bootstrapping settings and main container dependencies definitions
$container = require_once dirname(__DIR__, 1) . '/src/App/bootstrap/bootstrap.php';

// Get the App (automatically created from container (see dependencies factory definition))
$app = $container->get(App::class);

// Register middleware
$middleware = require_once dirname(__DIR__, 1) . '/src/App/bootstrap/middleware.php';
$middleware($app);

// Register routes
$routes = require_once dirname(__DIR__, 1) . '/src/App/bootstrap/routes.php';
$routes($app);

// Add Error Middleware
$settings = $container->get(SettingsInterface::class);
$logger   = $container->get(LoggerInterface::class);

$errorMiddleware = $app->addErrorMiddleware(
    displayErrorDetails: $settings->get('env.development'),
    logErrors: $settings->get('env.logging'),
    logErrorDetails: $settings->get('env.debug'),
    logger: $logger
);

$errorMiddleware->setDefaultErrorHandler($container->get(ErrorHandler::class));

$app->run();
