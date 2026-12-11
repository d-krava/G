<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

use Gaapse\Utils\LdapTimestampUtils;

test('LdapTimestampUtils parses Generalized Time UTC to unix timestamp', function (): void {
    $unix = LdapTimestampUtils::parseGeneralizedTimeToUnix('20250803143000Z');

    expect($unix)->toBe(1754231400);
});

test('LdapTimestampUtils returns null for invalid timestamps', function (mixed $input): void {
    expect(LdapTimestampUtils::parseGeneralizedTimeToUnix($input))->toBeNull();
})->with([
    null,
    '',
    'not-a-timestamp',
    '202508031430',
    '20250803143000+0200',
]);
