<?php

declare(strict_types=1);

use Gaapse\App\Logger\LoggerFactory;
use Gaapse\App\Settings\SettingsInterface;
use Gaapse\Entity\ResetToken;
use Gaapse\Entity\User;
use Gaapse\Lib\ResetTokenDAO;
use Gaapse\Lib\UserDAO;
use Gaapse\Service\ResetPasswordService;
use Psr\Log\LoggerInterface;
use Slim\Interfaces\RouteParserInterface;

function makeResetPasswordServiceForPolicyTest(int $minLength, UserDAO $userDao): ResetPasswordService {
    $settings = test()->createMock(SettingsInterface::class);
    $settings->method('get')
        ->willReturnCallback(static fn (string $key): mixed => match ($key) {
            'password_policy.min_length'           => $minLength,
            'reset_password.max_requests_per_hour' => 5,
            'reset_password.rate_limit_ttl'        => 3600,
            'reset_password.token_ttl'             => 3600,
            default                                => null,
        })
    ;

    $loggerFactory = test()->createMock(LoggerFactory::class);
    $loggerFactory->method('createLogger')
        ->willReturn(test()->createMock(LoggerInterface::class))
    ;

    return new class(test()->createMock(ResetTokenDAO::class), $userDao, $settings, test()->createMock(RouteParserInterface::class), $loggerFactory) extends ResetPasswordService {
        public function validateTokenAndGetUser(string $token): array {
            return [
                'token' => new ResetToken('user@example.org', $token, time(), 'email', 'user@example.org'),
                'user'  => test()->createMock(User::class),
            ];
        }
    };
}

describe('ResetPasswordService password policy', function (): void {
    test('error message includes configured minimum length', function (): void {
        $userDao = test()->createMock(UserDAO::class);
        $userDao->method('checkPasswordStrengthLength')->willReturn(false);

        $service = makeResetPasswordServiceForPolicyTest(12, $userDao);

        $result = $service->validateResetData('valid-token', 'short', 'short');

        expect($result['valid'])->toBeFalse()
            ->and($result['error'])->toContain('12 caract&egrave;res minimum')
        ;
    });

    test('does not return strength error when password is valid', function (): void {
        $userDao = test()->createMock(UserDAO::class);
        $userDao->method('checkPasswordStrengthLength')->willReturn(true);

        $service = makeResetPasswordServiceForPolicyTest(8, $userDao);

        $result = $service->validateResetData('valid-token', 'Abcdefghij', 'Abcdefghij');

        expect($result['valid'])->toBeTrue();
    });
});
