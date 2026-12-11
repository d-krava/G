<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Dto;

/**
 * Parsed help-centers Markdown document.
 *
 * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
 */
final readonly class HelpCenter {
    /**
     * @param list<HelpCenterSection> $sections
     */
    public function __construct(
        public string $title,
        public array $sections,
        public string $footerHtml,
        public bool $available,
    ) {
    }
}
