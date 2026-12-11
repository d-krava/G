<?php

declare(strict_types=1);

use Gaapse\Dto\LdapReplicationResult;
use Gaapse\Dto\LdapWriteResult;

describe('LdapReplicationResult', function (): void {
    test('empty results are handled consistently', function (): void {
        $result = new LdapReplicationResult([]);

        expect($result->allSucceeded())->toBeFalse()
            ->and($result->anySucceeded())->toBeFalse()
            ->and($result->anyFailed())->toBeFalse()
            ->and($result->failedResults())->toBeEmpty()
        ;
    });

    test('all successful writes are detected', function (): void {
        $result = new LdapReplicationResult([
            'ldap-a' => new LdapWriteResult('ldap-a', true, 0, ''),
            'ldap-b' => new LdapWriteResult('ldap-b', true, 0, ''),
        ]);

        expect($result->allSucceeded())->toBeTrue()
            ->and($result->anySucceeded())->toBeTrue()
            ->and($result->anyFailed())->toBeFalse()
            ->and($result->failedResults())->toBeEmpty()
        ;
    });

    test('partial failures are detected and filtered', function (): void {
        $result = new LdapReplicationResult([
            'ldap-a' => new LdapWriteResult('ldap-a', true, 0, ''),
            'ldap-b' => new LdapWriteResult('ldap-b', false, 50, 'Insufficient access'),
        ]);

        expect($result->allSucceeded())->toBeFalse()
            ->and($result->anySucceeded())->toBeTrue()
            ->and($result->anyFailed())->toBeTrue()
            ->and(array_keys($result->failedResults()))->toBe(['ldap-b'])
        ;
    });

    test('all failures are detected', function (): void {
        $result = new LdapReplicationResult([
            'ldap-a' => new LdapWriteResult('ldap-a', false, -1, 'bind failed'),
            'ldap-b' => new LdapWriteResult('ldap-b', false, 32, 'No such object'),
        ]);

        expect($result->allSucceeded())->toBeFalse()
            ->and($result->anySucceeded())->toBeFalse()
            ->and($result->anyFailed())->toBeTrue()
            ->and(array_keys($result->failedResults()))->toBe(['ldap-a', 'ldap-b'])
        ;
    });
});
