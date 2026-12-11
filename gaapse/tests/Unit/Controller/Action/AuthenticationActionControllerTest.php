<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

use Gaapse\App\Settings\SettingsInterface;
use Gaapse\Controller\Action\AuthenticationActionController;
use Gaapse\Lib\Cache\AppTagAwareCachePoolInterface;
use Gaapse\Lib\LogDAO;
use Gaapse\Lib\UserDAO;
use Gaapse\Service\UserService;
use Jumbojett\OpenIDConnectClient;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use Odan\Session\FlashInterface;
use Odan\Session\MemorySession;
use Odan\Session\SessionInterface;
use Odan\Session\SessionManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Slim\Interfaces\RouteParserInterface;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Response;
use Slim\Views\Twig;

describe('AuthenticationActionController::refreshSso', function (): void {
    test('schedules the next refresh from the token lifetime', function (): void {
        $now     = 1_700_000_000;
        $session = new MemorySession();
        $session->set('exp', $now + 100);

        $oidc = test()->createMock(OpenIDConnectClient::class);
        $oidc->expects(test()->never())->method('authenticate');

        $response = makeRefreshSsoController($session, $oidc)->refreshSso(
            makeRefreshSsoRequest($now),
            new Response(),
        );

        expect($response->getHeaderLine('Refresh'))->toStartWith('80;url=');
    });

    test('keeps a refresh header when the session cannot provide the token expiration', function (): void {
        /** @var SessionInterface&SessionManagerInterface&MockObject $session */
        $session = test()->createMockForIntersectionOfInterfaces([
            SessionInterface::class,
            SessionManagerInterface::class,
        ]);
        $session->method('get')->willThrowException(new Exception('session unavailable'));

        $response = makeRefreshSsoController($session, test()->createMock(OpenIDConnectClient::class))->refreshSso(
            makeRefreshSsoRequest(1_700_000_000),
            new Response(),
        );

        expect($response->getHeaderLine('Refresh'))->toStartWith('60;url=');
    });

    test('logs an OIDC refresh failure without writing the exception into the page', function (): void {
        $now     = 1_700_000_000;
        $session = new MemorySession();
        $session->set('exp', $now + 10);

        $marker = "');alert('MARQUEUR_TEST');//";

        $oidc = test()->createMock(OpenIDConnectClient::class);
        $oidc->method('authenticate')->willThrowException(new Exception($marker));

        [$logger, $log] = makeCapturingLogger();
        $response       = makeRefreshSsoController($session, $oidc, true, $logger)->refreshSso(
            makeRefreshSsoRequest($now),
            new Response(),
        );

        expect((string) $response->getBody())->not->toContain('MARQUEUR_TEST')
            ->and((string) $response->getBody())->not->toContain('console.log')
            ->and($log->hasWarningRecords())->toBeTrue()
            ->and($log->getRecords()[0]->context['exception']->getMessage())->toBe($marker)
        ;
    });
});

describe('AuthenticationActionController::checkSso', function (): void {
    test('logs an OIDC check failure without writing the exception into the page', function (): void {
        $marker = "');alert('MARQUEUR_TEST');//";
        $oidc   = test()->createMock(OpenIDConnectClient::class);
        $oidc->method('authenticate')->willThrowException(new Exception($marker));

        [$logger, $log] = makeCapturingLogger();
        $response       = makeRefreshSsoController(new MemorySession(), $oidc, true, $logger)->checkSso(
            makeRefreshSsoRequest(1_700_000_000),
            new Response(),
        );

        expect((string) $response->getBody())->not->toContain('MARQUEUR_TEST')
            ->and((string) $response->getBody())->not->toContain('console.log')
            ->and($log->hasWarningRecords())->toBeTrue()
            ->and($log->getRecords()[0]->context['exception']->getMessage())->toBe($marker)
        ;
    });
});

function makeRefreshSsoRequest(int $requestTime): ServerRequestInterface {
    return new ServerRequestFactory()->createServerRequest(
        'GET',
        'https://gaapse.example/action/refresh-sso',
        ['REQUEST_TIME' => $requestTime],
    );
}

/**
 * @return array{0: Logger, 1: TestHandler}
 */
function makeCapturingLogger(): array {
    $log    = new TestHandler();
    $logger = new Logger('test', [$log]);

    return [$logger, $log];
}

function makeRefreshSsoController(
    SessionInterface&SessionManagerInterface $session,
    OpenIDConnectClient $oidc,
    bool $debug = false,
    ?Logger $logger = null,
): AuthenticationActionController {
    $flash    = test()->createMock(FlashInterface::class);
    $settings = test()->createMock(SettingsInterface::class);
    $settings->method('get')->willReturnCallback(
        static fn (string $key): mixed => 'env.debug' === $key ? $debug : null
    );

    $entries = [
        SessionInterface::class              => $session,
        FlashInterface::class                => $flash,
        'flash'                              => $flash,
        'view'                               => test()->createMock(Twig::class),
        'user'                               => null,
        AppTagAwareCachePoolInterface::class => test()->createMock(AppTagAwareCachePoolInterface::class),
        LogDAO::class                        => test()->createMock(LogDAO::class),
        SettingsInterface::class             => $settings,
        LoggerInterface::class               => $logger ?? new Logger('test'),
        RouteParserInterface::class          => test()->createMock(RouteParserInterface::class),
        UserDAO::class                       => test()->createMock(UserDAO::class),
        OpenIDConnectClient::class           => $oidc,
        UserService::class                   => test()->createMock(UserService::class),
    ];

    return new AuthenticationActionController(new class($entries) implements ContainerInterface {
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
    });
}
