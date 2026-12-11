<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Lib;

use Gaapse\App\Settings\SettingsInterface;
use Gaapse\Lib\Cache\RedisAppCachePool;
use JsonSerializable;
use Predis\Client;

/**
 * Connection class to allow access to Redis database.
 *
 * @package Gaapse\Lib
 *
 * @author  Alexis ZUCHER <a.zucher@girondenumerique.fr>
 */
class RedisConnection implements JsonSerializable {
    protected Client $redis;

    protected Client $redisLdap;

    protected Client $redisReset;

    /**
     * Constructor with the parent constructor for the connection to Redis.
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     */
    public function __construct(private readonly SettingsInterface $settings) {
        // Redis local connection for cache
        $this->redis = new Client([
            'scheme'   => 'tcp',
            'host'     => $settings->get('redis_cache.server'),
            'port'     => $settings->get('redis_cache.port'),
            'database' => $settings->get('redis_cache.base'),
        ]);

        // Redis Ldap connection for last dates connection of users
        $this->redisLdap = new Client([
            'scheme'   => 'tcp',
            'host'     => $settings->get('redis_ldap.server'),
            'port'     => $settings->get('redis_ldap.port'),
            'database' => $settings->get('redis_ldap.base'),
        ]);

        // Redis Reset connection for password reset tokens
        $this->redisReset = new Client([
            'scheme'   => 'tcp',
            'host'     => $settings->get('redis_reset.server'),
            'port'     => $settings->get('redis_reset.port'),
            'database' => $settings->get('redis_reset.base'),
        ]);
    }

    /**
     * Getter for redis connection.
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     */
    public function getRedis(): Client {
        return $this->redis;
    }

    /**
     * Getter for redisLdap connection.
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     */
    public function getRedisLdap(): Client {
        return $this->redisLdap;
    }

    /**
     * Getter for redisReset connection.
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function getRedisReset(): Client {
        return $this->redisReset;
    }

    /**
     * Get a RedisAdapter cache on actual redis connection.
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    public function getCache(?string $namespace = null): RedisAppCachePool {
        $namespace ??= $this->settings->get('app.name') . '_' . $this->settings->get('app.level');

        return new RedisAppCachePool($this->redis, $namespace);
    }

    /**
     * JSON serialization.
     *
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array {
        return get_object_vars($this);
    }
}
