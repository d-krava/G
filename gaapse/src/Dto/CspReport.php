<?php

/**
 * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 * @license Apache 2.0
 */

declare(strict_types=1);

namespace Gaapse\Dto;

/**
 * Normalized DTO for CSP violation reports (legacy and Reporting API).
 *
 * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
final readonly class CspReport {
    /**
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function __construct(
        public ?string $documentUri,
        public ?string $violatedDirective,
        public ?string $effectiveDirective,
        public ?string $originalPolicy,
        public ?string $disposition,
        public ?string $blockedUri,
        public ?string $sourceFile,
        public int|string|null $lineNumber,
        public int|string|null $columnNumber,
        public int|string|null $statusCode,
        public ?string $scriptSample,
        public ?string $reportType,
        public int|string|null $reportAge,
        public ?string $reportUrl,
        public ?string $reportUserAgent,
        /** @var array<string, mixed> */
        public array $rawBody,
    ) {
    }

    /**
     * Build a DTO from legacy report-uri payload body.
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @param array<string, mixed> $legacyBody
     */
    public static function fromLegacyArray(array $legacyBody): self {
        $violatedDirective = $legacyBody['violated-directive'] ?? null;
        if (!is_string($violatedDirective) || '' === trim($violatedDirective)) {
            $effectiveDirective = self::asNullableString($legacyBody['effective-directive'] ?? null);
            $violatedDirective  = $effectiveDirective;
        } else {
            $effectiveDirective = self::asNullableString($legacyBody['effective-directive'] ?? null);
        }

        return new self(
            documentUri: self::asNullableString($legacyBody['document-uri'] ?? null),
            violatedDirective: is_string($violatedDirective) ? $violatedDirective : null,
            effectiveDirective: $effectiveDirective,
            originalPolicy: self::asNullableString($legacyBody['original-policy'] ?? null),
            disposition: self::asNullableString($legacyBody['disposition'] ?? null),
            blockedUri: self::asNullableString($legacyBody['blocked-uri'] ?? null),
            sourceFile: self::asNullableString($legacyBody['source-file'] ?? null),
            lineNumber: $legacyBody['line-number'] ?? null,
            columnNumber: $legacyBody['column-number'] ?? null,
            statusCode: $legacyBody['status-code'] ?? null,
            scriptSample: self::asNullableString($legacyBody['script-sample'] ?? null),
            reportType: 'csp-report',
            reportAge: null,
            reportUrl: null,
            reportUserAgent: null,
            rawBody: $legacyBody,
        );
    }

    /**
     * Build a DTO from a Reporting API array item.
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @param array<string, mixed> $reportingItem
     */
    public static function fromReportingApiItem(array $reportingItem): ?self {
        $body = $reportingItem['body'] ?? null;
        if (!is_array($body)) {
            return null;
        }

        $violatedDirective = $body['violatedDirective'] ?? null;
        if (!is_string($violatedDirective) || '' === trim($violatedDirective)) {
            $violatedDirective = self::asNullableString($body['effectiveDirective'] ?? null);
        }

        return new self(
            documentUri: self::asNullableString($body['documentURL'] ?? null),
            violatedDirective: is_string($violatedDirective) ? $violatedDirective : null,
            effectiveDirective: self::asNullableString($body['effectiveDirective'] ?? null),
            originalPolicy: self::asNullableString($body['originalPolicy'] ?? null),
            disposition: self::asNullableString($body['disposition'] ?? null),
            blockedUri: self::asNullableString($body['blockedURL'] ?? null),
            sourceFile: self::asNullableString($body['sourceFile'] ?? null),
            lineNumber: $body['lineNumber'] ?? null,
            columnNumber: $body['columnNumber'] ?? null,
            statusCode: $body['statusCode'] ?? null,
            scriptSample: self::asNullableString($body['sample'] ?? null),
            reportType: is_string($reportingItem['type'] ?? null) ? $reportingItem['type'] : null,
            reportAge: $reportingItem['age'] ?? null,
            reportUrl: is_string($reportingItem['url'] ?? null) ? $reportingItem['url'] : null,
            reportUserAgent: is_string($reportingItem['user_agent'] ?? null) ? $reportingItem['user_agent'] : null,
            rawBody: $body,
        );
    }

    /**
     * Serialize report as array for debug logging.
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return array<string, mixed>
     */
    public function toArray(): array {
        return [
            'documentUri'        => $this->documentUri,
            'violatedDirective'  => $this->violatedDirective,
            'effectiveDirective' => $this->effectiveDirective,
            'originalPolicy'     => $this->originalPolicy,
            'disposition'        => $this->disposition,
            'blockedUri'         => $this->blockedUri,
            'sourceFile'         => $this->sourceFile,
            'lineNumber'         => $this->lineNumber,
            'columnNumber'       => $this->columnNumber,
            'statusCode'         => $this->statusCode,
            'scriptSample'       => $this->scriptSample,
            'reportType'         => $this->reportType,
            'reportAge'          => $this->reportAge,
            'reportUrl'          => $this->reportUrl,
            'reportUserAgent'    => $this->reportUserAgent,
            'rawBody'            => $this->rawBody,
        ];
    }

    /**
     * Return a copy with report user agent fallback.
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function withReportUserAgent(?string $reportUserAgent): self {
        if (null !== $this->reportUserAgent && '' !== trim($this->reportUserAgent)) {
            return $this;
        }

        if (null === $reportUserAgent || '' === trim($reportUserAgent)) {
            return $this;
        }

        return new self(
            documentUri: $this->documentUri,
            violatedDirective: $this->violatedDirective,
            effectiveDirective: $this->effectiveDirective,
            originalPolicy: $this->originalPolicy,
            disposition: $this->disposition,
            blockedUri: $this->blockedUri,
            sourceFile: $this->sourceFile,
            lineNumber: $this->lineNumber,
            columnNumber: $this->columnNumber,
            statusCode: $this->statusCode,
            scriptSample: $this->scriptSample,
            reportType: $this->reportType,
            reportAge: $this->reportAge,
            reportUrl: $this->reportUrl,
            reportUserAgent: $reportUserAgent,
            rawBody: $this->rawBody,
        );
    }

    /**
     * Convert mixed value to non-empty string or null.
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    private static function asNullableString(mixed $value): ?string {
        if (!is_string($value) || '' === trim($value)) {
            return null;
        }

        return $value;
    }
}
