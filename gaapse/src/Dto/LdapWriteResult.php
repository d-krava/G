<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Dto;

final readonly class LdapWriteResult {
    public function __construct(
        public string $serverName,
        public bool $ok,
        public int $errno,
        public string $error,
    ) {
    }
}
