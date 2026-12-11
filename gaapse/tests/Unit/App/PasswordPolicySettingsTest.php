<?php

declare(strict_types=1);

use Gaapse\App\Settings\Settings;

/**
 * Mirrors src/App/bootstrap/settings.php (password_policy.min_length).
 */
function passwordPolicyMinLengthFromEnv(mixed $envValue): int {
    return max(1, (int) ($envValue ?? 8));
}

describe('password_policy settings', function (): void {
    test('PASSWORD_MIN_LENGTH=12 yields min_length 12', function (): void {
        $settings = new Settings([
            'password_policy' => [
                'min_length' => passwordPolicyMinLengthFromEnv('12'),
            ],
        ]);

        expect($settings->get('password_policy.min_length'))->toBe(12);
    });

    test('missing env value defaults to 8', function (): void {
        $settings = new Settings([
            'password_policy' => [
                'min_length' => passwordPolicyMinLengthFromEnv(null),
            ],
        ]);

        expect($settings->get('password_policy.min_length'))->toBe(8);
    });

    test('invalid or zero env value is clamped to at least 1', function (): void {
        expect(passwordPolicyMinLengthFromEnv('0'))->toBe(1)
            ->and(passwordPolicyMinLengthFromEnv('abc'))->toBe(1)
        ;
    });
});
