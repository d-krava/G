<?php

declare(strict_types=1);

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use RKA\Middleware\IpAddress;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Response;

test('IpAddress sets ip_address from X-Forwarded-For when proxy is trusted', function (): void {
    $request = new ServerRequestFactory()->createServerRequest(
        'GET',
        'http://gaapse-local.example/reset-password',
        ['REMOTE_ADDR' => '172.18.0.2'],
    )->withHeader('X-Forwarded-For', '203.0.113.10, 172.18.0.2');

    $middleware = new IpAddress(true, ['172.18.0.2']);
    $handler    = new class implements RequestHandlerInterface {
        public ?ServerRequestInterface $request = null;

        public function handle(ServerRequestInterface $request): ResponseInterface {
            $this->request = $request;

            return new Response();
        }
    };

    $middleware->process($request, $handler);

    expect($handler->request)->not->toBeNull()
        ->and($handler->request->getAttribute('ip_address'))->toBe('203.0.113.10')
    ;
});

test('IpAddress keeps REMOTE_ADDR when proxy headers are not checked', function (): void {
    $request = new ServerRequestFactory()->createServerRequest(
        'GET',
        'http://gaapse-local.example/reset-password',
        ['REMOTE_ADDR' => '172.18.0.2'],
    )->withHeader('X-Forwarded-For', '203.0.113.10');

    $middleware = new IpAddress(false, []);
    $handler    = new class implements RequestHandlerInterface {
        public ?ServerRequestInterface $request = null;

        public function handle(ServerRequestInterface $request): ResponseInterface {
            $this->request = $request;

            return new Response();
        }
    };

    $middleware->process($request, $handler);

    expect($handler->request)->not->toBeNull()
        ->and($handler->request->getAttribute('ip_address'))->toBe('172.18.0.2')
    ;
});

test('IpAddress ignores X-Forwarded-For when request is not from a trusted proxy', function (): void {
    $request = new ServerRequestFactory()->createServerRequest(
        'GET',
        'http://gaapse-local.example/reset-password',
        ['REMOTE_ADDR' => '203.0.113.50'],
    )->withHeader('X-Forwarded-For', '198.51.100.1');

    $middleware = new IpAddress(true, ['172.18.0.2']);
    $handler    = new class implements RequestHandlerInterface {
        public ?ServerRequestInterface $request = null;

        public function handle(ServerRequestInterface $request): ResponseInterface {
            $this->request = $request;

            return new Response();
        }
    };

    $middleware->process($request, $handler);

    expect($handler->request)->not->toBeNull()
        ->and($handler->request->getAttribute('ip_address'))->toBe('203.0.113.50')
    ;
});
