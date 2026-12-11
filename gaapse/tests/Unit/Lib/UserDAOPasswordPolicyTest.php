<?php

declare(strict_types=1);

use Gaapse\App\Settings\SettingsInterface;
use Gaapse\Lib\LdapConnection;
use Gaapse\Lib\UserDAO;

function createUserDaoForPasswordPolicyTest(int $minLength): UserDAO {
    $settings = test()->createMock(SettingsInterface::class);
    $settings->method('get')
        ->willReturnCallback(static fn (string $key): mixed => match ($key) {
            'password_policy.min_length' => $minLength,
            default                      => null,
        })
    ;

    $userDao = new ReflectionClass(UserDAO::class)->newInstanceWithoutConstructor();
    new ReflectionClass(LdapConnection::class)
        ->getProperty('settings')
        ->setValue($userDao, $settings)
    ;

    return $userDao;
}

describe('UserDAO password policy', function (): void {
    test('rejects password shorter than configured min length', function (): void {
        $userDao = createUserDaoForPasswordPolicyTest(12);

        expect($userDao->checkPasswordStrengthLength('Abc123'))->toBeFalse();
    });

    test('accepts password meeting min length and character types', function (): void {
        $userDao = createUserDaoForPasswordPolicyTest(12);

        expect($userDao->checkPasswordStrengthLength('Abcdefghij12'))->toBeTrue();
    });

    test('rejects password long enough but missing required character types', function (): void {
        $userDao = createUserDaoForPasswordPolicyTest(8);

        expect($userDao->checkPasswordStrengthLength('abcdefgh'))->toBeFalse();
    });

    test('uses configured min length instead of hardcoded 8', function (): void {
        $userDao = createUserDaoForPasswordPolicyTest(10);

        expect($userDao->checkPasswordStrengthLength('Abc12345'))->toBeFalse()
            ->and($userDao->checkPasswordStrengthLength('Abcdefgh12'))->toBeTrue()
        ;
    });
});
