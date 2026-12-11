<?php

declare(strict_types=1);

use Fig\Http\Message\StatusCodeInterface;
use Gaapse\App\Settings\SettingsInterface;
use Gaapse\Dto\UserApiRequest;
use Gaapse\Entity\Enum\Action;
use Gaapse\Entity\Enum\Rank;
use Gaapse\Entity\Exception\GaapseException;
use Gaapse\Entity\Exception\UserAlreadyExistsException;
use Gaapse\Entity\Log;
use Gaapse\Entity\User;
use Gaapse\Lib\LogDAO;
use Gaapse\Lib\OrganizationDAO;
use Gaapse\Lib\UserDAO;
use Gaapse\Service\AdministratedDomainsProviderInterface;
use Gaapse\Service\DomainAuthorizationPolicy;
use Gaapse\Service\UserApiService;
use PHPUnit\Framework\MockObject\MockObject;

/**
 * @param list<string> $delegatedOrganizations
 * @param list<string> $knownOrganizations
 *
 * @return array{0: UserApiService, 1: UserDAO&MockObject, 2: OrganizationDAO&MockObject, 3: LogDAO&MockObject, 4: DomainAuthorizationPolicy, 5: SettingsInterface&MockObject, 6: AdministratedDomainsProviderInterface}
 */
function makeUserApiServiceHarness(array $delegatedOrganizations = [], array $knownOrganizations = ['example.fr']): array {
    $userDao         = test()->createMock(UserDAO::class);
    $organizationDao = test()->createMock(OrganizationDAO::class);
    $logDao          = test()->createMock(LogDAO::class);
    $settings        = test()->createMock(SettingsInterface::class);

    $organizationDao->method('getNameOfOrganizations')->willReturn($knownOrganizations);

    $provider = new readonly class($delegatedOrganizations) implements AdministratedDomainsProviderInterface {
        /**
         * @param list<string> $organizations
         */
        public function __construct(private array $organizations) {
        }

        /**
         * @return list<string>
         */
        public function getOrganizationsByAuthorisedAdmin(User $user): array {
            return $this->organizations;
        }
    };

    $policy  = new DomainAuthorizationPolicy($provider);
    $service = new UserApiService($userDao, $organizationDao, $logDao, $policy, $settings);

    return [$service, $userDao, $organizationDao, $logDao, $policy, $settings, $provider];
}

function makeUserApiRequest(
    string $login = 'alice',
    string $organizationName = 'example.fr',
    string $executor = 'admin@example.fr',
    ?string $password = 'Abcdefgh1',
    ?string $firstname = 'Alice',
    ?string $lastname = 'Dupont',
    ?string $email = 'alice@example.fr',
    ?string $rank = 'AGENT',
    ?string $accountType = 'AGENT',
): UserApiRequest {
    $user = [
        'login'            => $login,
        'organizationName' => $organizationName,
    ];

    if (null !== $password) {
        $user['password'] = $password;
    }

    if (null !== $firstname) {
        $user['firstname'] = $firstname;
    }

    if (null !== $lastname) {
        $user['lastname'] = $lastname;
    }

    if (null !== $email) {
        $user['email'] = $email;
    }

    if (null !== $rank) {
        $user['rank'] = $rank;
    }

    if (null !== $accountType) {
        $user['accountType'] = $accountType;
    }

    return UserApiRequest::fromJson(json_encode([
        'user'     => $user,
        'executor' => $executor,
    ], JSON_THROW_ON_ERROR));
}

function makeApiUser(string $login, string $organizationName, Rank $rank, string $firstname = 'Admin', string $lastname = 'User'): User {
    $user = new User($firstname, $lastname, $login, $login . '@' . $organizationName);
    $user->setOrganizationName($organizationName);
    $user->setRank($rank);

    return $user;
}

describe('UserApiRequest', function (): void {
    test('rejects invalid JSON', function (): void {
        expect(fn (): UserApiRequest => UserApiRequest::fromJson('{invalid'))
            ->toThrow(GaapseException::class)
        ;
    });

    test('rejects missing fields', function (): void {
        expect(fn (): UserApiRequest => UserApiRequest::fromJson(json_encode(['user' => ['login' => 'a']], JSON_THROW_ON_ERROR)))
            ->toThrow(GaapseException::class)
        ;
    });
});

describe('UserApiService', function (): void {
    test('addUser creates user, clears cache and logs ADDUSERAPI', function (): void {
        [$service, $userDao, $organizationDao, $logDao] = makeUserApiServiceHarness();

        $executor  = makeApiUser('admin', 'example.fr', Rank::ADMIN);
        $created   = makeApiUser('alice', 'example.fr', Rank::AGENT, 'Alice', 'Dupont');
        $aliceHits = 0;

        $userDao->method('checkPasswordStrengthLength')->willReturn(true);
        $userDao->expects(test()->exactly(3))->method('getUser')
            ->willReturnCallback(static function (string $organizationName, string $login) use ($executor, $created, &$aliceHits): ?User {
                if ('admin' === $login) {
                    return $executor;
                }

                ++$aliceHits;

                // First lookup: existence check (must be absent). Second: post-create log.
                return 1 === $aliceHits ? null : $created;
            })
        ;
        $userDao->expects(test()->once())->method('setUserAccountType');
        $userDao->expects(test()->once())->method('addUser')->willReturn(true);
        $organizationDao->expects(test()->once())->method('deleteOrganizationsCache');
        $logDao->expects(test()->once())
            ->method('addLog')
            ->with(test()->callback(static fn (Log $log): bool => Action::ADDUSERAPI === $log->getAction()))
            ->willReturn(true)
        ;

        $message = $service->addUser(makeUserApiRequest());

        expect($message)->toContain('a bien été créé');
    });

    test('addUser rejects existing user with conflict', function (): void {
        [$service, $userDao] = makeUserApiServiceHarness();

        $executor = makeApiUser('admin', 'example.fr', Rank::ADMIN);
        $existing = makeApiUser('alice', 'example.fr', Rank::AGENT, 'Alice', 'Dupont');

        $userDao->method('checkPasswordStrengthLength')->willReturn(true);
        $userDao->method('getUser')
            ->willReturnCallback(static function (string $organizationName, string $login) use ($executor, $existing): User {
                if ('admin' === $login) {
                    return $executor;
                }

                return $existing;
            })
        ;
        $userDao->expects(test()->never())->method('addUser');

        expect(fn (): string => $service->addUser(makeUserApiRequest()))
            ->toThrow(function (UserAlreadyExistsException $exception): void {
                expect($exception->getCode())->toBe(StatusCodeInterface::STATUS_CONFLICT)
                    ->and($exception->login)->toBe('alice')
                    ->and($exception->organizationName)->toBe('example.fr')
                    ->and($exception->toResultsArray())->toBe([
                        'login'            => 'alice',
                        'organizationName' => 'example.fr',
                    ])
                ;
            })
        ;
    });

    test('addUser rejects weak password', function (): void {
        [$service, $userDao] = makeUserApiServiceHarness();
        $executor            = makeApiUser('admin', 'example.fr', Rank::ADMIN);

        $userDao->method('getUser')->willReturn($executor);
        $userDao->method('checkPasswordStrengthLength')->willReturn(false);
        $userDao->expects(test()->never())->method('addUser');

        expect(fn (): string => $service->addUser(makeUserApiRequest(password: 'weak')))
            ->toThrow(function (GaapseException $gaapseException): void {
                expect($gaapseException->getCode())->toBe(StatusCodeInterface::STATUS_BAD_REQUEST)
                    ->and($gaapseException->getMessage())->toContain('robuste')
                ;
            })
        ;
    });

    test('addUser rejects missing executor before password strength', function (): void {
        [$service, $userDao] = makeUserApiServiceHarness();
        $userDao->method('getUser')->willReturn(null);
        $userDao->expects(test()->never())->method('checkPasswordStrengthLength');

        expect(fn (): string => $service->addUser(makeUserApiRequest(password: 'weak')))
            ->toThrow(function (GaapseException $gaapseException): void {
                expect($gaapseException->getCode())->toBe(StatusCodeInterface::STATUS_NOT_FOUND)
                    ->and($gaapseException->getMessage())->toContain('exécutant')
                ;
            })
        ;
    });

    test('updateUser rejects missing executor before password strength', function (): void {
        [$service, $userDao] = makeUserApiServiceHarness();
        $userDao->method('getUser')->willReturn(null);
        $userDao->expects(test()->never())->method('checkPasswordStrengthLength');

        expect(fn (): string => $service->updateUser(makeUserApiRequest(password: 'weak')))
            ->toThrow(function (GaapseException $gaapseException): void {
                expect($gaapseException->getCode())->toBe(StatusCodeInterface::STATUS_NOT_FOUND)
                    ->and($gaapseException->getMessage())->toContain('exécutant')
                ;
            })
        ;
    });

    test('updatePassword rejects missing executor before password strength', function (): void {
        [$service, $userDao] = makeUserApiServiceHarness();
        $userDao->method('getUser')->willReturn(null);
        $userDao->expects(test()->never())->method('checkPasswordStrengthLength');

        expect(fn (): string => $service->updatePassword(makeUserApiRequest(password: 'weak')))
            ->toThrow(function (GaapseException $gaapseException): void {
                expect($gaapseException->getCode())->toBe(StatusCodeInterface::STATUS_NOT_FOUND)
                    ->and($gaapseException->getMessage())->toContain('exécutant')
                ;
            })
        ;
    });

    test('addUser rejects missing executor', function (): void {
        [$service, $userDao] = makeUserApiServiceHarness();
        $userDao->method('getUser')->willReturn(null);

        expect(fn (): string => $service->addUser(makeUserApiRequest()))
            ->toThrow(function (GaapseException $gaapseException): void {
                expect($gaapseException->getCode())->toBe(StatusCodeInterface::STATUS_NOT_FOUND);
            })
        ;
    });

    test('addUser rejects unauthorized executor', function (): void {
        [$service, $userDao] = makeUserApiServiceHarness();
        $executor            = makeApiUser('agent', 'example.fr', Rank::AGENT, 'Agent', 'User');

        $userDao->method('checkPasswordStrengthLength')->willReturn(true);
        $userDao->method('getUser')->willReturn($executor);

        expect(fn (): string => $service->addUser(makeUserApiRequest(executor: 'agent@example.fr')))
            ->toThrow(function (GaapseException $gaapseException): void {
                expect($gaapseException->getCode())->toBe(StatusCodeInterface::STATUS_FORBIDDEN);
            })
        ;
    });

    test('AGENT cannot create users when policy denies', function (): void {
        [$service, $userDao] = makeUserApiServiceHarness();
        $executor            = makeApiUser('agent', 'example.fr', Rank::AGENT, 'Agent', 'User');

        $userDao->method('checkPasswordStrengthLength')->willReturn(true);
        $userDao->method('getUser')->willReturn($executor);

        expect(fn (): string => $service->addUser(makeUserApiRequest(executor: 'agent@example.fr')))
            ->toThrow(GaapseException::class)
        ;
    });

    test('cannot assign ADMINGN unless executor is ADMINGN', function (): void {
        [$service, $userDao] = makeUserApiServiceHarness();
        $executor            = makeApiUser('admin', 'example.fr', Rank::ADMIN);

        $userDao->method('checkPasswordStrengthLength')->willReturn(true);
        $userDao->method('getUser')
            ->willReturnCallback(static fn (string $organizationName, string $login): ?User => 'admin' === $login ? $executor : null)
        ;

        expect(fn (): string => $service->addUser(makeUserApiRequest(rank: 'ADMINGN')))
            ->toThrow(function (GaapseException $gaapseException): void {
                expect($gaapseException->getCode())->toBe(StatusCodeInterface::STATUS_FORBIDDEN);
            })
        ;
    });

    test('rejects invalid rank', function (): void {
        [$service, $userDao] = makeUserApiServiceHarness();
        $executor            = makeApiUser('admin', 'example.fr', Rank::ADMIN);

        $userDao->method('checkPasswordStrengthLength')->willReturn(true);
        $userDao->method('getUser')
            ->willReturnCallback(static fn (string $organizationName, string $login): ?User => 'admin' === $login ? $executor : null)
        ;

        expect(fn (): string => $service->addUser(makeUserApiRequest(rank: 'NOTAROLE')))
            ->toThrow(function (GaapseException $gaapseException): void {
                expect($gaapseException->getCode())->toBe(StatusCodeInterface::STATUS_BAD_REQUEST)
                    ->and($gaapseException->getMessage())->toContain('ADMINGN')
                    ->and($gaapseException->getMessage())->toContain('AGENT')
                ;
            })
        ;
    });

    test('rejects rank label instead of enum key', function (): void {
        [$service, $userDao] = makeUserApiServiceHarness();
        $executor            = makeApiUser('admin', 'example.fr', Rank::ADMIN);

        $userDao->method('checkPasswordStrengthLength')->willReturn(true);
        $userDao->method('getUser')
            ->willReturnCallback(static fn (string $organizationName, string $login): ?User => 'admin' === $login ? $executor : null)
        ;

        expect(fn (): string => $service->addUser(makeUserApiRequest(rank: 'Utilisateur')))
            ->toThrow(function (GaapseException $gaapseException): void {
                expect($gaapseException->getCode())->toBe(StatusCodeInterface::STATUS_BAD_REQUEST);
            })
        ;
    });

    test('rejects invalid accountType', function (): void {
        [$service, $userDao] = makeUserApiServiceHarness();
        $executor            = makeApiUser('admin', 'example.fr', Rank::ADMIN);

        $userDao->method('checkPasswordStrengthLength')->willReturn(true);
        $userDao->method('getUser')
            ->willReturnCallback(static fn (string $organizationName, string $login): ?User => 'admin' === $login ? $executor : null)
        ;
        $userDao->expects(test()->never())->method('setUserAccountType');

        expect(fn (): string => $service->addUser(makeUserApiRequest(accountType: 'NOTATYPE')))
            ->toThrow(function (GaapseException $gaapseException): void {
                expect($gaapseException->getCode())->toBe(StatusCodeInterface::STATUS_BAD_REQUEST)
                    ->and($gaapseException->getMessage())->toContain('AGENT')
                    ->and($gaapseException->getMessage())->toContain('ELU')
                ;
            })
        ;
    });

    test('rejects accountType label instead of enum key', function (): void {
        [$service, $userDao] = makeUserApiServiceHarness();
        $executor            = makeApiUser('admin', 'example.fr', Rank::ADMIN);

        $userDao->method('checkPasswordStrengthLength')->willReturn(true);
        $userDao->method('getUser')
            ->willReturnCallback(static fn (string $organizationName, string $login): ?User => 'admin' === $login ? $executor : null)
        ;
        $userDao->expects(test()->never())->method('setUserAccountType');

        expect(fn (): string => $service->addUser(makeUserApiRequest(accountType: 'Agent·e')))
            ->toThrow(function (GaapseException $gaapseException): void {
                expect($gaapseException->getCode())->toBe(StatusCodeInterface::STATUS_BAD_REQUEST);
            })
        ;
    });

    test('updateUser returns 404 when target user does not exist', function (): void {
        [$service, $userDao] = makeUserApiServiceHarness();
        $executor            = makeApiUser('admin', 'example.fr', Rank::ADMIN);

        $userDao->method('getUser')
            ->willReturnCallback(static fn (string $organizationName, string $login): ?User => 'admin' === $login ? $executor : null)
        ;

        expect(fn (): string => $service->updateUser(makeUserApiRequest(password: null)))
            ->toThrow(function (GaapseException $gaapseException): void {
                expect($gaapseException->getCode())->toBe(StatusCodeInterface::STATUS_NOT_FOUND);
            })
        ;
    });

    test('updateUser without password does not sync external applications', function (): void {
        [$service, $userDao, $organizationDao, $logDao, , $settings] = makeUserApiServiceHarness();
        $executor                                                    = makeApiUser('admin', 'example.fr', Rank::ADMIN);
        $target                                                      = makeApiUser('alice', 'example.fr', Rank::AGENT, 'Alice', 'Dupont');

        $userDao->method('getUser')->willReturnCallback(static fn (string $organizationName, string $login): User => 'admin' === $login ? $executor : $target);
        $userDao->expects(test()->once())->method('updateUser')->willReturn(true);
        $organizationDao->expects(test()->once())->method('deleteOrganizationsCache');
        $userDao->expects(test()->never())->method('updatePasswordInExternalApplications');
        $settings->expects(test()->never())->method('get');
        $logDao->expects(test()->once())
            ->method('addLog')
            ->with(test()->callback(static fn (Log $log): bool => Action::UPDATEUSERAPI === $log->getAction()))
            ->willReturn(true)
        ;

        $message = $service->updateUser(makeUserApiRequest(password: null));

        expect($message)->toContain('modifiées');
    });

    test('updatePassword syncs external applications in production', function (): void {
        [$service, $userDao, , $logDao, , $settings] = makeUserApiServiceHarness();
        $executor                                    = makeApiUser('admin', 'example.fr', Rank::ADMIN);
        $target                                      = makeApiUser('alice', 'example.fr', Rank::AGENT, 'Alice', 'Dupont');

        $userDao->method('checkPasswordStrengthLength')->willReturn(true);
        $userDao->method('getUser')->willReturnCallback(static fn (string $organizationName, string $login): User => 'admin' === $login ? $executor : $target);
        $userDao->expects(test()->once())->method('updateUser')->willReturn(true);
        $settings->expects(test()->once())->method('get')->with('env.production')->willReturn(true);
        $userDao->expects(test()->once())
            ->method('updatePasswordInExternalApplications')
            ->with('example.fr', 'alice', 'Abcdefgh1')
            ->willReturn([])
        ;
        $logDao->expects(test()->once())
            ->method('addLog')
            ->with(test()->callback(static fn (Log $log): bool => Action::UPDATEPASSWORDAPI === $log->getAction()))
            ->willReturn(true)
        ;

        $message = $service->updatePassword(makeUserApiRequest());

        expect($message)->toContain('mot de passe');
    });

    test('updatePassword does not sync external applications outside production', function (): void {
        [$service, $userDao, , $logDao, , $settings] = makeUserApiServiceHarness();
        $executor                                    = makeApiUser('admin', 'example.fr', Rank::ADMIN);
        $target                                      = makeApiUser('alice', 'example.fr', Rank::AGENT, 'Alice', 'Dupont');

        $userDao->method('checkPasswordStrengthLength')->willReturn(true);
        $userDao->method('getUser')->willReturnCallback(static fn (string $organizationName, string $login): User => 'admin' === $login ? $executor : $target);
        $userDao->expects(test()->once())->method('updateUser')->willReturn(true);
        $settings->expects(test()->once())->method('get')->with('env.production')->willReturn(false);
        $userDao->expects(test()->never())->method('updatePasswordInExternalApplications');
        $logDao->method('addLog')->willReturn(true);

        $service->updatePassword(makeUserApiRequest());
    });
});
