<?php

/**
 * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */

declare(strict_types=1);

use Gaapse\Utils\CacheUtils;
use Symfony\Component\Cache\Exception\InvalidArgumentException;
use Symfony\Contracts\Cache\ItemInterface;

describe('CacheUtils', function (): void {
    test('normalizeCacheKey returns the candidate unchanged for valid keys', function (string $candidate): void {
        expect(CacheUtils::normalizeCacheKey($candidate))->toBe($candidate);
    })->with([
        'underscores' => 'cache_key_with_good_chars',
        'dashes'      => 'cache-key-with-dash',
        'dots'        => 'cache.key.with.dots',
        'numbers'     => 'cache123',
        'mixed'       => 'cache_key.with-dash',
    ]);

    test('normalizeCacheKey replaces reserved characters with an underscore', function (string $candidate, string $expected): void {
        expect(CacheUtils::normalizeCacheKey($candidate))->toBe($expected);
    })->with(function (): array {
        $cases = [];

        foreach (str_split(ItemInterface::RESERVED_CHARACTERS) as $reservedChar) {
            $label = match ($reservedChar) {
                '{'  => 'left_brace',
                '}'  => 'right_brace',
                '('  => 'left_parenthesis',
                ')'  => 'right_parenthesis',
                '/'  => 'slash',
                '\\' => 'backslash',
                '@'  => 'at',
                ':'  => 'colon',
            };

            $cases[$label] = [
                'foo' . $reservedChar . 'bar',
                'foo_bar',
            ];
        }

        $cases['all_reserved_chars_sequence'] = [
            'foo' . ItemInterface::RESERVED_CHARACTERS . 'bar',
            'foo' . str_repeat('_', \strlen(ItemInterface::RESERVED_CHARACTERS)) . 'bar',
        ];

        return $cases;
    });

    test('normalizeCacheKey throws for invalid keys', function (string $candidate): void {
        expect(fn (): string => CacheUtils::normalizeCacheKey($candidate))->toThrow(InvalidArgumentException::class);
    })->with([
        'empty string' => '',
    ]);
});
