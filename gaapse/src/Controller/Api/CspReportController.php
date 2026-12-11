<?php

/**
 * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 * @license Apache 2.0
 */

declare(strict_types=1);

namespace Gaapse\Controller\Api;

use Gaapse\Dto\CspReportMapper;
use Gaapse\Service\CspReportLogger;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Controller for handling Content Security Policy violation reports.
 *
 * This controller receives and processes CSP violation reports from browsers
 * when Content Security Policy violations occur. It logs violations for
 * security monitoring and analysis.
 *
 * @see https://developer.mozilla.org/en-US/docs/Web/HTTP/Headers/Content-Security-Policy#report-uri
 */
class CspReportController {
    public function __construct(
        private readonly CspReportMapper $cspReportMapper,
        private readonly CspReportLogger $cspReportLogger
    ) {
    }

    /**
     * Handle CSP violation report submission.
     *
     * Receives CSP violation reports from browsers and logs them for
     * security analysis. The report contains details about what was
     * blocked and why.
     *
     * @param ServerRequestInterface $request  The HTTP request containing the CSP report
     * @param ResponseInterface      $response The HTTP response to return
     *
     * @return ResponseInterface HTTP 204 No Content response
     */
    public function __invoke(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        $reportData = $request->getParsedBody();
        $userAgent  = $request->getHeaderLine('User-Agent');
        $reports    = $this->cspReportMapper->fromParsedBody($reportData, $userAgent);

        if ([] === $reports) {
            $this->cspReportLogger->logInvalidPayload($reportData);

            return $response->withStatus(204);
        }

        foreach ($reports as $report) {
            $this->cspReportLogger->logViolation($report);
        }

        // Return 204 No Content as per CSP specification
        return $response->withStatus(204);
    }
}
