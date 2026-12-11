<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Lib;

use Gaapse\Utils\StringUtils;
use Override;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

final class TwigExtension extends AbstractExtension {
    /**
     * Get Twig filters.
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return array<int, TwigFilter> Array of Twig filters
     */
    #[Override]
    public function getFilters(): array {
        return [
            new TwigFilter('base64_encode', 'base64_encode'),
            new TwigFilter('base64_decode', 'base64_decode'),
            new TwigFilter('pluralize', $this->pluralize(...)),
            new TwigFilter('mask_central_chars', $this->maskCentralCharacters(...)),
        ];
    }

    /**
     * Pluralize a string based on count.
     *
     * @param int         $count    The count
     * @param string      $singular Singular form
     * @param string      $plural   Plural form
     * @param string|null $zero     Zero form (optional)
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return string Pluralized string
     */
    public function pluralize(int $count, string $singular, string $plural, ?string $zero = null): string {
        if ($count > 1) {
            return str_replace('{}', (string) $count, $plural);
        }

        if ($count <= 0 && !is_null($zero)) {
            return $zero; // No string replacement required for zero
        }

        return str_replace('{}', (string) $count, $singular);
    }

    /**
     * Mask central characters of a string.
     *
     * @param string $input    The input string
     * @param string $maskChar The mask character
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return string Masked string
     */
    public function maskCentralCharacters(string $input, string $maskChar = '*'): string {
        return StringUtils::maskCentralCharacters($input, $maskChar);
    }
}
