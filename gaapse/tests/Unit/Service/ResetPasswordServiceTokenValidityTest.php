<?php

declare(strict_types=1);

use Gaapse\App\Logger\LoggerFactory;
use Gaapse\App\Settings\SettingsInterface;
use Gaapse\Lib\ResetTokenDAO;
use Gaapse\Lib\UserDAO;
use Gaapse\Service\ResetPasswordService;
use Psr\Log\LoggerInterface;
use Slim\Interfaces\RouteParserInterface;

function makeResetPasswordServiceForTokenValidityTest(int $tokenTtl): ResetPasswordService {
    $settings = test()->createMock(SettingsInterface::class);
    $settings->method('get')
        ->willReturnCallback(static fn (string $key): mixed => match ($key) {
            'reset_password.max_requests_per_hour' => 5,
            'reset_password.rate_limit_ttl'        => 3600,
            'reset_password.token_ttl'             => $tokenTtl,
            default                                => null,
        })
    ;

    $loggerFactory = test()->createMock(LoggerFactory::class);
    $loggerFactory->method('createLogger')
        ->willReturn(test()->createMock(LoggerInterface::class))
    ;

    return new ResetPasswordService(
        test()->createMock(ResetTokenDAO::class),
        test()->createMock(UserDAO::class),
        $settings,
        test()->createMock(RouteParserInterface::class),
        $loggerFactory,
    );
}

describe('ResetPasswordService token validity formatting', function (): void {
    test('formats token TTL in French', function (int $tokenTtl, string $expected): void {
        $service = makeResetPasswordServiceForTokenValidityTest($tokenTtl);

        expect($service->getFormattedTokenValidity())->toBe($expected);
    })->with([
        'one minute'                   => [60, '1 minute'],
        'thirty minutes'               => [1800, '30 minutes'],
        'one hour'                     => [3600, '1 heure'],
        'two hours'                    => [7200, '2 heures'],
        'one hour and one minute'      => [3660, '1 heure et 1 minute'],
        'one hour and thirty minutes'  => [5400, '1 heure et 30 minutes'],
        'two hours and thirty minutes' => [9000, '2 heures et 30 minutes'],
    ]);
});
