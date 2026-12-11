<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Lib;

use Gaapse\Entity\ResetToken;
use Predis\Client;
use SensitiveParameter;

/**
 * DAO pour la gestion des tokens de réinitialisation de mot de passe dans Redis.
 *
 * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
class ResetTokenDAO {
    private readonly Client $redis;

    /**
     * Constructor.
     *
     * @param RedisConnection $redisConnection The Redis connection
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function __construct(RedisConnection $redisConnection) {
        $this->redis = $redisConnection->getRedisReset();
    }

    /**
     * Stocke un ResetToken en Redis avec expiration.
     *
     * @param ResetToken $token The reset token
     * @param int        $ttl   Durée de vie en secondes
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function setToken(ResetToken $token, int $ttl): void {
        $key = $this->getTokenKey($token->getToken());
        $this->redis->setex($key, $ttl, json_encode($token->toArray()));
    }

    /**
     * Récupère un ResetToken depuis Redis.
     *
     * @param string $token The token string
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return ResetToken|null The reset token or null if not found
     */
    public function getToken(#[SensitiveParameter] string $token): ?ResetToken {
        $key  = $this->getTokenKey($token);
        $data = $this->redis->get($key);
        if (is_null($data)) {
            return null;
        }

        return ResetToken::fromArray(json_decode($data, true));
    }

    /**
     * Supprime un ResetToken de Redis.
     *
     * @param string $token The token string
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function deleteToken(#[SensitiveParameter] string $token): void {
        $key = $this->getTokenKey($token);
        $this->redis->del([$key]);
    }

    /**
     * Incrémente et retourne le nombre de demandes de reset pour un identifiant (rate limiting).
     *
     * @param string $fullyQualifiedLogin The fully qualified login
     * @param int    $ttl                 Durée de vie du compteur en secondes
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return int The request count
     */
    public function incrementRequestCount(string $fullyQualifiedLogin, int $ttl): int {
        $key   = $this->getRequestCountKey($fullyQualifiedLogin);
        $count = $this->redis->incr($key);
        if (1 === $count) {
            $this->redis->expire($key, $ttl);
        }

        return $count;
    }

    /**
     * Retourne le nombre de demandes de reset pour un identifiant (rate limiting).
     *
     * @param string $fullyQualifiedLogin The fully qualified login
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return int The request count
     */
    public function getRequestCount(string $fullyQualifiedLogin): int {
        $key   = $this->getRequestCountKey($fullyQualifiedLogin);
        $count = $this->redis->get($key);

        return is_null($count) ? 0 : (int) $count;
    }

    /**
     * Génère la clé Redis pour un token.
     *
     * @param string $token The token string
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return string The Redis key
     */
    private function getTokenKey(#[SensitiveParameter] string $token): string {
        return 'reset:' . $token;
    }

    /**
     * Génère la clé Redis pour le compteur de demandes.
     *
     * @param string $fullyQualifiedLogin The fully qualified login
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return string The Redis key
     */
    private function getRequestCountKey(string $fullyQualifiedLogin): string {
        return 'reset:' . $fullyQualifiedLogin . ':count';
    }
}
