<?php

declare(strict_types=1);

use DI\ContainerBuilder;
use Dotenv\Dotenv;
use Gaapse\App\Settings\Settings;
use Gaapse\App\Settings\SettingsInterface;
use Gaapse\Lib\LdapConnection;
use Gaapse\Service\PersonalizationService;
use Gaapse\Utils\EnvUtils;
use Monolog\Level;

return function (ContainerBuilder $containerBuilder): void {
    $rootDir = dirname(__DIR__, 3);

    $dotenv = Dotenv::createImmutable($rootDir);
    $dotenv->load();

    define('OPENAPI_PROVIDER', $_SERVER['OPENAPI_PROVIDER'] ?? null);
    define('OPENAPI_PROVIDER_FULLNAME', $_SERVER['OPENAPI_PROVIDER_FULLNAME'] ?? null);
    define('OPENAPI_SERVER', $_SERVER['OPENAPI_SERVER'] ?? null);
    define('OPENAPI_SERVER_DESCRIPTION', $_SERVER['OPENAPI_SERVER_DESCRIPTION'] ?? null);

    $containerBuilder->addDefinitions([
        SettingsInterface::class => function () use ($rootDir): Settings {
            $settings = [];

            // Environment properties
            $settings['app']           = [];
            $settings['app']['name']   = 'gaapse';
            $settings['app']['level']  = $_SERVER['LEVEL'];
            $settings['app']['domain'] = $_SERVER['DOMAIN'];

            $settings['app']['maintenance_mode']['enabled']      = EnvUtils::evalBool($_SERVER['MAINTENANCE_MODE'] ?? false);
            $settings['app']['maintenance_mode']['message']      = htmlspecialchars(strip_tags($_SERVER['MAINTENANCE_MODE_MESSAGE'] ?? ''), ENT_QUOTES, 'UTF-8');
            $settings['app']['maintenance_mode']['admin_bypass'] = EnvUtils::evalBool($_SERVER['MAINTENANCE_MODE_ADMIN_BYPASS'] ?? false);

            $settings['app']['assets_cache_busting'] = null;
            if (array_key_exists('ASSETS_CACHE_BUSTING', $_SERVER)) {
                $settings['app']['assets_cache_busting'] = (str_contains($_SERVER['ASSETS_CACHE_BUSTING'] ?? '', '#'))
                    ? null
                    : $_SERVER['ASSETS_CACHE_BUSTING'];
            }

            // Important directories;
            $settings['app']['root_dir']   = $rootDir;
            $settings['app']['bin_dir']    = $rootDir . DIRECTORY_SEPARATOR . 'bin';
            $settings['app']['public_dir'] = $rootDir . DIRECTORY_SEPARATOR . 'public';
            $settings['app']['script_dir'] = $rootDir . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'script';
            $settings['app']['log_dir']    = $rootDir . DIRECTORY_SEPARATOR . 'var' . DIRECTORY_SEPARATOR . 'logs';
            $settings['app']['cache_dir']  = $rootDir . DIRECTORY_SEPARATOR . 'var' . DIRECTORY_SEPARATOR . 'cache';

            // Eventual trusted proxies (reverse proxy / TLS termination)
            $settings['app']['trusted_proxies'] = EnvUtils::toValueArray($_SERVER['TRUSTED_PROXIES'] ?? '');

            // URL API
            $settings['app']['gemel_api_url']      = $_SERVER['GEMEL_API_URL'] ?? null;
            $settings['app']['multicanal_api_url'] = $_SERVER['MULTICANAL_API_URL'];
            $settings['app']['shortener_url']      = $_SERVER['SHORTENER_URL'];

            // API KEY
            $settings['app']['api_key'] = $_SERVER['API_KEY'];

            $settings['app']['robot_client_identifier'] = 'robot@admin.gn';

            $settings['env'] = [
                'development' => EnvUtils::evalBool($_SERVER['DEVELOPMENT']),
                'production'  => EnvUtils::evalBool($_SERVER['PRODUCTION']),
                'debug'       => EnvUtils::evalBool($_SERVER['DEBUG']),
                'logging'     => EnvUtils::evalBool($_SERVER['LOGGING']),
            ];

            $settings['session'] = [
                'name'            => $settings['app']['name'] . '-' . $settings['app']['level'],
                'cookie_samesite' => 'Lax',
                'cookie_httponly' => true,
                'cookie_secure'   => true,
            ];

            try {
                $monologLevel = Level::fromName((string) ($_SERVER['LOG_LEVEL'] ?? ''));
            } catch (UnhandledMatchError) {
                $monologLevel = Level::Error;
            }

            $settings['logger'] = [
                'name'  => $settings['app']['name'],
                'path'  => $settings['app']['log_dir'],
                'level' => $monologLevel,
            ];

            // Twig properties
            $settings['twig']['templates_path'] = $rootDir . DIRECTORY_SEPARATOR . 'templates';
            $settings['twig']['cache_path']     = $settings['app']['cache_dir'] . DIRECTORY_SEPARATOR . 'twig';

            // Rank configuration (for user types) TODO ?
            $settings['rank'] = [
                'admin_organizations'  => EnvUtils::toValueArray($_SERVER['GLOBAL_ADMINISTRATOR_DOMAIN'] ?? ''),
                'global_administrator' => $_SERVER['GLOBAL_ADMINISTRATOR_TYPE'],
                'administrator'        => $_SERVER['ADMINISTRATOR_TYPE'],
                'agent'                => $_SERVER['AGENT_TYPE'],
            ];

            // Online help (help-centers Markdown injected at image build; HELP_ENABLED at runtime)
            $settings['help'] = [
                'enabled'      => EnvUtils::evalBool($_SERVER['HELP_ENABLED'] ?? true),
                'content_file' => $rootDir . DIRECTORY_SEPARATOR . 'content' . DIRECTORY_SEPARATOR . 'help' . DIRECTORY_SEPARATOR . 'help.md',
                'images_url'   => '/help/images',
            ];

            // GitLab configuration (for changelog releases, issue reporting)
            $settings['gitlab'] = [
                'api_url'          => $_SERVER['GITLAB_API_URL'] ?? $_SERVER['GITLAB_BASE_URL'] ?? 'https://gitlab.girondenumerique.fr/api/v4/',
                'project_id'       => $_SERVER['GITLAB_PROJECT_ID'] ?? 59,
                'token'            => $_SERVER['GITLAB_TOKEN'] ?? null,
                'service_provider' => $_SERVER['OPENAPI_PROVIDER'],
            ];

            // Symfony app cache (RedisTagAwareAdapter). Set SYMFONY_CACHE_ENABLED=false to use a null backend (dev/test).
            $settings['cache'] = [
                'symfony_enabled' => EnvUtils::evalBool($_SERVER['SYMFONY_CACHE_ENABLED'] ?? true),
            ];

            // Password policy
            $settings['password_policy'] = [
                'min_length' => max(1, (int) ($_SERVER['PASSWORD_MIN_LENGTH'] ?? 8)),
            ];

            // Redis database properties for cache
            $settings['redis_cache'] = [
                'server' => $_SERVER['REDIS_SERVER'],
                'port'   => (int) $_SERVER['REDIS_PORT'],
                'base'   => $_SERVER['REDIS_BASE'],
            ];

            // Redis database properties to search every Organizations with their VM
            $settings['redis_ldap'] = [
                'server' => $_SERVER['LDAP_REDIS_SERVER'],
                'port'   => (int) $_SERVER['LDAP_REDIS_PORT'],
                'base'   => $_SERVER['LDAP_REDIS_BASE'],
            ];

            // Redis database properties for password reset tokens
            $settings['redis_reset'] = [
                'server' => $_SERVER['REDIS_RESET_SERVER'],
                'port'   => (int) $_SERVER['REDIS_RESET_PORT'],
                'base'   => $_SERVER['REDIS_RESET_BASE'],
            ];

            // OpenLDAP server properties
            $settings['ldap'] = [
                'server'             => $_SERVER['LDAP_SERVER'],
                'port'               => (int) $_SERVER['LDAP_PORT'],
                'login'              => $_SERVER['LDAP_LOGIN'],
                'password'           => $_SERVER['LDAP_PASSWORD'],
                'reader_password'    => $_SERVER['LDAP_READER_PASSWORD'],
                'base_dn'            => $_SERVER['LDAP_BASE_DN'] ?? 'dc=global,dc=gn',
                'use_lastbind'       => EnvUtils::evalBool($_SERVER['LDAP_USE_LASTBIND'] ?? 'false'),
                // lastbind_attribute: authTimestamp (slapo-lastbind overlay, default) or pwdLastSuccess (OpenLDAP ≥ 2.6 native)
                'lastbind_attribute' => $_SERVER['LDAP_LASTBIND_ATTRIBUTE'] ?? LdapConnection::DEFAULT_LASTBIND_ATTRIBUTE,
                'use_samba'          => EnvUtils::evalBool($_SERVER['LDAP_USE_SAMBA'] ?? 'true'),
            ];

            // Properties of every Ldap to manage
            $settings['ldap_servers'] = EnvUtils::toKeyedArray($_SERVER['LDAP_SERVERS']);

            // Inactivity time in months
            $settings['inactivity'] = [
                'email_address' => $_SERVER['INACTIVITY_WARNING_EMAIL_ADDRESS'],
                'notice_period' => (int) ($_SERVER['NOTICE_PERIOD'] ?? 7),
                'short_time'    => (int) $_SERVER['SHORT_INACTIVITY_TIME'],
                'long_time'     => (int) $_SERVER['LONG_INACTIVITY_TIME'],
            ];

            // Synology configuration
            $settings['synology_servers'] = EnvUtils::toValueArray($_SERVER['SYNOLOGY_SERVERS']);

            // Parapheur configuration
            $settings['parapheur'] = [
                'admin_authentification' => $_SERVER['PARAPHEUR_ADMIN_AUTHENTIFICATION'],
                'url'                    => $_SERVER['PARAPHEUR_URL'],
            ];

            // Pastell configuration
            $settings['pastell'] = [
                'api_url'  => $_SERVER['PASTELL_API_URL'],
                'username' => $_SERVER['PASTELL_USERNAME'],
                'password' => $_SERVER['PASTELL_PASSWORD'],
            ];

            // OpenIDConnect  properties
            $settings['oidc'] = [
                'connexion_enabled' => EnvUtils::evalBool($_SERVER['OIDC_CONNEXION_ENABLED']),
                'ssl_verify'        => EnvUtils::evalBool($_SERVER['OIDC_SSL_VERIFY']),
                'provider_url'      => $_SERVER['OIDC_PROVIDER_URL'],
                'client_id'         => $_SERVER['OIDC_CLIENT_ID'],
                'client_secret'     => $_SERVER['OIDC_CLIENT_SECRET'],
                'scopes'            => EnvUtils::toValueArray($_SERVER['OIDC_SCOPES']),
            ];

            // Keycloak settings (usefull to clear users cache)
            $settings['keycloak'] = [
                'admin_client_id' => $_SERVER['KC_ADMIN_CLIENT_ID'],
                'admin_user'      => $_SERVER['KC_ADMIN_USER'],
                'admin_password'  => $_SERVER['KC_ADMIN_PASSWORD'],
            ];

            // Reset password rate limiting
            $settings['reset_password'] = [
                'max_requests_per_hour' => 5,
                'rate_limit_ttl'        => 3600, // 1 hour
                'token_ttl'             => 3600, // 1 hour
            ];

            // Security headers configuration
            $settings['security_headers'] = [
                'csp'                => [
                    'enabled'     => true, // true = Enable CSP, false = Disable CSP
                    'report_only' => true, // true = Report-Only, false = Enforcement
                ],
                'hsts'               => [
                    'enabled'            => false, // Seulement en production avec HTTPS
                    'max_age'            => 31536000, // 1 an en secondes (365 * 24 * 60 * 60)
                    'include_subdomains' => true, // Apply HSTS to all subdomains
                ],
                // @see SecurityHeadersMiddleware::addPermissionsPolicyHeaders()
                'permissions_policy' => [
                    'enabled' => true, // Enable restrictions on sensitive browser API permissions
                    'policy'  => null, // null = use default policies, or custom string
                ],
            ];

            // View Personalization
            $personalizationFile = $_SERVER['PERSONALIZATION_CONF'] ?? PersonalizationService::DEFAULT_PERSONALIZATION_FILE;
            if (is_file($rootDir . DIRECTORY_SEPARATOR . $personalizationFile)) {
                $personalization_content = file_get_contents($rootDir . DIRECTORY_SEPARATOR . $personalizationFile);
                if (false !== $personalization_content) {
                    $personalization_json = json_decode($personalization_content, true);
                    if (isset($personalization_json['data'])) {
                        $settings['app']['personalization'] = $personalization_json['data'];
                    }

                    if (isset($personalization_json['inputs']) && is_array($personalization_json['inputs'])) {
                        $settings['app']['personalization_inputs'] = $personalization_json['inputs'];
                    }
                }
            }

            return new Settings($settings);
        },
    ]);
};
