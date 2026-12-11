<?php

/**
 * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */

declare(strict_types=1);

use Gaapse\Dto\CspReportMapper;

describe('CspReportMapper', function (): void {
    test('maps legacy csp-report payload and applies request user-agent fallback', function (): void {
        $mapper = new CspReportMapper();

        $payload = [
            'csp-report' => [
                'document-uri'        => 'https://example.org/app',
                'violated-directive'  => 'script-src',
                'effective-directive' => 'script-src',
                'blocked-uri'         => 'inline',
                'source-file'         => 'https://example.org/app/main.js',
                'line-number'         => 42,
                'status-code'         => 200,
                'script-sample'       => 'alert(1)',
            ],
        ];

        $reports = $mapper->fromParsedBody($payload, 'Mozilla/5.0 Legacy UA');

        expect($reports)->toHaveCount(1)
            ->and($reports[0]->reportType)->toBe('csp-report')
            ->and($reports[0]->documentUri)->toBe('https://example.org/app')
            ->and($reports[0]->violatedDirective)->toBe('script-src')
            ->and($reports[0]->blockedUri)->toBe('inline')
            ->and($reports[0]->reportUserAgent)->toBe('Mozilla/5.0 Legacy UA')
        ;
    });

    test('maps reporting api payload and keeps payload user_agent', function (): void {
        $mapper = new CspReportMapper();

        $payload = [[
            'type'       => 'csp-violation',
            'age'        => 12,
            'url'        => 'https://example.org/',
            'user_agent' => 'Mozilla/5.0 Reporting API UA',
            'body'       => [
                'documentURL'        => 'https://example.org/',
                'effectiveDirective' => 'frame-src',
                'blockedURL'         => 'https://third-party.example',
                'sourceFile'         => 'https://example.org/index.html',
                'lineNumber'         => 35,
                'columnNumber'       => 10,
                'statusCode'         => 200,
                'sample'             => '',
            ],
        ]];

        $reports = $mapper->fromParsedBody($payload, 'Mozilla/5.0 Header UA');

        expect($reports)->toHaveCount(1)
            ->and($reports[0]->reportType)->toBe('csp-violation')
            ->and($reports[0]->reportAge)->toBe(12)
            ->and($reports[0]->reportUrl)->toBe('https://example.org/')
            ->and($reports[0]->reportUserAgent)->toBe('Mozilla/5.0 Reporting API UA')
            ->and($reports[0]->blockedUri)->toBe('https://third-party.example')
        ;
    });

    test('returns empty list for invalid or unsupported payloads', function (): void {
        $mapper = new CspReportMapper();

        expect($mapper->fromParsedBody('not-an-array', 'UA'))->toBeEmpty()
            ->and($mapper->fromParsedBody([['type' => 'csp-violation']], 'UA'))->toBeEmpty()
        ;
    });
});
