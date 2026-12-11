<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Lib\Cache;

use Symfony\Component\Cache\Adapter\TagAwareAdapterInterface;
use Symfony\Contracts\Cache\NamespacedPoolInterface;
use Symfony\Contracts\Cache\TagAwareCacheInterface;

/**
 * Symfony cache pool used across the app (Redis or null backend when disabled in settings).
 *
 * Combines tag-aware PSR-6 access, contract {@see TagAwareCacheInterface::get()} with callbacks, and sub-namespaces.
 */
interface AppTagAwareCachePoolInterface extends TagAwareAdapterInterface, NamespacedPoolInterface, TagAwareCacheInterface {
}
