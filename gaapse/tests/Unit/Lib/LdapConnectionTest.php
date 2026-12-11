<?php

declare(strict_types=1);

use Gaapse\App\Settings\SettingsInterface;
use Gaapse\Dto\LdapReplicationResult;
use Gaapse\Dto\LdapWriteResult;
use Gaapse\Entity\Exception\GaapseException;
use Gaapse\Lib\LdapConnection;
use Psr\Log\LoggerInterface;
use Tests\Unit\Lib\LdapConnectionProbe;

/**
 * @param array<string, string> $servers
 */
function createLdapConnectionUnderTest(array $servers, LoggerInterface $logger): LdapConnectionProbe {
    $settings = test()->createMock(SettingsInterface::class);
    $settings->method('get')
        ->willReturnCallback(static fn (string $key): mixed => match ($key) {
            'ldap.server'   => 'ldap-entrypoint.test',
            'ldap.port'     => 389,
            'ldap.login'    => 'cn=admin,dc=global,dc=gn',
            'ldap.password' => 'secret',
            'ldap_servers'  => $servers,
            default         => null,
        })
    ;

    return new LdapConnectionProbe($settings, $logger);
}

describe('LdapConnection replication', function (): void {
    test('writeToAllLdapServers records bind failures for every configured server', function (): void {
        $logger = test()->createMock(LoggerInterface::class);
        $ldap   = createLdapConnectionUnderTest(['a' => 'a.example', 'b' => 'b.example'], $logger);

        $results = $ldap->writeToAll(static fn (): bool => true);

        expect($results->resultsByServer()['a']->ok)->toBeFalse()
            ->and($results->resultsByServer()['a']->errno)->toBe(-1)
            ->and($results->resultsByServer()['a']->error)->toBe('bind failed')
            ->and($results->resultsByServer()['b']->ok)->toBeFalse()
        ;
    });

    test('summarizeReplicationResult returns true when all servers succeed', function (): void {
        $logger = test()->createMock(LoggerInterface::class);
        $ldap   = createLdapConnectionUnderTest([], $logger);

        $allSuccess = new LdapReplicationResult([
            'a' => new LdapWriteResult('a', true, 0, ''),
            'b' => new LdapWriteResult('b', true, 0, ''),
        ]);

        expect($ldap->summarize('update_user uid=john', $allSuccess))->toBeTrue();
    });

    test('summarizeReplicationResult logs failures and returns false on partial failure', function (): void {
        $logger = test()->createMock(LoggerInterface::class);
        $logger->expects(test()->once())->method('error');
        $ldap = createLdapConnectionUnderTest([], $logger);

        $partialFail = new LdapReplicationResult([
            'a' => new LdapWriteResult('a', true, 0, ''),
            'b' => new LdapWriteResult('b', false, 50, 'Insufficient access'),
        ]);

        expect($ldap->summarize('delete_user uid=jane', $partialFail))->toBeFalse();
    });
});

describe('LdapConnection search', function (): void {
    test('search throws GaapseException when LDAP connection is not established', function (): void {
        $logger = test()->createMock(LoggerInterface::class);
        $ldap   = createLdapConnectionUnderTest([], $logger);

        expect(fn (): array => $ldap->searchWithoutConnection('dc=global,dc=gn', 'o=*'))
            ->toThrow(GaapseException::class, LdapConnection::LDAP_SEARCH_ERROR)
        ;
    });

    test('noSuchObject (errno 32) is treated as an empty search result', function (): void {
        $logger = test()->createMock(LoggerInterface::class);
        $logger->expects(test()->once())->method('debug');
        $logger->expects(test()->never())->method('error');

        $ldap    = createLdapConnectionUnderTest([], $logger);
        $method  = new ReflectionMethod(LdapConnection::class, 'emptyEntriesIfMissingBase');
        $entries = $method->invoke(
            $ldap,
            32,
            'No such object',
            'ldap.test',
            'ou=users,o=missing,dc=global,dc=gn',
            'uid=alice'
        );

        expect($entries)->toBe(['count' => 0])
            ->and($method->invoke($ldap, 50, 'Insufficient access', 'ldap.test', 'ou=users,o=x,dc=global,dc=gn', 'uid=alice'))->toBeNull()
        ;
    });
});

describe('LdapConnection URI', function (): void {
    test('adds the configured port to a bare host and keeps an existing URI or port', function (): void {
        $ldap = createLdapConnectionUnderTest([], test()->createMock(LoggerInterface::class));

        expect($ldap->exposedLdapUri('ldap.example'))->toBe('ldap://ldap.example:389')
            ->and($ldap->exposedLdapUri('ldap.example:636'))->toBe('ldap://ldap.example:636')
            ->and($ldap->exposedLdapUri('ldaps://ldap.example:636'))->toBe('ldaps://ldap.example:636')
        ;
    });
});
