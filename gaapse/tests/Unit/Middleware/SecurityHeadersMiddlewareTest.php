<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

use Gaapse\App\Settings\SettingsInterface;
use Gaapse\Middleware\SecurityHeadersMiddleware;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Interfaces\RouteParserInterface;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Response;

describe('SecurityHeadersMiddleware frame-src', function (): void {
    test('allows the OIDC issuer origin without its realm path', function (): void {
        $policy = cspPolicyFor('https://idp.example:8443/realms/gaapse');

        expect($policy)->toContain("frame-src 'self' https://idp.example:8443")
            ->and($policy)->not->toContain('/realms/gaapse')
        ;
    });

    test('omits the default HTTPS port from the OIDC origin', function (): void {
        $policy = cspPolicyFor('https://idp.example.fr/realms/gaapse');

        expect($policy)->toContain("frame-src 'self' https://idp.example.fr;")
            ->and($policy)->not->toContain(':443')
            ->and($policy)->not->toContain('/realms/gaapse')
        ;
    });

    test('keeps frame-src on self when the provider URL is missing or malformed', function (string $providerUrl): void {
        $policy = cspPolicyFor($providerUrl);

        expect($policy)->toContain("frame-src 'self';")
            ->and($policy)->not->toContain("frame-src 'self' http")
        ;
    })->with([
        'empty'     => '',
        'malformed' => 'not a url',
    ]);
});

function cspPolicyFor(string $providerUrl): string {
    $settings = [
        'oidc.provider_url'                           => $providerUrl,
        'security_headers.csp.enabled'                => true,
        'security_headers.csp.report_only'            => false,
        'security_headers.hsts.enabled'               => false,
        'security_headers.permissions_policy.enabled' => false,
    ];

    $settingsMock = test()->createMock(SettingsInterface::class);
    $settingsMock->method('get')->willReturnCallback(
        static fn (string $key): mixed => $settings[$key] ?? null
    );

    $routeParser = test()->createMock(RouteParserInterface::class);
    $routeParser->method('urlFor')->willReturn('/csp-report');

    $entries = [
        SettingsInterface::class    => $settingsMock,
        RouteParserInterface::class => $routeParser,
    ];
    $container = new class($entries) implements ContainerInterface {
        /**
         * @param array<string, mixed> $entries
         */
        public function __construct(private array $entries) {
        }

        public function get(string $id): mixed {
            if (!$this->has($id)) {
                throw new RuntimeException('Entry not found in test container: ' . $id);
            }

            return $this->entries[$id];
        }

        public function has(string $id): bool {
            return array_key_exists($id, $this->entries);
        }
    };

    $handler = new class implements RequestHandlerInterface {
        public function handle(ServerRequestInterface $request): ResponseInterface {
            return new Response();
        }
    };

    $response = new SecurityHeadersMiddleware($container)->process(
        new ServerRequestFactory()->createServerRequest('GET', 'https://gaapse.example/'),
        $handler,
    );

    return $response->getHeaderLine('Content-Security-Policy');
}
