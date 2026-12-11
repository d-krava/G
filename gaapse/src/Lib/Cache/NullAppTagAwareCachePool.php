<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Lib\Cache;

use Symfony\Component\Cache\Adapter\NullAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;

/**
 * No-op tag-aware pool for local dev when Symfony cache is disabled in configuration.
 */
final class NullAppTagAwareCachePool extends TagAwareAdapter implements AppTagAwareCachePoolInterface {
    public function __construct() {
        parent::__construct(new NullAdapter());
    }
}
