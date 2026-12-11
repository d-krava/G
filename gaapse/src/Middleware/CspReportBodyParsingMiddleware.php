<?php

/**
 * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 * @license Apache 2.0
 */

declare(strict_types=1);

namespace Gaapse\Middleware;

use Slim\Middleware\BodyParsingMiddleware;

/**
 * Custom middleware for parsing CSP report bodies.
 *
 * This middleware extends the standard BodyParsingMiddleware and adds
 * support for the 'application/csp-report' content type, treating it as JSON.
 */
class CspReportBodyParsingMiddleware extends BodyParsingMiddleware {
    public function __construct() {
        parent::__construct();

        /**
         * Register the body parsers for the legacy CSP report content types (csp-report unsing report-uri directive)
         * This is used for browsers that do not support the new Reporting API.
         *
         * @see https://developer.mozilla.org/en-US/docs/Web/HTTP/Headers/Content-Security-Policy#report-uri
         *
         * For the new Reporting API using the Reporting-Endpoints and the report-to directive,
         * the content-type is application/reports+json and is already handled by the BodyParsingMiddleware.
         * @see https://developer.mozilla.org/en-US/docs/Web/HTTP/Headers/Reporting-Endpoints
         * @see https://developer.mozilla.org/en-US/docs/Web/HTTP/Headers/Content-Security-Policy#report-to
         */
        $jsonBodyParser = $this->getBodyParser('application/json');
        $this->registerBodyParser('application/csp-report', $jsonBodyParser);
    }
}
