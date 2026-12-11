<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Lib;

use Fig\Http\Message\StatusCodeInterface;
use Gaapse\App\Settings\SettingsInterface;
use Gaapse\Dto\LdapReplicationResult;
use Gaapse\Dto\LdapWriteResult;
use Gaapse\Entity\Exception\GaapseException;
use LDAP\Connection;
use LDAP\Result;
use Psr\Log\LoggerInterface;
use SensitiveParameter;

/**
 * Connection class to access Ldap.
 *
 * @package Gaapse\Lib
 *
 * @author  Alexis ZUCHER <a.zucher@girondenumerique.fr>
 */
class LdapConnection {
    public const string LDAP_CONNECTION_ERROR = 'Une erreur est survenue lors de la connexion au serveur LDAP';

    public const string LDAP_SEARCH_ERROR = 'Une erreur est survenue lors de la recherche sur le serveur LDAP';

    /**
     * Default OpenLDAP lastbind attribute for the classic slapo-lastbind overlay.
     * If the directory uses OpenLDAP ≥ 2.6 native lastbind instead, set LDAP_LASTBIND_ATTRIBUTE=pwdLastSuccess.
     */
    public const string DEFAULT_LASTBIND_ATTRIBUTE = 'authTimestamp';

    private const int LDAP_NETWORK_TIMEOUT_SECONDS = 5;

    /** OpenLDAP result code noSuchObject (missing search base / entry). */
    private const int LDAP_ERRNO_NO_SUCH_OBJECT = 32;

    protected Connection|false $ldapConnection = false;

    protected string $ldapServer;

    protected int $ldapPort;

    protected string $ldapLogin;

    protected string $ldapPassword;

    public function __construct(protected SettingsInterface $settings, protected readonly LoggerInterface $logger) {
        $this->ldapServer   = $this->settings->get('ldap.server');
        $this->ldapPort     = $this->settings->get('ldap.port');
        $this->ldapLogin    = $this->settings->get('ldap.login');
        $this->ldapPassword = $this->settings->get('ldap.password');
    }

    /**
     * LDAP directory base DN (e.g. dc=global,dc=gn).
     */
    protected function getLdapBaseDn(): string {
        return (string) ($this->settings->get('ldap.base_dn') ?? 'dc=global,dc=gn');
    }

    /**
     * Suffix for organization/user DNs (e.g. ,dc=global,dc=gn).
     */
    protected function getLdapGlobalSuffix(): string {
        return ',' . $this->getLdapBaseDn();
    }

    protected function useLdapLastbind(): bool {
        return (bool) ($this->settings->get('ldap.use_lastbind') ?? false);
    }

    /**
     * LDAP attribute holding last successful bind (lastbind).
     * Default {@see self::DEFAULT_LASTBIND_ATTRIBUTE} (overlay). For OpenLDAP ≥ 2.6 native lastbind, configure pwdLastSuccess.
     */
    protected function getLastbindAttribute(): string {
        return (string) ($this->settings->get('ldap.lastbind_attribute') ?? self::DEFAULT_LASTBIND_ATTRIBUTE);
    }

    protected function useLdapSamba(): bool {
        return (bool) ($this->settings->get('ldap.use_samba') ?? true);
    }

    /**
     * Open a LDAP connection.
     *
     * @param string $login    User login
     * @param string $server   LDAP server
     * @param string $password User password
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     */
    public function openLdap(string $server, string $login, #[SensitiveParameter] string $password): bool {
        $this->ldapConnection = ldap_connect($this->buildLdapUri($server));
        if (false === $this->ldapConnection) {
            return false;
        }

        ldap_set_option($this->ldapConnection, LDAP_OPT_PROTOCOL_VERSION, 3); // Force LDAPv3 (for openldap)
        ldap_set_option($this->ldapConnection, LDAP_OPT_NETWORK_TIMEOUT, self::LDAP_NETWORK_TIMEOUT_SECONDS);

        $bound = $this->performLdapBind($this->ldapConnection, $login, $password, $server);
        if (!$bound) {
            $this->logger->warning('LDAP bind failed', [
                'server' => $server,
                'errno'  => ldap_errno($this->ldapConnection),
                'error'  => ldap_error($this->ldapConnection),
            ]);
        }

        return $bound;
    }

    /**
     * The host/port form of ldap_connect() is deprecated. A value that is already
     * a URI, or that already carries a port, is left intact.
     */
    protected function buildLdapUri(string $server): string {
        if (str_contains($server, '://')) {
            return $server;
        }

        if (!str_contains($server, ':') && $this->ldapPort > 0) {
            return 'ldap://' . $server . ':' . $this->ldapPort;
        }

        return 'ldap://' . $server;
    }

    /**
     * Runs ldap_bind while suppressing ext-ldap E_WARNING noise (no @ operator).
     */
    private function performLdapBind(Connection $connection, string $login, #[SensitiveParameter] string $password, string $serverHost): bool {
        return (bool) $this->suppressLdapWarnings(
            static fn (): bool => ldap_bind($connection, $login, $password),
            $serverHost,
            'bind'
        );
    }

    /**
     * Runs ldap_search while suppressing ext-ldap E_WARNING noise (no @ operator).
     *
     * @param list<string> $attributes
     */
    private function performLdapSearch(Connection $connection, string $base, string $filter, array $attributes, string $serverHost): Result|false {
        return $this->suppressLdapWarnings(
            static fn (): Result|false => ldap_search($connection, $base, $filter, $attributes),
            $serverHost,
            'search'
        );
    }

    /**
     * @template T
     *
     * @param callable(): T $operation
     *
     * @return T
     */
    private function suppressLdapWarnings(callable $operation, string $serverHost, string $operationName): mixed {
        $previousHandler = null;
        $previousHandler = set_error_handler(function (
            int $severity,
            string $message,
            string $file,
            int $line,
        ) use (
            &$previousHandler,
            $serverHost,
            $operationName,
        ): bool {
            if (E_WARNING === $severity && str_contains(strtolower($message), 'ldap')) {
                $this->logger->debug(sprintf('LDAP %s warning suppressed', $operationName), [
                    'server'  => $serverHost,
                    'message' => $message,
                ]);

                return true;
            }

            if (null !== $previousHandler) {
                return $previousHandler($severity, $message, $file, $line);
            }

            return false;
        });

        try {
            return $operation();
        } finally {
            restore_error_handler();
        }
    }

    /**
     * Get datas from an open connection Ldap.
     *
     * @param string       $base       Search base
     * @param string       $filter     Search filter
     * @param list<string> $attributes Attributes array
     *
     * @return array<int|string, mixed> LDAP entries
     *
     * @throws GaapseException When the LDAP search fails
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     */
    public function search(string $base, string $filter, array $attributes = []): array {
        if (false === $this->ldapConnection) {
            throw new GaapseException(self::LDAP_SEARCH_ERROR . ' : connexion LDAP non établie', StatusCodeInterface::STATUS_INTERNAL_SERVER_ERROR);
        }

        return $this->getLdapSearchEntries($this->ldapConnection, $base, $filter, $attributes, $this->ldapServer);
    }

    /**
     * @param list<string> $attributes
     *
     * @return array<int|string, mixed>
     *
     * @throws GaapseException When the LDAP search fails
     */
    protected function getLdapSearchEntries(Connection $connection, string $base, string $filter, array $attributes, string $serverHost): array {
        $search = $this->performLdapSearch($connection, $base, $filter, $attributes, $serverHost);
        if (!$search instanceof Result) {
            $errno = ldap_errno($connection);
            $error = ldap_error($connection);

            $emptyEntries = $this->emptyEntriesIfMissingBase($errno, $error, $serverHost, $base, $filter);
            if (null !== $emptyEntries) {
                return $emptyEntries;
            }

            $this->logger->error('LDAP search failed', [
                'server' => $serverHost,
                'base'   => $base,
                'filter' => $filter,
                'errno'  => $errno,
                'error'  => $error,
            ]);

            throw new GaapseException(sprintf('%s : %s', self::LDAP_SEARCH_ERROR, '' !== $error ? $error : 'recherche impossible'), StatusCodeInterface::STATUS_INTERNAL_SERVER_ERROR);
        }

        return ldap_get_entries($connection, $search);
    }

    /**
     * When the search base DN does not exist (unknown organization), return an empty result set.
     *
     * @return array{count: int}|null Empty entries, or null when the errno is not noSuchObject
     */
    protected function emptyEntriesIfMissingBase(int $errno, string $error, string $serverHost, string $base, string $filter): ?array {
        if (self::LDAP_ERRNO_NO_SUCH_OBJECT !== $errno) {
            return null;
        }

        $this->logger->debug('LDAP search base does not exist', [
            'server' => $serverHost,
            'base'   => $base,
            'filter' => $filter,
            'errno'  => $errno,
            'error'  => $error,
        ]);

        return ['count' => 0];
    }

    /**
     * Close a connection Ldap.
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     */
    public function closeLdap(): void {
        ldap_unbind($this->ldapConnection);
    }

    /**
     * Get connection Ldap.
     *
     * @return Connection|false
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     */
    public function getLdapConnection(): Connection|bool {
        return $this->ldapConnection;
    }

    /**
     * Write data on every configured LDAP server.
     *
     * @param callable(Connection, string, string):bool $writeOperation
     */
    protected function writeToAllLdapServers(callable $writeOperation): LdapReplicationResult {
        /** @var array<string, LdapWriteResult> $results */
        $results = [];
        /** @var array<string, string> $servers */
        $servers = $this->settings->get('ldap_servers');

        foreach ($servers as $serverName => $serverHost) {
            $isBound = $this->openLdap($serverHost, $this->ldapLogin, $this->ldapPassword);
            if (false === $this->ldapConnection) {
                $results[$serverName] = new LdapWriteResult($serverName, false, -1, 'bind failed');
                continue;
            }

            if (!$isBound) {
                $errno                = ldap_errno($this->ldapConnection);
                $error                = ldap_error($this->ldapConnection);
                $results[$serverName] = (0 !== $errno || '' !== $error)
                    ? new LdapWriteResult($serverName, false, $errno, $error)
                    : new LdapWriteResult($serverName, false, -1, 'bind failed');
                continue;
            }

            try {
                $isSuccessful         = (bool) $writeOperation($this->ldapConnection, (string) $serverName, $serverHost);
                $results[$serverName] = new LdapWriteResult(
                    $serverName,
                    $isSuccessful,
                    $isSuccessful ? 0 : ldap_errno($this->ldapConnection),
                    $isSuccessful ? '' : ldap_error($this->ldapConnection)
                );
            } finally {
                $this->closeLdap();
            }
        }

        return new LdapReplicationResult($results);
    }

    protected function summarizeReplicationResult(string $operation, LdapReplicationResult $results): bool {
        if ($results->allSucceeded()) {
            return true;
        }

        foreach ($results->failedResults() as $failedResult) {
            $this->logger->error(sprintf(
                'LDAP operation "%s" failed on server "%s" (%d): %s',
                $operation,
                $failedResult->serverName,
                $failedResult->errno,
                $failedResult->error
            ));
        }

        return false;
    }
}
