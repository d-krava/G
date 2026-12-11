<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

use Gaapse\App\Settings\SettingsInterface;
use Gaapse\Controller\Action\UserActionController;
use Gaapse\Entity\Enum\AccountType;
use Gaapse\Entity\Enum\Rank;
use Gaapse\Entity\User;
use Gaapse\Lib\ApplicationDAO;
use Gaapse\Lib\Cache\AppTagAwareCachePoolInterface;
use Gaapse\Lib\LogDAO;
use Gaapse\Lib\OrganizationDAO;
use Gaapse\Lib\OrganizationsAssociationDAO;
use Gaapse\Lib\UserDAO;
use Monolog\Logger;
use Odan\Session\FlashInterface;
use Odan\Session\MemorySession;
use Odan\Session\SessionInterface;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Slim\Interfaces\RouteParserInterface;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Response;
use Slim\Psr7\UploadedFile;
use Slim\Views\Twig;

/**
 * Excel-style export: UTF-8 BOM, CRLF, semicolon, no header row.
 */
function excelStyleUserImportCsv(): string {
    return "\xEF\xBB\xBF"
        . "eloise.test;BÉNOÎT;Éloïse;eloise.test@example.test;BomTest2026x;AGENT;0\r\n"
        . "francois.test;CŒUR;François;francois.test@example.test;BomTest2026x;ELU;0\r\n"
        . "boite.mail;DUPONT;Marie;boite.mail@example.test;BomTest2026x;FONCTIONNEL;1\r\n";
}

/**
 * @param array<string, mixed> $entries
 */
function createUserActionContainer(array $entries): ContainerInterface {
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
 * @param list<array{0: string, 1: string}> $flashes
 *
 * @return array{0: UserActionController, 1: UserDAO&MockObject, 2: OrganizationDAO&MockObject}
 */
function makeMassiveAddController(User $actor, array &$flashes): array {
    $flash = test()->createMock(FlashInterface::class);
    $flash->method('add')->willReturnCallback(
        function (string $type, string $message) use (&$flashes): void {
            $flashes[] = [$type, $message];
        }
    );

    $userDao = test()->getMockBuilder(UserDAO::class)
        ->disableOriginalConstructor()
        ->onlyMethods(['addUser', 'getUser', 'activateMailboxes'])
        ->getMock()
    ;
    $userDao->method('getUser')->willReturnCallback(
        fn (string $organizationName, string $login): User => new User('Imported', 'User', $login, $login . '@example.test')
    );

    $organizationDao = test()->createMock(OrganizationDAO::class);
    $logDao          = test()->createMock(LogDAO::class);
    $logDao->method('addLog')->willReturn(true);

    $entries = [
        SessionInterface::class              => new MemorySession(),
        FlashInterface::class                => $flash,
        'flash'                              => $flash,
        'view'                               => test()->createMock(Twig::class),
        'user'                               => $actor,
        AppTagAwareCachePoolInterface::class => test()->createMock(AppTagAwareCachePoolInterface::class),
        LogDAO::class                        => $logDao,
        SettingsInterface::class             => test()->createMock(SettingsInterface::class),
        LoggerInterface::class               => new Logger('test'),
        RouteParserInterface::class          => test()->createMock(RouteParserInterface::class),
        UserDAO::class                       => $userDao,
        ApplicationDAO::class                => new ReflectionClass(ApplicationDAO::class)->newInstanceWithoutConstructor(),
        OrganizationDAO::class               => $organizationDao,
        OrganizationsAssociationDAO::class   => new ReflectionClass(OrganizationsAssociationDAO::class)->newInstanceWithoutConstructor(),
    ];

    return [new UserActionController(createUserActionContainer($entries)), $userDao, $organizationDao];
}

describe('UserActionController::massiveAdd', function (): void {
    test('imports an Excel UTF-8 BOM file without keeping the BOM on the first login', function (): void {
        $csvPath = tempnam(sys_get_temp_dir(), 'gaapse-bom-csv-');
        expect($csvPath)->toBeString();

        try {
            $csv = excelStyleUserImportCsv();
            file_put_contents($csvPath, $csv);
            expect($csv)->toStartWith("\xEF\xBB\xBF");

            $actor = new User('Ada', 'Admin', 'ada', 'ada@example.test');
            $actor->setRank(Rank::ADMIN);
            $actor->setOrganizationName('example.test');

            /** @var list<array{0: string, 1: string}> $flashes */
            $flashes = [];
            /** @var list<User> $addedUsers */
            $addedUsers = [];
            /** @var list<string>|null $mailboxesToActivate */
            $mailboxesToActivate = null;

            [$controller, $userDao, $organizationDao] = makeMassiveAddController($actor, $flashes);
            $userDao->expects(test()->exactly(3))
                ->method('addUser')
                ->willReturnCallback(function (string $organizationName, User $user) use (&$addedUsers): bool {
                    expect($organizationName)->toBe('example.test');
                    $addedUsers[] = $user;

                    return true;
                })
            ;
            $userDao->expects(test()->once())
                ->method('activateMailboxes')
                ->willReturnCallback(function (string $organizationName, array $logins) use (&$mailboxesToActivate): bool {
                    expect($organizationName)->toBe('example.test');
                    $mailboxesToActivate = $logins;

                    return true;
                })
            ;
            $organizationDao->expects(test()->once())->method('deleteOrganizationsCache');

            $request = new ServerRequestFactory()->createServerRequest('POST', '/action/user/massive/add')
                ->withParsedBody([
                    'current-url'       => '/organization/example.test',
                    'organization-name' => 'example.test',
                ])
                ->withUploadedFiles([
                    'csv-file' => new UploadedFile($csvPath, 'users.csv', 'text/csv', filesize($csvPath) ?: 0),
                ])
            ;

            $response = $controller->massiveAdd($request, new Response());

            expect($response->getStatusCode())->toBe(302)
                ->and($response->getHeaderLine('Location'))->toBe('/organization/example.test')
                ->and($flashes)->toBe([
                    ['success', 'Tous les utilisateurs ont bien &eacute;t&eacute; cr&eacute;&eacute;s'],
                ])
                ->and(array_map(fn (User $user): string => $user->getLogin(), $addedUsers))->toBe([
                    'eloise.test',
                    'francois.test',
                    'boite.mail',
                ])
                ->and($addedUsers[0]->getLogin())->not->toStartWith("\xEF\xBB\xBF")
                ->and($addedUsers[0]->getLastname())->toBe('BÉNOÎT')
                ->and($addedUsers[0]->getFirstname())->toBe('Éloïse')
                ->and($addedUsers[1]->getLastname())->toBe('CŒUR')
                ->and($addedUsers[1]->getFirstname())->toBe('François')
                ->and($addedUsers[0]->getAccountType())->toBe(AccountType::AGENT)
                ->and($addedUsers[1]->getAccountType())->toBe(AccountType::ELU)
                ->and($addedUsers[2]->getAccountType())->toBe(AccountType::FONCTIONNEL)
                ->and($mailboxesToActivate)->toBe(['boite.mail'])
            ;
        } finally {
            if (is_string($csvPath) && is_file($csvPath)) {
                unlink($csvPath);
            }
        }
    });
});
