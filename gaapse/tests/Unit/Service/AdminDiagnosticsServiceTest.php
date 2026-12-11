<?php

declare(strict_types=1);

use Gaapse\App\Settings\Settings;
use Gaapse\Lib\LdapConnection;
use Gaapse\Service\AdminDiagnosticsService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\NullLogger;
use RKA\Middleware\IpAddress;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Response;

test('AdminDiagnosticsService collectProxy collects server, header and resolved IP data', function (): void {
    $request = new ServerRequestFactory()->createServerRequest(
        'GET',
        'http://gaapse-local.example/_admin/diagnostics',
        ['REMOTE_ADDR' => '172.18.0.2', 'HTTPS' => 'on'],
    )
        ->withHeader('X-Forwarded-For', '203.0.113.10')
        ->withHeader('X-Forwarded-Proto', 'https')
        ->withHeader('X-Forwarded-Host', 'gaapse-local.example')
    ;

    $middleware = new IpAddress(true, ['172.18.0.2']);
    $handler    = new class implements RequestHandlerInterface {
        public ?ServerRequestInterface $request = null;

        public function handle(ServerRequestInterface $request): ResponseInterface {
            $this->request = $request;

            return new Response();
        }
    };
    $middleware->process($request, $handler);
    $request = $handler->request;
    expect($request)->not->toBeNull();

    $settings = new Settings([
        'app'  => ['trusted_proxies' => ['172.18.0.2']],
        'ldap' => [
            'server'   => 'ldap.test',
            'port'     => 389,
            'login'    => 'cn=admin',
            'password' => 'secret',
        ],
    ]);

    $service = new AdminDiagnosticsService(new LdapConnection($settings, new NullLogger()));
    $proxy   = $service->collectProxy($request, $settings);
    expect($proxy)->toMatchArray(['remote_addr' => '172.18.0.2', 'resolved_ip' => '203.0.113.10', 'https_server' => 'on'])
        ->and($proxy['headers'])->toMatchArray(['X-Forwarded-For' => '203.0.113.10', 'X-Forwarded-Proto' => 'https'])
        ->and($proxy['trusted_proxies'])->toBe(['172.18.0.2'])
        ->and($proxy['proxy_headers_checked'])->toBeTrue()
    ;
});

test('AdminDiagnosticsService collectRequirements reports PHP version and extensions', function (): void {
    $settings = new Settings([
        'ldap' => [
            'server'   => 'ldap.test',
            'port'     => 389,
            'login'    => 'cn=admin',
            'password' => 'secret',
        ],
    ]);
    $service = new AdminDiagnosticsService(new LdapConnection($settings, new NullLogger()));

    $requirements = $service->collectRequirements();

    expect($requirements['php_version'])->toBe(PHP_VERSION)
        ->and($requirements['extensions'])->not->toBeEmpty()
        ->and($requirements['extensions'][0])->toHaveKeys(['name', 'loaded'])
        ->and($requirements['xdebug'])->toHaveKeys(['loaded', 'active', 'mode', 'settings'])
        ->and($requirements['xdebug']['loaded'])->toBe(extension_loaded('xdebug'))
        ->and($requirements['opcache'])->toHaveKeys(['loaded', 'enabled', 'summary', 'settings', 'runtime'])
        ->and($requirements['opcache']['loaded'])->toBe(extension_loaded('Zend OPcache'))
    ;
    if ($requirements['opcache']['loaded']) {
        expect($requirements['opcache']['settings'])->not->toBeEmpty()
            ->and($requirements['opcache']['settings'][0])->toHaveKeys(['name', 'value'])
        ;
    }
});

test('AdminDiagnosticsService collectLastbindStatus warns when lastbind enabled with multiple LDAP_SERVERS', function (): void {
    $settings = new Settings([
        'ldap'         => [
            'server'             => 'ldap.test',
            'port'               => 389,
            'login'              => 'cn=admin',
            'password'           => 'secret',
            'use_lastbind'       => true,
            'lastbind_attribute' => LdapConnection::DEFAULT_LASTBIND_ATTRIBUTE,
        ],
        'ldap_servers' => [
            'ldap1' => 'ldap1.example.tld',
            'ldap2' => 'ldap2.example.tld',
        ],
    ]);

    $service  = new AdminDiagnosticsService(new LdapConnection($settings, new NullLogger()));
    $lastbind = $service->collectLastbindStatus($settings);

    expect($lastbind['enabled'])->toBeTrue()
        ->and($lastbind)->toMatchArray(['attribute' => LdapConnection::DEFAULT_LASTBIND_ATTRIBUTE, 'ldap_servers_count' => 2])
        ->and($lastbind['multi_server_warning'])->toBeTrue()
    ;
});

test('AdminDiagnosticsService collectLastbindStatus does not warn for single LDAP_SERVERS host', function (): void {
    $settings = new Settings([
        'ldap'         => [
            'server'             => 'ldap.test',
            'port'               => 389,
            'login'              => 'cn=admin',
            'password'           => 'secret',
            'use_lastbind'       => true,
            'lastbind_attribute' => 'pwdLastSuccess',
        ],
        'ldap_servers' => [
            'ldap1' => 'ldap1.example.tld',
        ],
    ]);

    $service  = new AdminDiagnosticsService(new LdapConnection($settings, new NullLogger()));
    $lastbind = $service->collectLastbindStatus($settings);

    expect($lastbind['multi_server_warning'])->toBeFalse()
        ->and($lastbind['attribute'])->toBe('pwdLastSuccess')
    ;
});
