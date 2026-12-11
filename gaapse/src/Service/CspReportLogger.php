<?php

/**
 * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 * @license Apache 2.0
 */

declare(strict_types=1);

namespace Gaapse\Service;

use Gaapse\App\Logger\LoggerFactory;
use Gaapse\App\Settings\SettingsInterface;
use Gaapse\Dto\CspReport;
use Psr\Log\LoggerInterface;

/**
 * Structured logging service for CSP reports.
 *
 * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
final readonly class CspReportLogger {
    private LoggerInterface $logger;

    public function __construct(
        private SettingsInterface $settings,
        LoggerFactory $loggerFactory
    ) {
        $this->logger = $loggerFactory->createJsonLogger('gaapse.csp');
    }

    /**
     * Log malformed or unsupported CSP payloads.
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @param mixed $payload Parsed request body
     */
    public function logInvalidPayload(mixed $payload): void {
        $context = [
            'event'       => 'csp_report_invalid',
            'payloadType' => gettype($payload),
        ];

        if ($this->isDevelopment()) {
            $context['payload'] = $payload;
        }

        $this->logger->warning('Invalid CSP report payload.', $context);
    }

    /**
     * Log a normalized CSP report.
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function logViolation(CspReport $report): void {
        $context = [
            'event'              => 'csp_violation',
            'documentUri'        => $report->documentUri,
            'violatedDirective'  => $report->violatedDirective,
            'effectiveDirective' => $report->effectiveDirective,
            'blockedUri'         => $report->blockedUri,
            'sourceFile'         => $report->sourceFile,
            'lineNumber'         => $report->lineNumber,
            'columnNumber'       => $report->columnNumber,
            'statusCode'         => $report->statusCode,
            'reportType'         => $report->reportType,
            'reportAge'          => $report->reportAge,
            'reportUrl'          => $report->reportUrl,
            'reportUserAgent'    => $report->reportUserAgent,
        ];

        if (null !== $report->scriptSample && '' !== trim($report->scriptSample)) {
            $context['scriptSample'] = substr($report->scriptSample, 0, 200);
        }

        if ($this->isDevelopment()) {
            $context['rawBody'] = $report->rawBody;
        }

        $this->logger->info('CSP violation report received.', $context);
    }

    /**
     * Check if the application is running in development mode.
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    private function isDevelopment(): bool {
        return (bool) ($this->settings->get('env.development') ?? false);
    }
}
