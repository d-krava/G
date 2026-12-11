<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Lib;

use Exception;
use Gaapse\App\Settings\SettingsInterface;
use Gaapse\Entity\Exception\GaapseException;
use Gaapse\Entity\Organization;
use Gaapse\Lib\Cache\AppTagAwareCachePoolInterface;
use Gaapse\Service\GemelService;
use Gaapse\Utils\CacheUtils;
use Gaapse\Utils\StringUtils;
use LDAP\Connection;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * DAO class for treatments organizations for LDAP.
 *
 * @package Gaapse\Lib
 *
 * @author  Alexis ZUCHER <a.zucher@girondenumerique.fr>
 */
class OrganizationDAO extends LdapConnection {
    public const string LDAP_DOMAIN = 'o=';

    private const string ORGANIZATIONS_CACHE_KEY = 'organizations';

    public const string ORGANIZATIONS_CACHE_TAG = 'organizations';

    private const string ORGANIZATIONS_ENTRIES_SUBNAMESPACE = 'organizations';

    private const string ORGANIZATIONS_NAMES_CACHE_KEY = 'organizations_names_';

    /**
     * Constructor to connect LDAP.
     */
    public function __construct(
        private readonly UserDAO $userDao,
        SettingsInterface $settings,
        private readonly AppTagAwareCachePoolInterface $cache,
        LoggerInterface $logger,
    ) {
        parent::__construct($settings, $logger);
    }

    public function deleteOrganizationsCache(): void {
        $this->cache->invalidateTags([self::ORGANIZATIONS_CACHE_TAG]);
    }

    private function configureOrganizationEntryCacheItem(ItemInterface $item): void {
        $item->expiresAfter(3600);
        $item->tag(self::ORGANIZATIONS_CACHE_TAG);
    }

    /**
     * @param callable(): Organization $factory
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    private function getCachedOrganization(string $organizationName, callable $factory): Organization {
        return $this->cache->withSubNamespace(self::ORGANIZATIONS_ENTRIES_SUBNAMESPACE)->get(
            CacheUtils::normalizeCacheKey($organizationName),
            function (ItemInterface $orgItem) use ($factory): Organization {
                $this->configureOrganizationEntryCacheItem($orgItem);

                return $factory();
            }
        );
    }

    /**
     * @param array<string, mixed>                                  $ldapOrgEntry
     * @param array{users: int, admins: int, deactivatedUsers: int} $counts
     * @param list<string>                                          $mailDomains
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    private function buildOrganizationFromLdapAttributes(string $organizationName, array $ldapOrgEntry, array $counts, array $mailDomains): Organization {
        $organization = new Organization();
        $organization->setName($organizationName);

        $organisationSiret = '';
        if (isset($ldapOrgEntry['internationalisdnnumber'][0])) {
            $organisationSiret = trim((string) $ldapOrgEntry['internationalisdnnumber'][0]);
        }

        $organization->setSiret($organisationSiret);
        $organization->setNumberOfUsers($counts['users']);
        $organization->setNumberOfAdmins($counts['admins']);
        $organization->setNumberOfDeactivatedUsers($counts['deactivatedUsers']);
        $organization->setIsMailDomain(in_array($organizationName, $mailDomains, true));

        return $organization;
    }

    /**
     * Function to add organization from LDAP.
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     */
    public function addOrganization(string $organizationName): bool {
        $results = $this->writeToAllLdapServers(
            fn (Connection $connection): bool => $this->createOrganizationOnSingleServer($connection, $organizationName)
        );
        $isSynced = $this->summarizeReplicationResult('add_organization ' . $organizationName, $results);
        if (!$results->anySucceeded()) {
            throw new GaapseException("Une erreur est survenue lors de la cr&eacute;ation de l'organisation " . $organizationName);
        }

        $this->deleteOrganizationsCache();

        return $isSynced;
    }

    /**
     * Function to get organization's names from LDAP.
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     *
     * @param string|null $server Ldap server
     *
     * @return list<string>
     */
    public function getNameOfOrganizations(?string $server = null): array {
        $server ??= $this->ldapServer;

        return $this->cache->get(self::ORGANIZATIONS_NAMES_CACHE_KEY . $server, function (ItemInterface $orgnizationsNamesCacheItem) use ($server): array {
            $orgnizationsNamesCacheItem->expiresAfter(3600);
            $orgnizationsNamesCacheItem->tag(self::ORGANIZATIONS_CACHE_TAG);

            $this->openLdap($server, $this->ldapLogin, $this->ldapPassword);
            $ldapOrganizations = $this->search($this->getLdapBaseDn(), 'o=*');
            $this->closeLdap();
            unset($ldapOrganizations['count']);

            return array_map(fn (array $ldapOrganization): string => $ldapOrganization['o'][0], $ldapOrganizations);
        });
    }

    /**
     * Optimized version of legacygetOrganizations(): uses batch user/admin counts (2 LDAP searches total)
     * instead of 2 per org. Same return shape;
     * uses built-in cache contract.
     *
     * @return array{totalUsers: int, totalOrganizations: int, rows: list<Organization>}
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function getOrganizations(): array {
        return $this->cache->get(self::ORGANIZATIONS_CACHE_KEY, function (ItemInterface $item): array {
            $item->expiresAfter(3600);
            $item->tag(self::ORGANIZATIONS_CACHE_TAG);

            $organizationsArray                          = [];
            $organizationsArray['totalUsers']            = 0;
            $organizationsArray['totalDeactivatedUsers'] = 0;
            $organizationsArray['totalOrganizations']    = 0;
            $organizationsArray['rows']                  = [];
            $daoUser                                     = $this->userDao;
            $mailDomains                                 = GemelService::getMailDomains();

            $this->openLdap($this->ldapServer, $this->ldapLogin, $this->ldapPassword);
            $organizationNames = $this->search($this->getLdapBaseDn(), 'o=*');
            $this->closeLdap();
            unset($organizationNames['count']);

            // Optimization: one batch call for all user/admin counts (2 LDAP searches) instead of 2N.
            $countsByOrg = $daoUser->getUserAndAdminCountsByOrganization();

            foreach ($organizationNames as $name) {
                $organizationName             = $name['o'][0];
                $counts                       = $countsByOrg[$organizationName] ?? ['users' => 0, 'admins' => 0, 'deactivatedUsers' => 0];
                $organizationsArray['rows'][] = $this->getCachedOrganization(
                    $organizationName,
                    fn (): Organization => $this->buildOrganizationFromLdapAttributes($organizationName, $name, $counts, $mailDomains)
                );
            }

            foreach ($organizationsArray['rows'] as $organization) {
                $organizationsArray['totalUsers'] += $organization->getNumberOfUsers() ?? 0;
                $organizationsArray['totalDeactivatedUsers'] += $organization->getNumberOfDeactivatedUsers() ?? 0;
                ++$organizationsArray['totalOrganizations'];
            }

            return $organizationsArray;
        });
    }

    /**
     * Get an organization by its name from LDAP.
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function getOrganizationByName(string $organizationName): ?Organization {
        try {
            $pool = $this->cache->withSubNamespace(self::ORGANIZATIONS_ENTRIES_SUBNAMESPACE);
            $key  = CacheUtils::normalizeCacheKey($organizationName);
            $item = $pool->getItem($key);
            if ($item->isHit()) {
                return $item->get();
            }

            $this->openLdap($this->ldapServer, $this->ldapLogin, $this->ldapPassword);
            $filter = sprintf('(o=%s)', ldap_escape($organizationName, '', LDAP_ESCAPE_FILTER));
            $result = $this->search($this->getLdapBaseDn(), $filter);
            $this->closeLdap();

            if (!isset($result['count']) || $result['count'] <= 0) {
                return null;
            }

            $entry = $result[0];
            $this->userDao->openLdap($this->ldapServer, $this->ldapLogin, $this->ldapPassword);
            $counts = [
                'users'            => $this->userDao->getNumberOfUsers($organizationName),
                'admins'           => $this->userDao->getNumberOfAdmins($organizationName),
                'deactivatedUsers' => $this->userDao->getNumberOfDeactivatedUsers($organizationName),
            ];
            $this->userDao->closeLdap();

            $organization = $this->buildOrganizationFromLdapAttributes(
                $organizationName,
                $entry,
                $counts,
                GemelService::getMailDomains()
            );

            $item->set($organization);
            $this->configureOrganizationEntryCacheItem($item);
            $pool->save($item);

            return $organization;
        } catch (Exception $exception) {
            throw new GaapseException('Erreur lors de la récupération de la collectivité : ' . $exception->getMessage(), $exception->getCode(), $exception);
        }
    }

    /**
     * Function to delete organization from LDAP.
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     */
    public function deleteOrganization(string $organizationName): bool {
        $results = $this->writeToAllLdapServers(
            fn (Connection $connection): bool => $this->deleteOrganizationOnSingleServer($connection, $organizationName)
        );
        $isSynced = $this->summarizeReplicationResult('delete_organization ' . $organizationName, $results);
        if (!$results->anySucceeded()) {
            throw new GaapseException("Une erreur est survenue lors de la suppression de l'organisation " . $organizationName);
        }

        $this->deleteOrganizationsCache();

        return $isSynced;
    }

    /**
     * Function to update organization SIRET.
     *
     * @param string $organizationName  Organization name
     * @param string $organizationSiret Organization SIRET number
     */
    public function updateOrganizationSiret(string $organizationName, string $organizationSiret): bool {
        $fieldsToRemove    = [];
        $infosOrganization = [];
        if ('' !== $organizationSiret && '0' !== $organizationSiret) {
            $infosOrganization['internationaliSDNNumber'] = $organizationSiret;
        } else {
            $fieldsToRemove['internationaliSDNNumber'] = [];
        }

        $organizationDn = self::LDAP_DOMAIN . $organizationName . $this->getLdapGlobalSuffix();
        $results        = $this->writeToAllLdapServers(
            fn (Connection $connection): bool => $this->updateOrganizationSiretOnSingleServer($connection, $organizationDn, $infosOrganization, $fieldsToRemove)
        );

        $this->deleteOrganizationsCache();

        $isSynced = $this->summarizeReplicationResult('update_organization_siret ' . $organizationDn, $results);
        if (!$results->anySucceeded()) {
            throw new GaapseException('Une erreur est survenue lors de la mise &agrave; jour du SIRET du domain' . $organizationName);
        }

        return $isSynced;
    }

    public function createOrganizationOnServer(string $server, string $organizationName): bool {
        if (!$this->openLdap($server, $this->ldapLogin, $this->ldapPassword) || false === $this->ldapConnection) {
            return false;
        }

        try {
            return $this->createOrganizationOnSingleServer($this->ldapConnection, $organizationName);
        } finally {
            $this->closeLdap();
        }
    }

    public function deleteOrganizationOnServer(string $server, string $organizationName): bool {
        if (!$this->openLdap($server, $this->ldapLogin, $this->ldapPassword) || false === $this->ldapConnection) {
            return false;
        }

        try {
            return $this->deleteOrganizationOnSingleServer($this->ldapConnection, $organizationName);
        } finally {
            $this->closeLdap();
        }
    }

    private function createOrganizationOnSingleServer(Connection $connection, string $domain): bool {
        $organization                   = [];
        $organization['objectClass'][0] = 'organization';
        $organization['objectClass'][1] = 'top';
        $organization['o']              = $domain;

        $groups                   = [];
        $groups['objectClass'][0] = 'organizationalUnit';
        $groups['objectClass'][1] = 'top';
        $groups['description']    = 'Groups';
        $groups['ou']             = 'groups';

        $users                   = [];
        $users['objectClass'][0] = 'organizationalUnit';
        $users['objectClass'][1] = 'top';
        $users['description']    = 'Users';
        $users['ou']             = 'users';

        $reader                   = [];
        $reader['objectClass'][0] = 'person';
        $reader['objectClass'][1] = 'organizationalPerson';
        $reader['objectClass'][2] = 'inetOrgPerson';
        $reader['objectClass'][3] = 'top';
        $reader['userPassword']   = StringUtils::hashPasswordWithSalt($this->settings->get('ldap.reader_password'));
        $reader['cn']             = 'reader';
        $reader['sn']             = 'reader';

        return ldap_add($connection, 'o=' . $domain . $this->getLdapGlobalSuffix(), $organization)
            && ldap_add($connection, 'ou=groups,o=' . $domain . $this->getLdapGlobalSuffix(), $groups)
            && ldap_add($connection, 'ou=users,o=' . $domain . $this->getLdapGlobalSuffix(), $users)
            && ldap_add($connection, 'cn=reader,o=' . $domain . $this->getLdapGlobalSuffix(), $reader);
    }

    /**
     * @param array<string, mixed> $infosOrganization
     * @param array<string, mixed> $fieldsToRemove
     */
    private function updateOrganizationSiretOnSingleServer(Connection $connection, string $organizationDn, array $infosOrganization, array $fieldsToRemove): bool {
        $updated = ldap_mod_replace($connection, $organizationDn, $infosOrganization);
        if ([] === $fieldsToRemove) {
            return $updated;
        }

        return $updated && ldap_mod_replace($connection, $organizationDn, $fieldsToRemove);
    }

    private function deleteOrganizationOnSingleServer(Connection $connection, string $domain): bool {
        try {
            $usersEntries = $this->getLdapSearchEntries(
                $connection,
                UserDAO::LDAP_DOMAIN . $domain . $this->getLdapGlobalSuffix(),
                'uid=*',
                ['uid'],
                $this->ldapServer
            );
        } catch (GaapseException) {
            return false;
        }

        $usersCount = (int) ($usersEntries['count'] ?? 0);
        for ($i = 0; $i < $usersCount; ++$i) {
            $userLogin = $usersEntries[$i]['uid'][0] ?? null;
            if (null === $userLogin) {
                continue;
            }

            if (!ldap_delete($connection, 'uid=' . $userLogin . ',ou=users,o=' . $domain . $this->getLdapGlobalSuffix())) {
                return false;
            }
        }

        if (!ldap_delete($connection, 'ou=groups,o=' . $domain . $this->getLdapGlobalSuffix())) {
            return false;
        }

        if (!ldap_delete($connection, 'ou=users,o=' . $domain . $this->getLdapGlobalSuffix())) {
            return false;
        }

        if (!ldap_delete($connection, 'cn=reader,o=' . $domain . $this->getLdapGlobalSuffix())) {
            return false;
        }

        return ldap_delete($connection, 'o=' . $domain . $this->getLdapGlobalSuffix());
    }
}
