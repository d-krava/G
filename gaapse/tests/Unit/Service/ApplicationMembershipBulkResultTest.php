<?php

declare(strict_types=1);

use Gaapse\Service\ApplicationMembershipBulkResult;

describe('ApplicationMembershipBulkResult', function (): void {
    test('aggregates counters and stores detailed references', function (): void {
        $result = new ApplicationMembershipBulkResult();

        $result->addSuccess('alice@domain.tld');
        $result->addSuccess('bob@domain.tld');
        $result->addSkipped('*@domain.tld', ApplicationMembershipBulkResult::REASON_WILDCARD_ALL_ALREADY_PRESENT);
        $result->addError('john@missing.tld', ApplicationMembershipBulkResult::REASON_UNKNOWN_ORGANIZATION);

        expect($result->getSuccessCount())->toBe(2)
            ->and($result->getSkippedCount())->toBe(1)
            ->and($result->getErrorCount())->toBe(1)
            ->and($result->getAddedReferences())->toBe(['alice@domain.tld', 'bob@domain.tld'])
            ->and($result->getSkippedReferences()[0]['reference'])->toBe('*@domain.tld')
            ->and($result->getErrorReferences()[0]['reference'])->toBe('john@missing.tld')
        ;
    });

    test('stores stop reason for fail-fast behavior', function (): void {
        $result = new ApplicationMembershipBulkResult();
        $result->stop('LDAP indisponible');

        expect($result->isStopped())->toBeTrue()
            ->and($result->getStopReason())->toBe('LDAP indisponible')
        ;
    });

    test('builds a single detailed flash message', function (): void {
        $result = new ApplicationMembershipBulkResult();
        $result->addSuccess('alice@domain.tld');
        $result->addSkipped('bob@domain.tld', ApplicationMembershipBulkResult::REASON_ALREADY_IN_GROUP);
        $result->addError('john@missing.tld', ApplicationMembershipBulkResult::REASON_UNKNOWN_USER_IN_DOMAIN);

        $messages = $result->toFlashMessages();

        expect($messages)->toHaveCount(1)
            ->and($messages[0]['warning'])->toContain('Ajout utilisateurs termin&eacute;')
            ->toContain('<details')
            ->toContain('Ajout&eacute; (1)')
            ->toContain('Ignor&eacute; (1)')
            ->toContain('Erreur (1)')
            ->toContain('alice@domain.tld')
            ->toContain('bob@domain.tld')
            ->toContain('john@missing.tld')
        ;
    });

    test('uses success level when there are only additions', function (): void {
        $result = new ApplicationMembershipBulkResult();
        $result->addSuccess('alice@domain.tld');

        $messages = $result->toFlashMessages();

        expect($messages)->toHaveCount(1)
            ->and($messages[0]['success'])->toContain('Ajout utilisateurs termin&eacute;')
            ->toContain('Ajout&eacute; (1)')
        ;
    });
});
