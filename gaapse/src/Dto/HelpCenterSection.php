<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Dto;

/**
 * Help center section (Markdown `##` heading).
 *
 * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
 */
final readonly class HelpCenterSection {
    /**
     * @param list<HelpCenterItem> $items
     */
    public function __construct(
        public string $id,
        public string $title,
        public string $introHtml,
        public array $items,
    ) {
    }
}
