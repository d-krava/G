<?php

/**
 * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 * @license Apache 2.0
 */

declare(strict_types=1);

namespace Gaapse\Dto;

/**
 * Map parsed CSP payloads to normalized DTOs.
 *
 * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
final class CspReportMapper {
    /**
     * Convert parsed request body to CSP report DTO list.
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @param mixed $reportData Parsed request body
     *
     * @return CspReport[]
     */
    public function fromParsedBody(mixed $reportData, ?string $userAgent = null): array {
        if (!is_array($reportData)) {
            return [];
        }

        if (isset($reportData['csp-report']) && is_array($reportData['csp-report'])) {
            return [CspReport::fromLegacyArray($reportData['csp-report'])->withReportUserAgent($userAgent)];
        }

        $reports = [];
        foreach ($reportData as $item) {
            if (!is_array($item)) {
                continue;
            }

            $report = CspReport::fromReportingApiItem($item);
            if ($report instanceof CspReport) {
                $reports[] = $report;
            }
        }

        return $reports;
    }
}
