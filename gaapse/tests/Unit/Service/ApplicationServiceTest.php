<?php

declare(strict_types=1);

use Gaapse\Lib\ApplicationDAO;
use Gaapse\Lib\OrganizationDAO;
use Gaapse\Lib\UserDAO;
use Gaapse\Service\ApplicationService;
use Monolog\Logger;

function makeApplicationService(
    ApplicationDAO $applicationDao,
    UserDAO $userDao,
    OrganizationDAO $organizationDao,
): ApplicationService {
    return new ApplicationService($applicationDao, $userDao, $organizationDao, new Logger('test'));
}

describe('ApplicationService', function (): void {
    test('extractUniqueUserReferences normalizes and deduplicates multiline input', function (): void {
        $applicationDao  = new ReflectionClass(ApplicationDAO::class)->newInstanceWithoutConstructor();
        $userDao         = new ReflectionClass(UserDAO::class)->newInstanceWithoutConstructor();
        $organizationDao = test()->createMock(OrganizationDAO::class);
        $service         = makeApplicationService($applicationDao, $userDao, $organizationDao);

        $result = $service->extractUniqueUserReferences(" alice@domain.tld \n\nalice@domain.tld\r\n*@domain.tld ");

        expect($result)->toBe(['alice@domain.tld', '*@domain.tld']);
    });

    test('isWildcardOrganizationReference accepts only strict wildcard format', function (): void {
        $applicationDao  = new ReflectionClass(ApplicationDAO::class)->newInstanceWithoutConstructor();
        $userDao         = new ReflectionClass(UserDAO::class)->newInstanceWithoutConstructor();
        $organizationDao = test()->createMock(OrganizationDAO::class);
        $service         = makeApplicationService($applicationDao, $userDao, $organizationDao);

        expect($service->isWildcardOrganizationReference('*@domain.tld'))->toBeTrue()
            ->and($service->isWildcardOrganizationReference('john@domain.tld'))->toBeFalse()
            ->and($service->isWildcardOrganizationReference('*john@domain.tld'))->toBeFalse()
        ;
    });
});
