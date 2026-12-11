<?php

declare(strict_types=1);

namespace Gaapse\App\Error;

use Gaapse\App\Error\Renderers\HtmlErrorRenderer;
use Gaapse\App\Helper;
use Gaapse\Entity\Exception\GaapseException;
use Override;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Slim\Handlers\ErrorHandler as SlimErrorHandler;
use Slim\Interfaces\CallableResolverInterface;

class ErrorHandler extends SlimErrorHandler {
    public function __construct(CallableResolverInterface $callableResolver, ResponseFactoryInterface $responseFactory, LoggerInterface $logger) {
        parent::__construct($callableResolver, $responseFactory, $logger);
        // Wildcard Accept headers do not match registered renderers and would otherwise fall
        // back to Slim's built-in HTML page. Prefer our Twig HTML renderer for non-API routes.
        $this->setDefaultErrorRenderer('text/html', HtmlErrorRenderer::class);
    }

    #[Override]
    protected function determineStatusCode(): int {
        if ($this->exception instanceof GaapseException) {
            return $this->exception->getCode();
        }

        return parent::determineStatusCode();
    }

    /**
     * API routes always return JSON errors, regardless of the Accept header.
     * Swagger UI typically sends a wildcard Accept, which would otherwise fall back to HTML.
     */
    #[Override]
    protected function determineContentType(ServerRequestInterface $request): ?string {
        if (Helper::isApiRequest($request)) {
            return 'application/json';
        }

        return parent::determineContentType($request);
    }
}
