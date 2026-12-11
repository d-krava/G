<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Dto;

/**
 * Accordion entry in the help center.
 *
 * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
 */
final readonly class HelpCenterItem {
    public function __construct(
        public string $id,
        public string $question,
        public string $answerHtml,
    ) {
    }
}
