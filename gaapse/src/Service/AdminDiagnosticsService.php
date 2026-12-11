<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Service;

use Gaapse\App\Settings\SettingsInterface;
use Gaapse\Lib\LdapConnection;
use Predis\Client;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

/**
 * ADMINGN diagnostics: runtime requirements, service connectivity, reverse-proxy / client IP.
 */
final readonly class AdminDiagnosticsService {
    private const string MIN_PHP_VERSION = '8.3.0';

    private const array REQUIRED_EXTENSIONS = [
        'curl',
        'dom',
        'intl',
        'json',
        'ldap',
        'mbstring',
        'openssl',
        'tokenizer',
        'xml',
    ];

    private const array XDEBUG_INI_KEYS = [
        'xdebug.mode',
        'xdebug.start_with_request',
        'xdebug.client_host',
        'xdebug.client_port',
        'xdebug.discover_client_host',
    ];

    private const array OPCACHE_INI_KEYS = [
        'opcache.enable',
        'opcache.enable_cli',
        'opcache.memory_consumption',
        'opcache.interned_strings_buffer',
        'opcache.max_accelerated_files',
        'opcache.validate_timestamps',
        'opcache.revalidate_freq',
        'opcache.jit',
        'opcache.jit_buffer_size',
    ];

    private const array PROXY_HEADERS = [
        'Forwarded',
        'X-Forwarded-For',
        'X-Forwarded',
        'X-Forwarded-Proto',
        'X-Forwarded-Host',
        'X-Forwarded-Port',
        'X-Real-IP',
        'X-Cluster-Client-Ip',
        'Client-Ip',
    ];

    public function __construct(
        private LdapConnection $ldapConnection,
    ) {
    }

    /**
     * @return array{
     *     php_version: string,
     *     php_version_ok: bool,
     *     min_php_version: string,
     *     extensions: array<int, array{name: string, loaded: bool}>,
     *     xdebug: array{
     *         loaded: bool,
     *         active: bool,
     *         mode: string,
     *         settings: array<int, array{name: string, value: string}>
     *     },
     *     opcache: array{
     *         loaded: bool,
     *         enabled: bool,
     *         summary: ?string,
     *         settings: array<int, array{name: string, value: string}>,
     *         runtime: array<int, array{label: string, value: string}>
     *     }
     * }
     */
    public function collectRequirements(): array {
        $extensions = [];
        foreach (self::REQUIRED_EXTENSIONS as $name) {
            $extensions[] = [
                'name'   => $name,
                'loaded' => extension_loaded($name),
            ];
        }

        return [
            'php_version'     => PHP_VERSION,
            'php_version_ok'  => version_compare(PHP_VERSION, self::MIN_PHP_VERSION, '>='),
            'min_php_version' => self::MIN_PHP_VERSION,
            'extensions'      => $extensions,
            'xdebug'          => $this->collectXdebug(),
            'opcache'         => $this->collectOpcache(),
        ];
    }

    /**
     * @return array{
     *     redis: array<int, array{label: string, endpoint: string, ok: bool, message: string}>,
     *     ldap: array<int, array{label: string, host: string, ok: bool, message: string}>
     * }
     */
    public function collectConnections(SettingsInterface $settings): array {
        return [
            'redis'    => [
                $this->testRedis(
                    'Symfony cache (REDIS_*)',
                    (string) $settings->get('redis_cache.server'),
                    (int) $settings->get('redis_cache.port'),
                    (int) $settings->get('redis_cache.base'),
                ),
                $this->testRedis(
                    'LDAP operational data (LDAP_REDIS_*)',
                    (string) $settings->get('redis_ldap.server'),
                    (int) $settings->get('redis_ldap.port'),
                    (int) $settings->get('redis_ldap.base'),
                ),
                $this->testRedis(
                    'Password reset (REDIS_RESET_*)',
                    (string) $settings->get('redis_reset.server'),
                    (int) $settings->get('redis_reset.port'),
                    (int) $settings->get('redis_reset.base'),
                ),
            ],
            'ldap'     => $this->testLdapServers($settings),
            'lastbind' => $this->collectLastbindStatus($settings),
        ];
    }

    /**
     * @return array{
     *     remote_addr: ?string,
     *     https_server: ?string,
     *     resolved_ip: ?string,
     *     request_scheme: string,
     *     request_host: string,
     *     headers: array<string, string>,
     *     trusted_proxies: array<int, string>,
     *     proxy_headers_checked: bool
     * }
     */
    public function collectProxy(ServerRequestInterface $request, SettingsInterface $settings): array {
        $serverParams   = $request->getServerParams();
        $trustedProxies = $settings->get('app.trusted_proxies');
        if (!is_array($trustedProxies)) {
            $trustedProxies = [];
        }

        $headers = [];
        foreach (self::PROXY_HEADERS as $name) {
            if ($request->hasHeader($name)) {
                $headers[$name] = $request->getHeaderLine($name);
            }
        }

        $resolvedIp = $request->getAttribute('ip_address');

        return [
            'remote_addr'           => isset($serverParams['REMOTE_ADDR']) ? (string) $serverParams['REMOTE_ADDR'] : null,
            'https_server'          => isset($serverParams['HTTPS']) ? (string) $serverParams['HTTPS'] : null,
            'resolved_ip'           => is_string($resolvedIp) && '' !== $resolvedIp ? $resolvedIp : null,
            'request_scheme'        => $request->getUri()->getScheme(),
            'request_host'          => $request->getUri()->getHost(),
            'headers'               => $headers,
            'trusted_proxies'       => $trustedProxies,
            'proxy_headers_checked' => [] !== $trustedProxies,
        ];
    }

    /**
     * @return array{
     *     loaded: bool,
     *     active: bool,
     *     mode: string,
     *     settings: array<int, array{name: string, value: string}>
     * }
     */
    private function collectXdebug(): array {
        $loaded = extension_loaded('xdebug');
        $mode   = $loaded ? (string) ini_get('xdebug.mode') : '';
        $active = $loaded && '' !== $mode && 'off' !== strtolower($mode);

        $settings = [];
        if ($loaded) {
            foreach (self::XDEBUG_INI_KEYS as $key) {
                $settings[] = [
                    'name'  => $key,
                    'value' => $this->formatIniValue(ini_get($key)),
                ];
            }
        }

        return [
            'loaded'   => $loaded,
            'active'   => $active,
            'mode'     => $mode,
            'settings' => $settings,
        ];
    }

    /**
     * @return array{
     *     loaded: bool,
     *     enabled: bool,
     *     summary: ?string,
     *     settings: array<int, array{name: string, value: string}>,
     *     runtime: array<int, array{label: string, value: string}>
     * }
     */
    private function collectOpcache(): array {
        $loaded   = extension_loaded('Zend OPcache');
        $settings = [];
        $runtime  = [];
        $summary  = null;
        $enabled  = false;

        if ($loaded) {
            foreach (self::OPCACHE_INI_KEYS as $key) {
                $settings[] = [
                    'name'  => $key,
                    'value' => $this->formatIniValue(ini_get($key)),
                ];
            }

            if (function_exists('opcache_get_status')) {
                $status = opcache_get_status(false);
                if (is_array($status)) {
                    $enabled = (bool) ($status['opcache_enabled'] ?? false);
                    $runtime = $this->collectOpcacheRuntime($status, $summary);
                }
            }

            if (!$enabled) {
                $enabled = (bool) ini_get('opcache.enable');
            }
        }

        return [
            'loaded'   => $loaded,
            'enabled'  => $enabled,
            'summary'  => $summary,
            'settings' => $settings,
            'runtime'  => $runtime,
        ];
    }

    /**
     * @param array<string, mixed> $status
     *
     * @return array<int, array{label: string, value: string}>
     */
    private function collectOpcacheRuntime(array $status, ?string &$summary): array {
        $details = [];
        $stats   = $status['opcache_statistics'] ?? null;
        $memory  = $status['memory_usage'] ?? null;

        if (is_array($stats)) {
            $details[] = [
                'label' => 'Scripts en cache',
                'value' => (string) ($stats['num_cached_scripts'] ?? 0),
            ];

            $hits      = (int) ($stats['hits'] ?? 0);
            $misses    = (int) ($stats['misses'] ?? 0);
            $total     = $hits + $misses;
            $hitRate   = $total > 0 ? sprintf('%.1f%%', 100 * $hits / $total) : '—';
            $details[] = [
                'label' => 'Taux de succès',
                'value' => $hitRate,
            ];
            $details[] = [
                'label' => 'Cache plein',
                'value' => ($status['cache_full'] ?? false) ? 'oui' : 'non',
            ];
        }

        if (is_array($memory)) {
            $used   = (int) ($memory['used_memory'] ?? 0);
            $free   = (int) ($memory['free_memory'] ?? 0);
            $wasted = (int) ($memory['wasted_memory'] ?? 0);

            $details[] = [
                'label' => 'Mémoire utilisée',
                'value' => $this->formatBytes($used),
            ];
            $details[] = [
                'label' => 'Mémoire libre',
                'value' => $this->formatBytes($free),
            ];
            if ($wasted > 0) {
                $details[] = [
                    'label' => 'Mémoire gaspillée',
                    'value' => $this->formatBytes($wasted),
                ];
            }

            if (is_array($stats)) {
                $summary = sprintf(
                    '%d scripts · %s utilisés',
                    (int) ($stats['num_cached_scripts'] ?? 0),
                    $this->formatBytes($used),
                );
            }
        }

        $jit = $status['jit'] ?? null;
        if (is_array($jit) && array_key_exists('enabled', $jit)) {
            $details[] = [
                'label' => 'JIT actif',
                'value' => ($jit['enabled'] ?? false) ? 'oui' : 'non',
            ];
        }

        return $details;
    }

    private function formatIniValue(string|false $value): string {
        if (false === $value || '' === $value) {
            return '—';
        }

        return $value;
    }

    private function formatBytes(int $bytes): string {
        if ($bytes < 1024) {
            return sprintf('%d o', $bytes);
        }

        if ($bytes < 1_048_576) {
            return sprintf('%.1f Ko', $bytes / 1024);
        }

        return sprintf('%.1f Mo', $bytes / 1_048_576);
    }

    /**
     * Lastbind / last-connection source settings for diagnostics.
     *
     * @return array{enabled: bool, attribute: string, multi_server_warning: bool, ldap_servers_count: int}
     */
    public function collectLastbindStatus(SettingsInterface $settings): array {
        $enabled   = (bool) ($settings->get('ldap.use_lastbind') ?? false);
        $attribute = (string) ($settings->get('ldap.lastbind_attribute') ?? LdapConnection::DEFAULT_LASTBIND_ATTRIBUTE);
        $hosts     = [];

        $servers = $settings->get('ldap_servers');
        if (is_array($servers)) {
            foreach ($servers as $host) {
                $host = (string) $host;
                if ('' !== $host) {
                    $hosts[$host] = true;
                }
            }
        }

        $serversCount = count($hosts);

        return [
            'enabled'              => $enabled,
            'attribute'            => $attribute,
            'ldap_servers_count'   => $serversCount,
            'multi_server_warning' => $enabled && $serversCount > 1,
        ];
    }

    /**
     * @return array{label: string, endpoint: string, ok: bool, message: string}
     */
    private function testRedis(string $label, string $host, int $port, int $database): array {
        $endpoint = sprintf('%s:%d/%d', $host, $port, $database);

        try {
            $client = new Client([
                'scheme'   => 'tcp',
                'host'     => $host,
                'port'     => $port,
                'database' => $database,
            ]);
            $client->connect();
            $response = $client->ping();

            return [
                'label'    => $label,
                'endpoint' => $endpoint,
                'ok'       => true,
                'message'  => is_object($response) ? (string) $response : (string) $response,
            ];
        } catch (Throwable $throwable) {
            return [
                'label'    => $label,
                'endpoint' => $endpoint,
                'ok'       => false,
                'message'  => $throwable->getMessage(),
            ];
        }
    }

    /**
     * @return array<int, array{label: string, host: string, ok: bool, message: string}>
     */
    private function testLdapServers(SettingsInterface $settings): array {
        $login     = (string) $settings->get('ldap.login');
        $password  = (string) $settings->get('ldap.password');
        $results   = [];
        $seenHosts = [];

        $primaryHost             = (string) $settings->get('ldap.server');
        $results[]               = $this->testLdapBind('Primary (LDAP_SERVER)', $primaryHost, $login, $password);
        $seenHosts[$primaryHost] = true;

        $servers = $settings->get('ldap_servers');
        if (is_array($servers)) {
            foreach ($servers as $name => $host) {
                $host = (string) $host;
                if (isset($seenHosts[$host])) {
                    continue;
                }

                $seenHosts[$host] = true;
                $results[]        = $this->testLdapBind((string) $name, $host, $login, $password);
            }
        }

        return $results;
    }

    /**
     * @return array{label: string, host: string, ok: bool, message: string}
     */
    private function testLdapBind(string $label, string $host, string $login, string $password): array {
        try {
            $bound = $this->ldapConnection->openLdap($host, $login, $password);
            if ($bound) {
                $this->ldapConnection->closeLdap();

                return [
                    'label'   => $label,
                    'host'    => $host,
                    'ok'      => true,
                    'message' => 'Bind OK',
                ];
            }

            $connection = $this->ldapConnection->getLdapConnection();
            $message    = 'Bind failed';
            if (false !== $connection) {
                $error = ldap_error($connection);
                if ('' !== $error) {
                    $message = sprintf('Bind failed (%d): %s', ldap_errno($connection), $error);
                }
            }

            return [
                'label'   => $label,
                'host'    => $host,
                'ok'      => false,
                'message' => $message,
            ];
        } catch (Throwable $throwable) {
            return [
                'label'   => $label,
                'host'    => $host,
                'ok'      => false,
                'message' => $throwable->getMessage(),
            ];
        }
    }
}
