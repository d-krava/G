<?php

declare(strict_types=1);

use Fig\Http\Message\StatusCodeInterface;
use Gaapse\Dto\OrganizationApiRequest;
use Gaapse\Dto\OrganizationCreateResult;
use Gaapse\Entity\Enum\Action;
use Gaapse\Entity\Enum\Rank;
use Gaapse\Entity\Exception\GaapseException;
use Gaapse\Entity\Exception\OrganizationAlreadyExistsException;
use Gaapse\Entity\Log;
use Gaapse\Entity\Organization;
use Gaapse\Entity\User;
use Gaapse\Lib\LogDAO;
use Gaapse\Lib\OrganizationDAO;
use Gaapse\Lib\UserDAO;
use Gaapse\Service\OrganizationService;
use PHPUnit\Framework\MockObject\MockObject;

/**
 * @return array{0: OrganizationService, 1: OrganizationDAO&MockObject, 2: UserDAO&MockObject, 3: LogDAO&MockObject}
 */
function makeOrganizationServiceHarness(): array {
    $organizationDao = test()->createMock(OrganizationDAO::class);
    $userDao         = test()->createMock(UserDAO::class);
    $logDao          = test()->createMock(LogDAO::class);
    $service         = new OrganizationService($organizationDao, $userDao, $logDao);

    return [$service, $organizationDao, $userDao, $logDao];
}

function makeOrganizationApiUser(string $login, string $organizationName, Rank $rank): User {
    $user = new User('Admin', 'User', $login, $login . '@' . $organizationName);
    $user->setOrganizationName($organizationName);
    $user->setRank($rank);

    return $user;
}

function makeOrganizationApiRequest(
    string $name = 'exemple.fr',
    string $siret = '12345678901234',
    string $executor = 'admingn@girondenumerique.fr',
): OrganizationApiRequest {
    return OrganizationApiRequest::fromJson(json_encode([
        'organization' => [
            'name'  => $name,
            'siret' => $siret,
        ],
        'executor'     => $executor,
    ], JSON_THROW_ON_ERROR));
}

describe('OrganizationApiRequest', function (): void {
    test('rejects invalid JSON', function (): void {
        expect(fn (): OrganizationApiRequest => OrganizationApiRequest::fromJson('{invalid'))
            ->toThrow(GaapseException::class)
        ;
    });

    test('rejects missing fields', function (): void {
        expect(fn (): OrganizationApiRequest => OrganizationApiRequest::fromJson(json_encode([
            'organization' => ['name' => 'exemple.fr'],
        ], JSON_THROW_ON_ERROR)))
            ->toThrow(GaapseException::class)
        ;
    });

    test('normalizes name and strips SIRET spaces', function (): void {
        $request = OrganizationApiRequest::fromJson(json_encode([
            'organization' => [
                'name'  => 'Exemple.FR',
                'siret' => '123 456 789 01234',
            ],
            'executor'     => 'Admin@GirondeNumerique.fr',
        ], JSON_THROW_ON_ERROR));

        expect($request->name)->toBe('exemple.fr')
            ->and($request->siret)->toBe('12345678901234')
            ->and($request->executorLogin)->toBe('admin')
            ->and($request->executorOrganizationName)->toBe('girondenumerique.fr')
        ;
    });
});

describe('OrganizationService', function (): void {
    test('create creates organization with SIRET and logs ADDORGANIZATION', function (): void {
        [$service, $organizationDao, , $logDao] = makeOrganizationServiceHarness();
        $executor                               = makeOrganizationApiUser('admingn', 'girondenumerique.fr', Rank::ADMINGN);

        $organizationDao->expects(test()->once())->method('getOrganizationByName')->with('exemple.fr')->willReturn(null);
        $organizationDao->expects(test()->once())->method('addOrganization')->with('exemple.fr')->willReturn(true);
        $organizationDao->expects(test()->once())->method('updateOrganizationSiret')->with('exemple.fr', '12345678901234')->willReturn(true);
        $logDao->expects(test()->once())
            ->method('addLog')
            ->with(test()->callback(static fn (Log $log): bool => Action::ADDORGANIZATION === $log->getAction()))
            ->willReturn(true)
        ;

        $result = $service->create('Exemple.FR', '123 456 789 01234', $executor);

        expect($result->name)->toBe('exemple.fr')
            ->and($result->siret)->toBe('12345678901234')
            ->and($result->fullySynced)->toBeTrue()
            ->and($result->message)->toContain('a bien été créée')
        ;
    });

    test('create rejects invalid SIRET', function (): void {
        [$service, $organizationDao] = makeOrganizationServiceHarness();
        $executor                    = makeOrganizationApiUser('admingn', 'girondenumerique.fr', Rank::ADMINGN);

        $organizationDao->expects(test()->never())->method('addOrganization');

        expect(fn (): OrganizationCreateResult => $service->create('exemple.fr', '123', $executor))
            ->toThrow(function (GaapseException $gaapseException): void {
                expect($gaapseException->getCode())->toBe(StatusCodeInterface::STATUS_BAD_REQUEST)
                    ->and($gaapseException->getMessage())->toContain('SIRET')
                ;
            })
        ;
    });

    test('create rejects invalid domain name', function (): void {
        [$service, $organizationDao] = makeOrganizationServiceHarness();
        $executor                    = makeOrganizationApiUser('admingn', 'girondenumerique.fr', Rank::ADMINGN);

        $organizationDao->expects(test()->never())->method('addOrganization');

        expect(fn (): OrganizationCreateResult => $service->create('Bad Domain!', '12345678901234', $executor))
            ->toThrow(function (GaapseException $gaapseException): void {
                expect($gaapseException->getCode())->toBe(StatusCodeInterface::STATUS_BAD_REQUEST)
                    ->and($gaapseException->getMessage())->toContain('invalide')
                ;
            })
        ;
    });

    test('create throws conflict without overwriting SIRET when organization exists', function (): void {
        [$service, $organizationDao] = makeOrganizationServiceHarness();
        $executor                    = makeOrganizationApiUser('admingn', 'girondenumerique.fr', Rank::ADMINGN);

        $existing = new Organization();
        $existing->setName('exemple.fr');
        $existing->setSiret('98765432109876');

        $organizationDao->expects(test()->once())->method('getOrganizationByName')->willReturn($existing);
        $organizationDao->expects(test()->never())->method('addOrganization');
        $organizationDao->expects(test()->never())->method('updateOrganizationSiret');

        expect(fn (): OrganizationCreateResult => $service->create('exemple.fr', '12345678901234', $executor))
            ->toThrow(function (OrganizationAlreadyExistsException $exception): void {
                expect($exception->getCode())->toBe(StatusCodeInterface::STATUS_CONFLICT)
                    ->and($exception->organizationName)->toBe('exemple.fr')
                    ->and($exception->existingSiret)->toBe('98765432109876')
                    ->and($exception->toResultsArray())->toBe([
                        'name'  => 'exemple.fr',
                        'siret' => '98765432109876',
                    ])
                ;
            })
        ;
    });

    test('createFromApi rejects non-ADMINGN executor', function (): void {
        [$service, $organizationDao, $userDao] = makeOrganizationServiceHarness();
        $executor                              = makeOrganizationApiUser('admin', 'exemple.fr', Rank::ADMIN);

        $userDao->method('getUser')->willReturn($executor);
        $organizationDao->expects(test()->never())->method('addOrganization');

        expect(fn (): OrganizationCreateResult => $service->createFromApi(makeOrganizationApiRequest()))
            ->toThrow(function (GaapseException $gaapseException): void {
                expect($gaapseException->getCode())->toBe(StatusCodeInterface::STATUS_FORBIDDEN);
            })
        ;
    });

    test('createFromApi rejects missing executor', function (): void {
        [$service, $organizationDao, $userDao] = makeOrganizationServiceHarness();

        $userDao->method('getUser')->willReturn(null);
        $organizationDao->expects(test()->never())->method('addOrganization');

        expect(fn (): OrganizationCreateResult => $service->createFromApi(makeOrganizationApiRequest()))
            ->toThrow(function (GaapseException $gaapseException): void {
                expect($gaapseException->getCode())->toBe(StatusCodeInterface::STATUS_NOT_FOUND)
                    ->and($gaapseException->getMessage())->toContain('exécutant')
                ;
            })
        ;
    });

    test('createFromApi creates organization when executor is ADMINGN', function (): void {
        [$service, $organizationDao, $userDao, $logDao] = makeOrganizationServiceHarness();
        $executor                                       = makeOrganizationApiUser('admingn', 'girondenumerique.fr', Rank::ADMINGN);

        $userDao->method('getUser')->willReturn($executor);
        $organizationDao->method('getOrganizationByName')->willReturn(null);
        $organizationDao->method('addOrganization')->willReturn(true);
        $organizationDao->method('updateOrganizationSiret')->willReturn(true);
        $logDao->method('addLog')->willReturn(true);

        $result = $service->createFromApi(makeOrganizationApiRequest());

        expect($result->name)->toBe('exemple.fr')
            ->and($result->siret)->toBe('12345678901234')
            ->and($result->fullySynced)->toBeTrue()
        ;
    });

    test('create reports partial sync warning', function (): void {
        [$service, $organizationDao, , $logDao] = makeOrganizationServiceHarness();
        $executor                               = makeOrganizationApiUser('admingn', 'girondenumerique.fr', Rank::ADMINGN);

        $organizationDao->method('getOrganizationByName')->willReturn(null);
        $organizationDao->method('addOrganization')->willReturn(false);
        $organizationDao->method('updateOrganizationSiret')->willReturn(true);
        $logDao->method('addLog')->willReturn(true);

        $result = $service->create('exemple.fr', '12345678901234', $executor);

        expect($result->fullySynced)->toBeFalse()
            ->and($result->message)->toContain('partielle')
        ;
    });

    test('updateSiret updates existing organization and logs EDITORGANIZATIONSIRET', function (): void {
        [$service, $organizationDao, , $logDao] = makeOrganizationServiceHarness();
        $executor                               = makeOrganizationApiUser('admingn', 'girondenumerique.fr', Rank::ADMINGN);

        $existing = new Organization();
        $existing->setName('exemple.fr');
        $existing->setSiret('11111111111111');

        $organizationDao->expects(test()->once())->method('getOrganizationByName')->with('exemple.fr')->willReturn($existing);
        $organizationDao->expects(test()->once())->method('updateOrganizationSiret')->with('exemple.fr', '12345678901234')->willReturn(true);
        $logDao->expects(test()->once())
            ->method('addLog')
            ->with(test()->callback(static fn (Log $log): bool => Action::EDITORGANIZATIONSIRET === $log->getAction()))
            ->willReturn(true)
        ;

        $result = $service->updateSiret('Exemple.FR', '123 456 789 01234', $executor);

        expect($result->name)->toBe('exemple.fr')
            ->and($result->siret)->toBe('12345678901234')
            ->and($result->fullySynced)->toBeTrue()
            ->and($result->message)->toContain('modifié')
        ;
    });

    test('updateSiret rejects missing organization with 404', function (): void {
        [$service, $organizationDao] = makeOrganizationServiceHarness();
        $executor                    = makeOrganizationApiUser('admingn', 'girondenumerique.fr', Rank::ADMINGN);

        $organizationDao->method('getOrganizationByName')->willReturn(null);
        $organizationDao->expects(test()->never())->method('updateOrganizationSiret');

        expect(fn (): OrganizationCreateResult => $service->updateSiret('inconnu.fr', '12345678901234', $executor))
            ->toThrow(function (GaapseException $gaapseException): void {
                expect($gaapseException->getCode())->toBe(StatusCodeInterface::STATUS_NOT_FOUND)
                    ->and($gaapseException->getMessage())->toContain('introuvable')
                ;
            })
        ;
    });

    test('updateSiret rejects invalid SIRET', function (): void {
        [$service, $organizationDao] = makeOrganizationServiceHarness();
        $executor                    = makeOrganizationApiUser('admingn', 'girondenumerique.fr', Rank::ADMINGN);

        $organizationDao->expects(test()->never())->method('updateOrganizationSiret');

        expect(fn (): OrganizationCreateResult => $service->updateSiret('exemple.fr', '123', $executor))
            ->toThrow(function (GaapseException $gaapseException): void {
                expect($gaapseException->getCode())->toBe(StatusCodeInterface::STATUS_BAD_REQUEST)
                    ->and($gaapseException->getMessage())->toContain('SIRET')
                ;
            })
        ;
    });

    test('fromJsonForSiretPatch uses path name and body siret', function (): void {
        $request = OrganizationApiRequest::fromJsonForSiretPatch(
            json_encode([
                'organization' => ['siret' => '123 456 789 01234'],
                'executor'     => 'admingn@girondenumerique.fr',
            ], JSON_THROW_ON_ERROR),
            'Exemple.FR'
        );

        expect($request->name)->toBe('exemple.fr')
            ->and($request->siret)->toBe('12345678901234')
            ->and($request->executorLogin)->toBe('admingn')
        ;
    });
});
