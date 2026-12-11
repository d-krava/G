<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Middleware;

use Gaapse\App\Settings\SettingsInterface;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Interfaces\RouteParserInterface;
use Uri\Rfc3986\Uri;

/**
 * Middleware pour ajouter les headers de sécurité à toutes les réponses.
 *
 * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
class SecurityHeadersMiddleware implements MiddlewareInterface {
    /*
      one year in seconds
      @see https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/Strict-Transport-Security#directives
    */
    private const int DEFAULT_HSTS_MAX_AGE = 31536000;

    private const bool DEFAULT_HSTS_INCLUDE_SUBDOMAINS = true;

    private readonly SettingsInterface $settings;

    private readonly RouteParserInterface $routeParser;

    public function __construct(ContainerInterface $container) {
        $this->settings    = $container->get(SettingsInterface::class);
        $this->routeParser = $container->get(RouteParserInterface::class);
    }

    /**
     * Process the request and add security headers to the response.
     *
     * @param ServerRequestInterface  $request The request instance
     * @param RequestHandlerInterface $handler The request handler instance
     *
     * @return ResponseInterface The response with security headers
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface {
        $response = $handler->handle($request);

        // Base headers (always applied)
        $response = $this->addContentTypeProtection($response);    // X-Content-Type-Options: nosniff
        $response = $this->addClickjackingProtection($response);   // X-Frame-Options: SAMEORIGIN
        $response = $this->addXSSProtection($response);            // X-XSS-Protection: 1; mode=block
        $response = $this->addReferrerProtection($response);       // Referrer-Policy: strict-origin-when-cross-origin

        // Advanced headers - each method manages its own logic
        $response = $this->addCSPHeaders($response);               // Content-Security-Policy[-Report-Only]
        $response = $this->addHSTSHeaders($response, $request);    // Strict-Transport-Security

        return $this->addPermissionsPolicyHeaders($response); // Permissions-Policy
    }

    /**
     * Prevents MIME type sniffing attacks.
     *
     * What it does: Forces browsers to respect the declared Content-Type header
     * What it prevents: Attackers uploading malicious files that browsers might execute
     * Example: An attacker uploads a .jpg file containing JavaScript, browser ignores
     *          the .jpg extension and executes the JavaScript content
     *
     * @param ResponseInterface $response The response instance
     *
     * @see https://developer.mozilla.org/en-US/docs/Web/HTTP/Headers/X-Content-Type-Options
     *
     * @return ResponseInterface The response with X-Content-Type-Options header
     */
    private function addContentTypeProtection(ResponseInterface $response): ResponseInterface {
        return $response->withHeader('X-Content-Type-Options', 'nosniff');
    }

    /**
     * Prevents clickjacking attacks.
     *
     * What it does: Prevents your site from being embedded in iframes on other domains
     * What it prevents: Attackers tricking users into clicking on hidden elements
     * Example: Malicious site embeds your site in a transparent iframe, overlays
     *          fake buttons to steal clicks, credentials, or trigger unwanted actions
     *
     * @param ResponseInterface $response The response instance
     *
     * @see https://developer.mozilla.org/en-US/docs/Web/HTTP/Headers/X-Frame-Options
     *
     * @return ResponseInterface The response with X-Frame-Options header
     */
    private function addClickjackingProtection(ResponseInterface $response): ResponseInterface {
        return $response->withHeader('X-Frame-Options', 'SAMEORIGIN');
    }

    /**
     * Provides additional XSS protection layer.
     *
     * What it does: Enables browser's built-in XSS filtering with blocking mode
     * What it prevents: Reflected XSS attacks that inject malicious scripts
     * Example: URL parameter contains <script>alert('XSS')</script>, browser
     *          detects and blocks the page load to prevent script execution
     *
     * Note: This is legacy protection that works alongside CSP for defense in depth
     *
     * @param ResponseInterface $response The response instance
     *
     * @see https://developer.mozilla.org/en-US/docs/Web/HTTP/Headers/X-XSS-Protection
     *
     * @return ResponseInterface The response with X-XSS-Protection header
     */
    private function addXSSProtection(ResponseInterface $response): ResponseInterface {
        return $response->withHeader('X-XSS-Protection', '1; mode=block');
    }

    /**
     * Controls referrer information leakage.
     *
     * What it does: Limits what referrer information is sent to external sites
     * What it prevents: Sensitive information in URLs being leaked to third parties
     * Example: User clicks link from /admin/users/123, referrer policy prevents
     *          the full URL from being sent to external sites, only sends origin
     *
     * @param ResponseInterface $response The response instance
     *
     * @see https://developer.mozilla.org/en-US/docs/Web/HTTP/Headers/Referrer-Policy
     *
     * @return ResponseInterface The response with Referrer-Policy header
     */
    private function addReferrerProtection(ResponseInterface $response): ResponseInterface {
        return $response->withHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    /**
     * Builds the CSP policy string.
     *
     * @return string The CSP policy string
     */
    private function buildCSPPolicy(): string {
        // Unified CSP policy based on configuration
        $reportUri          = $this->getCSPReportUri();
        $reportToDirective  = 'report-to csp-report-group';
        $reportUriDirective = 'report-uri ' . $reportUri;
        $frameSrcDirective  = 'frame-src ' . $this->buildFrameSrcDirectiveValue();

        return "default-src 'self'; "
            . "script-src 'self' 'unsafe-inline'; "
            . "style-src 'self' 'unsafe-inline'; "
            . "img-src 'self' data: https:; "
            . "font-src 'self' https:; "
            . "connect-src 'self' https:; "
            . "frame-ancestors 'self'; "
            . $frameSrcDirective . '; '
            . "base-uri 'self'; "
            . "form-action 'self'; "
            . "object-src 'none'; "
            . "media-src 'self'; "
            . "worker-src 'self'; "
            . "manifest-src 'self'; "
            . $reportToDirective . '; '
            . $reportUriDirective . '; ';
    }

    /**
     * Build frame-src directive value with optional OIDC provider origin.
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    private function buildFrameSrcDirectiveValue(): string {
        $providerUrl = $this->settings->get('oidc.provider_url');
        if (!is_string($providerUrl) || '' === trim($providerUrl)) {
            return "'self'";
        }

        $uri = Uri::parse(trim($providerUrl));
        if (!$uri instanceof Uri) {
            return "'self'";
        }

        $scheme = $uri->getScheme();
        $host   = $uri->getHost();
        if (null === $scheme || '' === $scheme || null === $host || '' === $host) {
            return "'self'";
        }

        $origin = $scheme . '://' . $host;
        $port   = $uri->getPort();
        if (null !== $port) {
            $origin .= ':' . $port;
        }

        return "'self' " . $origin;
    }

    /**
     * Checks if CSP headers should be added.
     *
     * @return bool true if CSP headers should be added, false otherwise
     */
    private function shouldAddCSP(): bool {
        $cspEnabled = $this->settings->get('security_headers.csp.enabled');

        return is_null($cspEnabled) ? true : (bool) $cspEnabled;
    }

    /**
     * Checks if Permissions-Policy headers should be added.
     *
     * @return bool true if Permissions-Policy headers should be added, false otherwise
     */
    private function shouldAddPermissionsPolicy(): bool {
        $permissionsPolicyEnabled = $this->settings->get('security_headers.permissions_policy.enabled');

        return is_null($permissionsPolicyEnabled) ? true : (bool) $permissionsPolicyEnabled;
    }

    /**
     * Checks if HSTS headers should be added.
     *
     * @return bool true if HSTS headers should be added, false otherwise
     */
    private function shouldAddHSTS(): bool {
        $hstsEnabled = $this->settings->get('security_headers.hsts.enabled');

        return is_null($hstsEnabled) ? false : (bool) $hstsEnabled;
    }

    /**
     * Checks if the current request is using HTTPS.
     *
     * @return bool true if HTTPS is enabled, false otherwise
     */
    private function isHTTPS(ServerRequestInterface $request): bool {
        if ('https' === $request->getUri()->getScheme()) {
            return true;
        }

        return isset($_SERVER['HTTPS']) && 'on' === $_SERVER['HTTPS'];
    }

    /**
     * Gets the CSP mode (enforce or report-only).
     *
     * @return string The CSP mode ('enforce' or 'report-only')
     */
    private function getCSPMode(): string {
        $reportOnly = $this->settings->get('security_headers.csp.report_only');

        // If not configured, default: report-only
        if (is_null($reportOnly)) {
            return 'report-only';
        }

        return $reportOnly ? 'report-only' : 'enforce';
    }

    /**
     * Gets the CSP report URI.
     *
     * @return string The CSP report URI
     */
    private function getCSPReportUri(): string {
        // Always return the report URI since we removed the setting
        return $this->routeParser->urlFor('csp_report') . '?XDEBUG_SESSION=true';
    }

    /**
     * Controls browser permissions and feature access.
     *
     * What it does: Restricts access to sensitive browser APIs and features
     * What it prevents: Unauthorized access to camera, microphone, geolocation, etc.
     * Example: Prevents malicious sites from accessing user's camera without consent
     *
     * @param ResponseInterface $response The response instance
     *
     * @see https://developer.mozilla.org/en-US/docs/Web/HTTP/Headers/Permissions-Policy
     *
     * @return ResponseInterface The response with Permissions-Policy header
     */
    private function addPermissionsPolicyHeaders(ResponseInterface $response): ResponseInterface {
        if (!$this->shouldAddPermissionsPolicy()) {
            return $response;
        }

        $policy = $this->buildPermissionsPolicy();

        return $response->withHeader('Permissions-Policy', $policy);
    }

    /**
     * Builds the appropriate permissions policy.
     *
     * @return string The permissions policy string
     */
    private function buildPermissionsPolicy(): string {
        // Get custom policy from settings or use defaults
        $customPolicy = $this->settings->get('security_headers.permissions_policy.policy');
        if (!is_null($customPolicy)) {
            return $customPolicy;
        }

        // Default policy (same for all environments)
        $defaultPolicy = [
            'geolocation'        => '()',
            'microphone'         => '()',
            'camera'             => '()',
            'payment'            => '()',
            'usb'                => '()',
            'magnetometer'       => '()',
            'gyroscope'          => '()',
            'accelerometer'      => '()',
            'autoplay'           => '()',
            'encrypted-media'    => '()',
            'picture-in-picture' => '()',
            'fullscreen'         => 'self',
        ];

        // Build the policy string
        $policyParts = [];
        foreach ($defaultPolicy as $feature => $value) {
            $policyParts[] = sprintf('%s=%s', $feature, $value);
        }

        return implode(', ', $policyParts);
    }

    /**
     * Adds CSP headers based on environment and configuration.
     *
     * @param ResponseInterface $response The response instance
     *
     * @return ResponseInterface The response with CSP headers
     */
    private function addCSPHeaders(ResponseInterface $response): ResponseInterface {
        if (!$this->shouldAddCSP()) {
            return $response;
        }

        $cspMode   = $this->getCSPMode();
        $cspPolicy = $this->buildCSPPolicy();

        $reportingEndpointsDirective = sprintf('csp-report-group=%s;', $this->getCSPReportUri());

        $response = $response->withHeader('Reporting-Endpoints', $reportingEndpointsDirective);

        $cspHeaderName = 'report-only' === $cspMode ? 'Content-Security-Policy-Report-Only' : 'Content-Security-Policy';

        return $response->withHeader($cspHeaderName, $cspPolicy);
    }

    /**
     * Adds HSTS headers if enabled and HTTPS is available.
     *
     * @param ResponseInterface      $response The response instance
     * @param ServerRequestInterface $request  The request instance
     *
     * @return ResponseInterface The response with HSTS headers
     */
    private function addHSTSHeaders(ResponseInterface $response, ServerRequestInterface $request): ResponseInterface {
        if (!$this->shouldAddHSTS() || !$this->isHTTPS($request)) {
            return $response;
        }

        $hstsMaxAge            = $this->settings->get('security_headers.hsts.max_age') ?? self::DEFAULT_HSTS_MAX_AGE;
        $hstsIncludeSubdomains = $this->settings->get('security_headers.hsts.include_subdomains') ?? self::DEFAULT_HSTS_INCLUDE_SUBDOMAINS;

        $hstsValue = 'max-age=' . $hstsMaxAge;
        if ($hstsIncludeSubdomains) {
            $hstsValue .= '; includeSubDomains';
        }

        return $response->withHeader('Strict-Transport-Security', $hstsValue);
    }
}
