<?php

declare(strict_types=1);

namespace Gaapse\Utils;

use Gaapse\App\Helper;
use Psr\Log\LoggerInterface;
use Symfony\Component\Cache\CacheItem;
use Symfony\Component\Cache\Exception\InvalidArgumentException;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * Cache utilities.
 *
 * @package Gaapse\Utils
 */
final class CacheUtils {
    private const string RESERVED_CHAR_REPLACEMENT = '_';

    /**
     * Normalizes a cache key candidate so it can be validated by Symfony CacheItem.
     *
     * It returns the candidate as-is when it already matches Symfony validation rules.
     * Otherwise, reserved characters are replaced by a single safe character.
     *
     * @param string $cacheKeyCandidate Cache key candidate to normalize
     *
     * @return string Normalized cache key
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public static function normalizeCacheKey(string $cacheKeyCandidate): string {
        try {
            return CacheItem::validateKey($cacheKeyCandidate);
        } catch (InvalidArgumentException) {
            // Intentionally normalize and re-validate; reserved characters are the main cause.
        }

        // Use the fast string-to-string form of strtr (no array allocation).
        $normalized = strtr(
            $cacheKeyCandidate,
            ItemInterface::RESERVED_CHARACTERS,
            str_repeat(self::RESERVED_CHAR_REPLACEMENT, \strlen(ItemInterface::RESERVED_CHARACTERS))
        );

        if (Helper::hasContainer()) {
            Helper::service(LoggerInterface::class)->info('Normalized cache key: ' . $normalized);
        }

        // Re-validate to ensure the normalized key now complies (e.g. still non-empty).
        return CacheItem::validateKey($normalized);
    }
}
