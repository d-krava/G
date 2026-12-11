<?php

declare(strict_types=1);

use Gaapse\App\Settings\SettingsInterface;
use Gaapse\Controller\Action\ApplicationActionController;
use Gaapse\Lib\ApplicationDAO;
use Gaapse\Lib\Cache\AppTagAwareCachePoolInterface;
use Gaapse\Lib\LogDAO;
use Gaapse\Service\ApplicationService;
use Monolog\Logger;
use Odan\Session\FlashInterface;
use Odan\Session\MemorySession;
use Odan\Session\SessionInterface;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Slim\Interfaces\RouteParserInterface;
use Slim\Psr7\Response;
use Slim\Views\Twig;

/**
 * @param array<string, mixed> $entries
 */
function createTestContainer(array $entries): ContainerInterface {
    return new class($entries) implements ContainerInterface {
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
}

/**
 * @return array<string, mixed>
 */
function createBaseControllerContainerEntries(FlashInterface $flash): array {
    return [
        SessionInterface::class              => new MemorySession(),
        FlashInterface::class                => $flash,
        'flash'                              => $flash,
        'view'                               => test()->createMock(Twig::class),
        'user'                               => null,
        AppTagAwareCachePoolInterface::class => test()->createMock(AppTagAwareCachePoolInterface::class),
        LogDAO::class                        => test()->createMock(LogDAO::class),
        SettingsInterface::class             => test()->createMock(SettingsInterface::class),
        LoggerInterface::class               => new Logger('test'),
        RouteParserInterface::class          => test()->createMock(RouteParserInterface::class),
    ];
}

describe('ApplicationActionController::removeSelectedUsersFromApplication', function (): void {
    test('uses oui as explicit local confirmation constant', function (): void {
        $reflection = new ReflectionClass(ApplicationActionController::class);
        expect($reflection->getConstant('ACTION_CONFIRMATION_YES'))->toBe('oui');
    });

    test('rejects action when confirmation is not oui', function (): void {
        $flash = test()->createMock(FlashInterface::class);
        // Mock expectations are asserted by PHPUnit/Pest when the test ends.
        // This validates the warning flash path without reading from a flash bag.
        $flash->expects(test()->once())
            ->method('add')
            ->with('warning', test()->stringContains('confirmation de retrait'))
        ;

        $applicationDao = new ReflectionClass(ApplicationDAO::class)->newInstanceWithoutConstructor();

        $containerEntries   = createBaseControllerContainerEntries($flash);
        $applicationService = new ReflectionClass(ApplicationService::class)->newInstanceWithoutConstructor();
        $controller         = new ApplicationActionController(createTestContainer($containerEntries), $applicationDao, $applicationService);

        $request = test()->createMock(ServerRequestInterface::class);
        $request->method('getParsedBody')->willReturn([
            'current-url'         => '/utilisateurs/application/hub',
            'application-code'    => 'hub',
            'action-confirmation' => 'non',
            'logins'              => ['alice@admin.gn'],
        ]);

        $response = new Response();
        $result   = $controller->removeSelectedUsersFromApplication($request, $response);

        expect($result->getStatusCode())->toBe(302)
            ->and($result->getHeaderLine('Location'))->toBe('/utilisateurs/application/hub')
        ;
    });

    test('accepts uppercase OUI confirmation and reaches confirmed branch', function (): void {
        $flash = test()->createMock(FlashInterface::class);
        // Uppercase "OUI" is accepted (controller lowercases input), so we expect
        // the confirmed-action branch flash message, not the invalid-confirmation warning.
        $flash->expects(test()->once())
            ->method('add')
            ->with('error', test()->stringContains('retrait en masse'))
        ;

        $applicationDao = new ReflectionClass(ApplicationDAO::class)->newInstanceWithoutConstructor();

        $containerEntries   = createBaseControllerContainerEntries($flash);
        $applicationService = new ReflectionClass(ApplicationService::class)->newInstanceWithoutConstructor();
        $controller         = new ApplicationActionController(createTestContainer($containerEntries), $applicationDao, $applicationService);

        $request = test()->createMock(ServerRequestInterface::class);
        $request->method('getParsedBody')->willReturn([
            'current-url'         => '/utilisateurs/application/hub',
            'application-code'    => 'hub',
            'action-confirmation' => 'OUI',
            'logins'              => [],
        ]);

        $response = new Response();
        $result   = $controller->removeSelectedUsersFromApplication($request, $response);

        expect($result->getStatusCode())->toBe(302)
            ->and($result->getHeaderLine('Location'))->toBe('/utilisateurs/application/hub')
        ;
    });
});
