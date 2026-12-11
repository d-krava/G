<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Service;

/**
 * Releases fetched from GitLab, or the reason the request failed.
 *
 * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
 */
final readonly class GitlabReleasesResult {
    /**
     * @param list<array{name: string, tag_name: string, description_html: string, released_at: string}> $releases
     */
    public function __construct(
        public array $releases,
        public ?string $error = null,
    ) {
    }

    public function hasFailed(): bool {
        return null !== $this->error && '' !== $this->error;
    }
}
