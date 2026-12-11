<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Dto;

final readonly class LdapReplicationResult {
    /**
     * @param array<string, LdapWriteResult> $resultsByServer
     */
    public function __construct(private array $resultsByServer) {
    }

    /**
     * @return array<string, LdapWriteResult>
     */
    public function resultsByServer(): array {
        return $this->resultsByServer;
    }

    public function allSucceeded(): bool {
        return !$this->isEmpty() && [] === $this->failedResults();
    }

    public function anySucceeded(): bool {
        return array_any($this->resultsByServer, fn (LdapWriteResult $result): bool => $result->ok);
    }

    public function anyFailed(): bool {
        return [] !== $this->failedResults();
    }

    /**
     * @return array<string, LdapWriteResult>
     */
    public function failedResults(): array {
        $failed = [];
        foreach ($this->resultsByServer as $serverName => $result) {
            if (!$result->ok) {
                $failed[$serverName] = $result;
            }
        }

        return $failed;
    }

    private function isEmpty(): bool {
        return [] === $this->resultsByServer;
    }
}
