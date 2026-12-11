<?php

/**
 * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */

declare(strict_types=1);

use Gaapse\Entity\Enum\ActivityStatus;
use Gaapse\Service\UserActivityService;

describe('UserActivityService', function (): void {
    test('getMonthsOfInactivity returns null when lastConnection is null', function (): void {
        $service = new UserActivityService();
        $result  = $service->getMonthsOfInactivity(null);

        expect($result)->toBeNull();
    });

    test('getMonthsOfInactivity returns 0 when lastConnection is same month as now', function (): void {
        $service        = new UserActivityService();
        $now            = new DateTimeImmutable('2025-03-15 12:00');
        $lastConnection = new DateTimeImmutable('2025-03-01 10:00');
        $result         = $service->getMonthsOfInactivity($lastConnection, $now);

        expect($result)->toBe(0);
    });

    test('getMonthsOfInactivity returns correct months for past date with fixed now', function (): void {
        $service        = new UserActivityService();
        $now            = new DateTimeImmutable('2025-03-15 12:00');
        $lastConnection = new DateTimeImmutable('2024-01-10 08:00'); // 14 months before
        $result         = $service->getMonthsOfInactivity($lastConnection, $now);

        expect($result)->toBe(14);
    });

    test('resolveStatus returns NEVER_CONNECTED when lastConnection is null', function (): void {
        $service = new UserActivityService();
        $result  = $service->resolveStatus(null, 3, 12);

        expect($result)->toBe(ActivityStatus::NEVER_CONNECTED);
    });

    test('resolveStatus returns ACTIVE when months below short threshold', function (): void {
        $service        = new UserActivityService();
        $now            = new DateTimeImmutable('2025-03-15 12:00');
        $lastConnection = new DateTimeImmutable('2025-02-01 10:00'); // 1 month before
        $result         = $service->resolveStatus($lastConnection, 3, 12, $now);

        expect($result)->toBe(ActivityStatus::ACTIVE);
    });

    test('resolveStatus returns SHORT_INACTIVITY when months above short but not long threshold', function (): void {
        $service        = new UserActivityService();
        $now            = new DateTimeImmutable('2025-03-15 12:00');
        $lastConnection = new DateTimeImmutable('2024-10-15 10:00'); // 5 months before
        $result         = $service->resolveStatus($lastConnection, 3, 12, $now);

        expect($result)->toBe(ActivityStatus::SHORT_INACTIVITY);
    });

    test('resolveStatus returns LONG_INACTIVITY when months above long threshold', function (): void {
        $service        = new UserActivityService();
        $now            = new DateTimeImmutable('2025-03-15 12:00');
        $lastConnection = new DateTimeImmutable('2024-01-01 10:00'); // 14 months before
        $result         = $service->resolveStatus($lastConnection, 3, 12, $now);

        expect($result)->toBe(ActivityStatus::LONG_INACTIVITY);
    });

    test('resolveStatus at exactly short threshold months returns ACTIVE (strictly greater for SHORT)', function (): void {
        $service        = new UserActivityService();
        $now            = new DateTimeImmutable('2025-03-15 12:00');
        $lastConnection = new DateTimeImmutable('2024-12-15 12:00'); // 3 months before
        $result         = $service->resolveStatus($lastConnection, 3, 12, $now);

        expect($result)->toBe(ActivityStatus::ACTIVE);
    });

    test('resolveStatus at exactly long threshold months returns SHORT_INACTIVITY (strictly greater for LONG)', function (): void {
        $service        = new UserActivityService();
        $now            = new DateTimeImmutable('2025-03-15 12:00');
        $lastConnection = new DateTimeImmutable('2024-03-15 12:00'); // 12 months before
        $result         = $service->resolveStatus($lastConnection, 3, 12, $now);

        expect($result)->toBe(ActivityStatus::SHORT_INACTIVITY);
    });
});
