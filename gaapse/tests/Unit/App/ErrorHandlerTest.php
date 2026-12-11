<?php

declare(strict_types=1);

use Gaapse\App\Error\ErrorHandler;
use Gaapse\App\Error\Renderers\HtmlErrorRenderer;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use Slim\Interfaces\CallableResolverInterface;
use Slim\Psr7\Factory\ServerRequestFactory;

describe('ErrorHandler', function (): void {
    test('API requests force application/json even when Accept is */*', function (): void {
        $errorHandler = new ErrorHandler(
            test()->createMock(CallableResolverInterface::class),
            test()->createMock(ResponseFactoryInterface::class),
            test()->createMock(LoggerInterface::class),
        );

        $request = new ServerRequestFactory()->createServerRequest('POST', '/api/v1/collectivite')
            ->withHeader('Accept', '*/*')
        ;

        $method = new ReflectionMethod(ErrorHandler::class, 'determineContentType');

        expect($method->invoke($errorHandler, $request))->toBe('application/json');
    });

    test('non-API requests keep Accept negotiation', function (): void {
        $errorHandler = new ErrorHandler(
            test()->createMock(CallableResolverInterface::class),
            test()->createMock(ResponseFactoryInterface::class),
            test()->createMock(LoggerInterface::class),
        );

        $request = new ServerRequestFactory()->createServerRequest('GET', '/administration')
            ->withHeader('Accept', 'application/json')
        ;

        $method = new ReflectionMethod(ErrorHandler::class, 'determineContentType');

        // application/json is registered by dependencies; without registration parent returns null
        // unless the Accept matches a registered renderer. Register like production bootstrap.
        $errorHandler->registerErrorRenderer('application/json', HtmlErrorRenderer::class);
        $errorHandler->registerErrorRenderer('text/html', HtmlErrorRenderer::class);

        expect($method->invoke($errorHandler, $request))->toBe('application/json');
    });

    test('non-API Accept */* falls back to null so default HTML renderer applies', function (): void {
        $errorHandler = new ErrorHandler(
            test()->createMock(CallableResolverInterface::class),
            test()->createMock(ResponseFactoryInterface::class),
            test()->createMock(LoggerInterface::class),
        );
        $errorHandler->registerErrorRenderer('application/json', HtmlErrorRenderer::class);
        $errorHandler->registerErrorRenderer('text/html', HtmlErrorRenderer::class);

        $request = new ServerRequestFactory()->createServerRequest('GET', '/administration')
            ->withHeader('Accept', '*/*')
        ;

        $method = new ReflectionMethod(ErrorHandler::class, 'determineContentType');

        expect($method->invoke($errorHandler, $request))->toBeNull();
    });
});
