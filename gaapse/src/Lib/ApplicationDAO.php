<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Lib;

use Exception;
use Fig\Http\Message\StatusCodeInterface;
use Gaapse\App\Helper;
use Gaapse\Entity\Application;
use Gaapse\Entity\Exception\GaapseException;
use LDAP\Connection;

/**
 * DAO class for CRUD operations on applications in OpenLDAP server.
 *
 * @package Gaapse\Lib
 *
 * @author  Xavier MADIOT <x.madiot@girondenumerique.fr>
 */
final class ApplicationDAO extends LdapConnection {
    private const string APPLICATIONS_OU = 'ou=application-groups';

    private const string APPLICATIONS_FILTER = '(objectClass=groupOfUniqueNames)';

    private const string APPLICATION_FILTER_BY_CODE = '(&(cn=%s)' . self::APPLICATIONS_FILTER . ')';

    private function getApplicationsBaseDn(): string {
        return self::APPLICATIONS_OU . ',' . $this->getLdapBaseDn();
    }

    /**
     * Get all applications from LDAP.
     *
     * @return list<Application> The applications
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    public function getApplications(): array {
        if (!$this->openLdap($this->ldapServer, $this->ldapLogin, $this->ldapPassword)) {
            throw new GaapseException(LdapConnection::LDAP_CONNECTION_ERROR, StatusCodeInterface::STATUS_INTERNAL_SERVER_ERROR);
        }

        try {
            $entries = $this->search($this->getApplicationsBaseDn(), self::APPLICATIONS_FILTER, ['cn', 'uniqueMember', 'businessCategory', 'description']);
        } finally {
            $this->closeLdap();
        }

        if (!isset($entries['count']) || 0 === $entries['count']) {
            return [];
        }

        unset($entries['count']);

        $applications = [];
        foreach ($entries as $entry) {
            $application = $this->getApplicationFromLdapEntry($entry);
            if (!is_null($application)) {
                $applications[] = $application;
            }
        }

        usort($applications, fn (Application $a, Application $b): int => strcmp($a->getCode(), $b->getCode()));

        return $applications;
    }

    /**
     * Get an application from its code.
     *
     * @param string $applicationCode The application code
     *
     * @return Application|null The application
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    public function getApplicationByCode(string $applicationCode): ?Application {
        if (!$this->openLdap($this->ldapServer, $this->ldapLogin, $this->ldapPassword)) {
            throw new GaapseException(LdapConnection::LDAP_CONNECTION_ERROR, StatusCodeInterface::STATUS_INTERNAL_SERVER_ERROR);
        }

        try {
            $filter = sprintf(self::APPLICATION_FILTER_BY_CODE, ldap_escape($applicationCode, '', LDAP_ESCAPE_FILTER));
            $result = $this->search($this->getApplicationsBaseDn(), $filter, ['cn', 'uniqueMember', 'businessCategory', 'description']);
        } finally {
            $this->closeLdap();
        }

        return $this->getApplicationFromLdapEntry($result[0]);
    }

    /**
     * Get applications where the user is listed as uniqueMember (groupOfUniqueNames under ou=application-groups).
     *
     * @param string $userLogin User as login@organization (same format as addUserToApplication)
     *
     * @return list<Application> Applications the user belongs to, sorted by application code
     *
     * @throws GaapseException When LDAP connection fails, or when $userLogin is not login@domain
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    public function getApplicationsForUser(string $userLogin): array {
        $userLogin = trim($userLogin);
        if ('' === $userLogin) {
            return [];
        }

        $memberDn = $this->buildUserUniqueMemberDnFromUserLogin($userLogin);

        if (!$this->openLdap($this->ldapServer, $this->ldapLogin, $this->ldapPassword)) {
            throw new GaapseException(LdapConnection::LDAP_CONNECTION_ERROR, StatusCodeInterface::STATUS_INTERNAL_SERVER_ERROR);
        }

        try {
            $filter = sprintf(
                '(&(objectClass=groupOfUniqueNames)(uniqueMember=%s))',
                ldap_escape($memberDn, '', LDAP_ESCAPE_FILTER)
            );
            $entries = $this->search($this->getApplicationsBaseDn(), $filter, ['cn', 'uniqueMember', 'businessCategory', 'description']);
        } finally {
            $this->closeLdap();
        }

        if (!isset($entries['count']) || 0 === $entries['count']) {
            return [];
        }

        unset($entries['count']);

        $applications = [];
        foreach ($entries as $entry) {
            $application = $this->getApplicationFromLdapEntry($entry);
            if (!is_null($application)) {
                $applications[] = $application;
            }
        }

        usort($applications, fn (Application $a, Application $b): int => strcmp($a->getCode(), $b->getCode()));

        return $applications;
    }

    /**
     * Add an application to LDAP.
     *
     * @param Application $application The application to add
     *
     * @return bool True if the application has been added, false otherwise
     *
     * @throws GaapseException When the application cannot be added
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    public function addApplication(Application $application): bool {
        $isSynced        = false;
        $applicationCode = trim($application->getCode());

        $applicationDn = $this->buildApplicationDn($applicationCode);
        $entry         = [
            'objectClass'      => ['groupOfUniqueNames', 'top'],
            'cn'               => $applicationCode,
            'uniqueMember'     => $this->ldapLogin,                 // groupOfUniqueNames requires at least one DN in uniqueMember.
            'businessCategory' => trim((string) $application->getName()),
            'description'      => trim((string) $application->getDescription()),
        ];

        try {
            $results = $this->writeToAllLdapServers(
                fn (Connection $connection): bool => $this->addApplicationOnSingleServer($connection, $applicationDn, $entry)
            );
            $isSynced = $this->summarizeReplicationResult('add_application ' . $applicationDn, $results);
            if (!$results->anySucceeded()) {
                $failedResults = $results->failedResults();
                $firstError    = [] !== $failedResults ? reset($failedResults) : false;
                $errorCode     = false === $firstError ? 0 : $firstError->errno;
                if (LdapErrorCode::ALREADY_EXISTS === $errorCode) {
                    throw new GaapseException("L'application " . $applicationCode . ' existe déjà.', StatusCodeInterface::STATUS_CONFLICT);
                }

                throw new GaapseException("Une erreur LDAP est survenue lors de l'ajout de l'application " . $applicationCode . ' (code ' . $errorCode . ').');
            }
        } catch (GaapseException $e) {
            throw $e;
        } catch (Exception $e) {
            throw new GaapseException("Une erreur est survenue lors de l'ajout de l'application " . $applicationCode . (Helper::isDebugEnabled() ? ' : ' . $e->getMessage() : '.'), $e->getCode(), $e);
        }

        return $isSynced;
    }

    /**
     * Edit an application in LDAP.
     *
     * @param Application $application The application to update
     *
     * @return bool True if the application has been updated, false otherwise
     *
     * @throws GaapseException When the application cannot be updated
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    public function updateApplication(Application $application): bool {
        $isSynced        = false;
        $applicationCode = trim($application->getCode());

        $applicationDn = $this->buildApplicationDn($applicationCode);

        try {
            $attributes['businessCategory'] = $application->getName();
            $attributes['description']      = $application->getDescription();
            $results                        = $this->writeToAllLdapServers(
                fn (Connection $connection): bool => $this->updateApplicationOnSingleServer($connection, $applicationDn, $attributes)
            );
            $isSynced = $this->summarizeReplicationResult('update_application ' . $applicationDn, $results);
            if (!$results->anySucceeded()) {
                throw new GaapseException("Une erreur LDAP est survenue lors de la mise à jour de l'application " . $applicationCode . '.');
            }
        } catch (GaapseException $e) {
            throw $e;
        } catch (Exception $e) {
            throw new GaapseException("Une erreur est survenue lors de la mise à jour de l'application " . $applicationCode . (Helper::isDebugEnabled() ? ' : ' . $e->getMessage() : '.'), $e->getCode(), $e);
        }

        return $isSynced;
    }

    /**
     * Delete an application from LDAP.
     *
     * @param Application $application The application to delete
     *
     * @return bool True if the application has been deleted, false otherwise
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    public function deleteApplication(Application $application): bool {
        $isSynced        = false;
        $applicationCode = trim($application->getCode());

        $applicationDn = $this->buildApplicationDn($applicationCode);
        try {
            $results = $this->writeToAllLdapServers(
                fn (Connection $connection): bool => $this->deleteApplicationOnSingleServer($connection, $applicationDn)
            );
            $isSynced = $this->summarizeReplicationResult('delete_application ' . $applicationDn, $results);
            if (!$results->anySucceeded()) {
                throw new GaapseException("Une erreur LDAP est survenue lors de la suppression de l'application " . $applicationCode . '.');
            }
        } catch (GaapseException $e) {
            throw $e;
        } catch (Exception $e) {
            throw new GaapseException("Une erreur est survenue lors de la suppression de l'application " . $applicationCode . (Helper::isDebugEnabled() ? ' : ' . $e->getMessage() : '.'), $e->getCode(), $e);
        }

        return $isSynced;
    }

    /**
     * Get users of an application group from LDAP.
     *
     * @return list<array{login: string, domain: string, dn: string}>
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    public function getUsersByApplication(string $applicationCode): array {
        if (!$this->openLdap($this->ldapServer, $this->ldapLogin, $this->ldapPassword)) {
            throw new GaapseException(LdapConnection::LDAP_CONNECTION_ERROR, StatusCodeInterface::STATUS_INTERNAL_SERVER_ERROR);
        }

        try {
            $filter = sprintf(self::APPLICATION_FILTER_BY_CODE, ldap_escape($applicationCode, '', LDAP_ESCAPE_FILTER));
            $result = $this->search($this->getApplicationsBaseDn(), $filter, ['uniqueMember']);
        } finally {
            $this->closeLdap();
        }

        if (0 === (int) ($result['count'] ?? 0) || !isset($result[0]['uniquemember'])) {
            return [];
        }

        $users       = [];
        $members     = $result[0]['uniquemember'];
        $memberCount = (int) ($members['count'] ?? 0);
        for ($i = 0; $i < $memberCount; ++$i) {
            $memberDn = trim((string) ($members[$i] ?? ''));
            if ('' === $memberDn) {
                continue;
            }

            if ($memberDn === $this->ldapLogin) {
                continue;
            }

            preg_match('/uid=([^,]+)/i', $memberDn, $uidMatches);
            preg_match('/(?:^|,)o=([^,]+)/i', $memberDn, $domainMatches);

            if (!isset($uidMatches[1])) {
                continue;
            }

            $users[] = [
                'login'  => $uidMatches[1],
                'domain' => $domainMatches[1] ?? '',
                'dn'     => $memberDn,
            ];
        }

        usort($users, fn (array $a, array $b): int => strcmp($a['login'], $b['login']));

        return $users;
    }

    /**
     * Add a user to an application group (uniqueMember), equivalent to ldapmodify adding uniqueMember on the group entry.
     *
     * @param string $applicationCode Application group cn
     * @param string $userLogin       Qualified user as login@organization (e.g. x.madiot@admin.gn), matching the user entry DN under ou=users,o=…
     *
     * @throws GaapseException When LDAP fails, the reference is invalid, or the target entry is missing
     */
    public function addUserToApplication(string $applicationCode, string $userLogin): bool {
        $isSynced        = false;
        $applicationCode = trim($applicationCode);
        $userLogin       = trim($userLogin);

        $application = $this->getApplicationByCode($applicationCode);
        if (!$application instanceof Application) {
            throw new GaapseException("Le groupe d'application « " . $applicationCode . " » n'est pas enregistré", StatusCodeInterface::STATUS_NOT_ACCEPTABLE);
        }

        $memberDn = $this->buildUserUniqueMemberDnFromUserLogin($userLogin);
        try {
            if (!$this->openLdap($this->ldapServer, $this->ldapLogin, $this->ldapPassword)) {
                throw new GaapseException(LdapConnection::LDAP_CONNECTION_ERROR, StatusCodeInterface::STATUS_INTERNAL_SERVER_ERROR);
            }

            if (null !== $this->resolveUniqueMemberDn($applicationCode, $userLogin)) {
                throw new GaapseException("L'utilisateur " . $userLogin . " est déjà membre de l'application " . $application->getName(), StatusCodeInterface::STATUS_CONFLICT);
            }
        } finally {
            if (false !== $this->ldapConnection) {
                $this->closeLdap();
            }
        }

        try {
            $applicationDn = $this->buildApplicationDn($applicationCode);
            $results       = $this->writeToAllLdapServers(
                fn (Connection $connection): bool => $this->addUserToApplicationOnSingleServer($connection, $applicationDn, $memberDn)
            );
            $isSynced = $this->summarizeReplicationResult('add_user_to_application ' . $applicationDn . ' ' . $userLogin, $results);
            if (!$results->anySucceeded()) {
                $failedResults = $results->failedResults();
                $firstError    = [] !== $failedResults ? reset($failedResults) : false;
                $errorCode     = false === $firstError ? 0 : $firstError->errno;
                if (LdapErrorCode::ALREADY_EXISTS === $errorCode) {
                    throw new GaapseException("L'utilisateur " . $userLogin . " est déjà membre de l'application " . $application->getName(), StatusCodeInterface::STATUS_CONFLICT);
                }

                if (32 === $errorCode) {
                    throw new GaapseException("L'utilisateur « " . $userLogin . " » est introuvable dans l'annuaire", StatusCodeInterface::STATUS_NOT_FOUND);
                }

                throw new GaapseException("Une erreur LDAP est survenue lors de l'ajout de l'utilisateur " . $userLogin . " à l'application " . $application->getName() . ' (code ' . $errorCode . ')');
            }
        } catch (GaapseException $e) {
            throw $e;
        } catch (Exception $e) {
            throw new GaapseException("Une erreur est survenue lors de l'ajout de l'utilisateur " . $userLogin . " à l'application " . $application->getName() . (Helper::isDebugEnabled() ? ' : ' . $e->getMessage() : '.'), $e->getCode(), $e);
        }

        return $isSynced;
    }

    /**
     * Remove a user from an application group (uniqueMember), equivalent to ldapmodify deleting uniqueMember on the group entry.
     *
     * @param string $applicationCode Application group cn
     * @param string $userLogin       User as login, or login@organization (same format as the users-by-application table)
     *
     * @throws GaapseException When LDAP fails or the user is not a member of the group
     */
    public function removeUserFromApplication(string $applicationCode, string $userLogin): bool {
        $isSynced        = false;
        $applicationCode = trim($applicationCode);
        $userLogin       = trim($userLogin);
        $memberDn        = null;

        try {
            if (!$this->openLdap($this->ldapServer, $this->ldapLogin, $this->ldapPassword)) {
                throw new GaapseException(LdapConnection::LDAP_CONNECTION_ERROR, StatusCodeInterface::STATUS_INTERNAL_SERVER_ERROR);
            }

            $memberDn = $this->resolveUniqueMemberDn($applicationCode, $userLogin);
            if (null === $memberDn) {
                throw new GaapseException("L'utilisateur " . $userLogin . " n'a pas été trouvé dans l'application " . $applicationCode . '.', StatusCodeInterface::STATUS_NOT_FOUND);
            }
        } finally {
            if (false !== $this->ldapConnection) {
                $this->closeLdap();
            }
        }

        try {
            $applicationDn = $this->buildApplicationDn($applicationCode);
            $results       = $this->writeToAllLdapServers(
                fn (Connection $connection): bool => $this->removeUserFromApplicationOnSingleServer($connection, $applicationDn, $memberDn)
            );
            $isSynced = $this->summarizeReplicationResult('remove_user_from_application ' . $applicationDn . ' ' . $userLogin, $results);
            if (!$results->anySucceeded()) {
                $failedResults = $results->failedResults();
                $firstError    = [] !== $failedResults ? reset($failedResults) : false;
                $errorCode     = false === $firstError ? 0 : $firstError->errno;
                if (32 === $errorCode) {
                    throw new GaapseException("L'utilisateur " . $userLogin . " n'a pas été trouvé dans l'application " . $applicationCode . '.', StatusCodeInterface::STATUS_NOT_FOUND);
                }

                throw new GaapseException("Une erreur LDAP est survenue lors du retrait de l'utilisateur " . $userLogin . " de l'application " . $applicationCode . ' (code ' . $errorCode . ').');
            }
        } catch (GaapseException $e) {
            throw $e;
        } catch (Exception $e) {
            throw new GaapseException("Une erreur est survenue lors du retrait de l'utilisateur " . $userLogin . " de l'application " . $applicationCode . (Helper::isDebugEnabled() ? ' : ' . $e->getMessage() : '.'), $e->getCode(), $e);
        }

        return $isSynced;
    }

    /**
     * Build the application DN.
     *
     * @param string $applicationCode The application code
     *
     * @return string The application DN
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    private function buildApplicationDn(string $applicationCode): string {
        return sprintf('cn=%s,%s', ldap_escape($applicationCode, '', LDAP_ESCAPE_DN), $this->getApplicationsBaseDn());
    }

    /**
     * @param array<string, mixed> $entry
     */
    private function addApplicationOnSingleServer(Connection $connection, string $applicationDn, array $entry): bool {
        return ldap_add($connection, $applicationDn, $entry);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function updateApplicationOnSingleServer(Connection $connection, string $applicationDn, array $attributes): bool {
        return ldap_mod_replace($connection, $applicationDn, $attributes);
    }

    private function deleteApplicationOnSingleServer(Connection $connection, string $applicationDn): bool {
        return ldap_delete($connection, $applicationDn);
    }

    private function addUserToApplicationOnSingleServer(Connection $connection, string $applicationDn, string $memberDn): bool {
        return ldap_mod_add($connection, $applicationDn, ['uniqueMember' => $memberDn]);
    }

    private function removeUserFromApplicationOnSingleServer(Connection $connection, string $applicationDn, string $memberDn): bool {
        return ldap_mod_del($connection, $applicationDn, ['uniqueMember' => $memberDn]);
    }

    /**
     * Build uid=…,ou=users,o=…,{LDAP_BASE_DN} from login@organization (same layout as OpenLDAP group uniqueMember values).
     *
     * @throws GaapseException When the string is not login@domain
     */
    private function buildUserUniqueMemberDnFromUserLogin(string $userLogin): string {
        $userLogin = trim($userLogin);
        if (!str_contains($userLogin, '@')) {
            throw new GaapseException("L'identifiant " . $userLogin . ' doit être au format login@domaine.tld.', StatusCodeInterface::STATUS_BAD_REQUEST);
        }

        $parts  = explode('@', strtolower($userLogin), 2);
        $login  = trim($parts[0]);
        $domain = trim($parts[1]);
        if ('' === $login || '' === $domain) {
            throw new GaapseException("L'identifiant " . $userLogin . 'doit être au format login@domaine.tld.', StatusCodeInterface::STATUS_BAD_REQUEST);
        }

        return sprintf(
            'uid=%s,ou=users,o=%s,%s',
            ldap_escape($login, '', LDAP_ESCAPE_DN),
            ldap_escape($domain, '', LDAP_ESCAPE_DN),
            $this->getLdapBaseDn(),
        );
    }

    /**
     * Resolve the exact uniqueMember DN for a user in the application group (requires an open LDAP connection).
     *
     * @param string $userLogin login or login@domain (case-insensitive match)
     *
     * @return string|null The member DN as stored in LDAP, or null if not found
     */
    private function resolveUniqueMemberDn(string $applicationCode, string $userLogin): ?string {
        $resolved = null;
        $filter   = sprintf(self::APPLICATION_FILTER_BY_CODE, ldap_escape($applicationCode, '', LDAP_ESCAPE_FILTER));
        $result   = $this->search($this->getApplicationsBaseDn(), $filter, ['uniqueMember']);

        if ((int) ($result['count'] ?? 0) > 0 && isset($result[0]['uniquemember'])) {
            $members     = $result[0]['uniquemember'];
            $memberCount = (int) ($members['count'] ?? 0);
            $userRefLc   = strtolower($userLogin);
            $wantLogin   = $userRefLc;
            $wantDomain  = null;
            if (str_contains($userRefLc, '@')) {
                [$wantLogin, $wantDomain] = explode('@', $userRefLc, 2);
                $wantLogin                = trim($wantLogin);
                $wantDomain               = trim($wantDomain);
            }

            for ($i = 0; $i < $memberCount && null === $resolved; ++$i) {
                $memberDn = trim((string) ($members[$i] ?? ''));
                if ('' === $memberDn) {
                    continue;
                }

                if ($memberDn === $this->ldapLogin) {
                    continue;
                }

                preg_match('/uid=([^,]+)/i', $memberDn, $uidMatches);
                preg_match('/(?:^|,)o=([^,]+)/i', $memberDn, $domainMatches);
                if (!isset($uidMatches[1])) {
                    continue;
                }

                $login  = strtolower(trim($uidMatches[1]));
                $domain = isset($domainMatches[1]) ? strtolower(trim($domainMatches[1])) : '';

                if ($login === $wantLogin && (null === $wantDomain || $domain === $wantDomain)) {
                    $resolved = $memberDn;
                }
            }
        }

        return $resolved;
    }

    /**
     * Get the number of users in an application.
     *
     * @param array<string, mixed> $entry The application entry
     *
     * @return int The number of users
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    private function getApplicationUsersCount(array $entry): int {
        $numberOfUsers = (int) ($entry['uniquemember']['count'] ?? 0);
        if ($numberOfUsers <= 0 || !isset($entry['uniquemember']) || !is_array($entry['uniquemember'])) {
            return 0;
        }

        for ($i = 0; $i < $numberOfUsers; ++$i) {
            if (($entry['uniquemember'][$i] ?? null) === $this->ldapLogin) {
                --$numberOfUsers;
                break;
            }
        }

        return max(0, $numberOfUsers);
    }

    /**
     * Get an application from its LDAP entry.
     *
     * @param array<string, mixed> $entry The application entry
     *
     * @return Application|null The application
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    private function getApplicationFromLdapEntry(array $entry): ?Application {
        if (!isset($entry['cn'][0]) || '' === trim((string) $entry['cn'][0])) {
            return null;
        }

        $application = new Application();
        $application->setCode(trim((string) $entry['cn'][0]));
        $application->setName(trim((string) ($entry['businesscategory'][0] ?? '')));
        $application->setDescription(trim((string) ($entry['description'][0] ?? '')));
        $application->setNumberOfUsers($this->getApplicationUsersCount($entry));

        return $application;
    }
}
