<?php

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

declare(strict_types=1);

use Gaapse\App\Settings\SettingsInterface;
use Gaapse\Middleware\EntryMiddleware;
use Gaapse\Middleware\MaintenanceModeMiddleware;
use Gaapse\Middleware\SecurityHeadersMiddleware;
use RKA\Middleware\IpAddress;
use RKA\Middleware\ProxyDetection;
use Slim\App;
use Slim\Views\TwigMiddleware;

return function (App $app): void {
    $app->add(MaintenanceModeMiddleware::class);

    $app->add(EntryMiddleware::class);
    // Add Routing Middleware
    // @see https://discourse.slimframework.com/t/about-addroutingmiddleware-routing-middleware-slim-4/3957/4
    $app->addRoutingMiddleware();

    $app->add(TwigMiddleware::createFromContainer($app));
    // SecurityHeadersMiddleware last (executes first)
    $app->add(SecurityHeadersMiddleware::class);

    $trustedProxies = $app->getContainer()->get(SettingsInterface::class)->get('app.trusted_proxies');

    $checkProxyHeaders = !empty($trustedProxies);
    $app->add(new IpAddress($checkProxyHeaders, $trustedProxies));
    $app->add(new ProxyDetection($trustedProxies));
};
