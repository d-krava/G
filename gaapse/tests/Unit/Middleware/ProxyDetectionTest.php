<?php

declare(strict_types=1);

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use RKA\Middleware\ProxyDetection;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Response;

test('ProxyDetection rewrites request scheme from X-Forwarded-Proto when trusted proxies is empty', function (): void {
    $request = new ServerRequestFactory()->createServerRequest('GET', 'http://gaapse-local.example/')
        ->withHeader('X-Forwarded-Proto', 'https')
        ->withHeader('X-Forwarded-Host', 'gaapse-local.example')
    ;

    $middleware = new ProxyDetection([]);
    $handler    = new class implements RequestHandlerInterface {
        public ?ServerRequestInterface $request = null;

        public function handle(ServerRequestInterface $request): ResponseInterface {
            $this->request = $request;

            return new Response();
        }
    };

    $middleware->process($request, $handler);

    expect($handler->request)->not->toBeNull()
        ->and($handler->request->getUri()->getScheme())->toBe('https')
        ->and($handler->request->getUri()->getHost())->toBe('gaapse-local.example')
    ;
});

test('ProxyDetection ignores X-Forwarded-Proto when request is not from a trusted proxy', function (): void {
    $request = new ServerRequestFactory()->createServerRequest(
        'GET',
        'http://gaapse-local.example/',
        ['REMOTE_ADDR' => '203.0.113.50'],
    )->withHeader('X-Forwarded-Proto', 'https');

    $middleware = new ProxyDetection(['172.18.0.2']);
    $handler    = new class implements RequestHandlerInterface {
        public ?ServerRequestInterface $request = null;

        public function handle(ServerRequestInterface $request): ResponseInterface {
            $this->request = $request;

            return new Response();
        }
    };

    $middleware->process($request, $handler);

    expect($handler->request)->not->toBeNull()
        ->and($handler->request->getUri()->getScheme())->toBe('http')
    ;
});

test('ProxyDetection rewrites request scheme when request comes from a trusted proxy', function (): void {
    $request = new ServerRequestFactory()->createServerRequest(
        'GET',
        'http://gaapse-local.example/',
        ['REMOTE_ADDR' => '172.18.0.2'],
    )->withHeader('X-Forwarded-Proto', 'https');

    $middleware = new ProxyDetection(['172.18.0.2']);
    $handler    = new class implements RequestHandlerInterface {
        public ?ServerRequestInterface $request = null;

        public function handle(ServerRequestInterface $request): ResponseInterface {
            $this->request = $request;

            return new Response();
        }
    };

    $middleware->process($request, $handler);

    expect($handler->request)->not->toBeNull()
        ->and($handler->request->getUri()->getScheme())->toBe('https')
    ;
});
