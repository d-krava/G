<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Lib\Cache;

use Symfony\Component\Cache\Adapter\RedisTagAwareAdapter;

/**
 * Redis-backed tag-aware pool; declares {@see AppTagAwareCachePoolInterface} for DI and static analysis.
 */
final class RedisAppCachePool extends RedisTagAwareAdapter implements AppTagAwareCachePoolInterface {
}
