<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Lib;

use DateTimeImmutable;
use Exception;
use finfo;
use Gaapse\App\Settings\SettingsInterface;
use Gaapse\Entity\Activity;
use Gaapse\Entity\Enum\AccountType;
use Gaapse\Entity\Enum\ActivityStatus;
use Gaapse\Entity\Enum\Rank;
use Gaapse\Entity\Exception\GaapseException;
use Gaapse\Entity\Exception\UserAlreadyExistsException;
use Gaapse\Entity\User;
use Gaapse\Lib\Cache\AppTagAwareCachePoolInterface;
use Gaapse\Service\GemelService;
use Gaapse\Service\UserActivityService;
use Gaapse\Service\UserService;
use Gaapse\Utils\CacheUtils;
use Gaapse\Utils\KeycloakUtils;
use Gaapse\Utils\LdapTimestampUtils;
use Gaapse\Utils\StringUtils;
use LDAP\Connection;
use Predis\Client;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use SensitiveParameter;
use Symfony\Contracts\Cache\ItemInterface;
use Throwable;

/**
 * DAO class for treatments user for LDAP.
 *
 * @package Gaapse\Lib
 *
 * @author  Alexis ZUCHER <a.zucher@girondenumerique.fr>
 */
class UserDAO extends LdapConnection {
    public const string COMMA_LDAP_DOMAIN = ',ou=users,o=';

    public const string LDAP_DOMAIN = 'ou=users,o=';

    public const string REDIS_SLAPD_LAST_BIND_KEY = 'SlapdLastBind';

    public const string REDIS_SLAPD_ACTIVITY_KEY = 'SlapdActivity';

    private readonly Client $redisLdap;

    private readonly string $binDir;

    private readonly ApplicationDAO $applicationDao;

    /**
     * Constructor UserDAO.
     */
    public function __construct(
        RedisConnection $redisConnection,
        LoggerInterface $logger,
        ContainerInterface $container,
        private ?User $currentLoggedInUser,
        SettingsInterface $settings,
        private readonly KeycloakUtils $keycloakUtils,
        private readonly AppTagAwareCachePoolInterface $cache,
        private readonly UserService $userService,
        private readonly UserActivityService $userActivityService,
    ) {
        parent::__construct($settings, $logger);
        $this->redisLdap      = $redisConnection->getRedisLdap();
        $this->binDir         = $settings->get('app.bin_dir');
        $this->applicationDao = $container->get(ApplicationDAO::class);
    }

    public function setCurrentLoggedInUser(User $currentLoggedInUser): void {
        if ($this->isCli() && !$this->currentLoggedInUser) {
            $this->currentLoggedInUser = $currentLoggedInUser;
        }
    }

    /**
     * Function to save user activity in Redis database.
     *
     * @param User $user     User with his activity status
     * @param bool $flagOnly Flag to save a warning advertisement date
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    public function saveActivity(User $user, ?bool $flagOnly = true): bool {
        if (!$flagOnly) {
            $user->getActivity()->setWarningDate(new DateTimeImmutable('now'));
        } else {
            $user->getActivity()->setWarningDate(null);
        }

        $this->redisLdap->hset(self::REDIS_SLAPD_ACTIVITY_KEY, $user->getFullyQualifiedLogin(), json_encode($user->getActivity(), JSON_PRETTY_PRINT));

        return true;
    }

    /**
     * Function to get user activity from Redis database.
     *
     * @param User $user user object
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    public function getActivityByUser(User $user): ?Activity {
        $data = $this->redisLdap->hget(self::REDIS_SLAPD_ACTIVITY_KEY, $user->getFullyQualifiedLogin());
        if (empty($data)) {
            return null;
        }

        $activity = \json_decode($data);

        return new Activity(
            ActivityStatus::from($activity->status),
            (isset($activity->warningDate) && '' !== $activity->warningDate) ? DateTimeImmutable::createFromFormat(DateTimeImmutable::ATOM, $activity->warningDate) : null
        );
    }

    /**
     * Function to search a user in LDAP, use for authentication.
     *
     * @param string $organizationName Organization name in which user must be find
     * @param string $login            User login
     * @param string $password         User password
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     */
    public function authenticateUser(string $organizationName, string $login, #[SensitiveParameter] string $password): ?User {
        $user = null;
        if ($this->openLdap($this->ldapServer, 'uid=' . $login . self::COMMA_LDAP_DOMAIN . $organizationName . $this->getLdapGlobalSuffix(), $password)) {
            // Get user informations
            $attributes = $this->appendLastbindAttribute(['uid', 'sn', 'givenname', 'uidnumber', 'mail', 'description', 'employeetype', 'title']);

            $informationsUser = $this->search(self::LDAP_DOMAIN . $organizationName . $this->getLdapGlobalSuffix(), 'uid=' . $login, $attributes);
            if (1 == $informationsUser['count']) {
                $user = new User($informationsUser[0]['givenname'][0], $informationsUser[0]['sn'][0], $informationsUser[0]['uid'][0], $informationsUser[0]['mail'][0]);
                $user->setId((int) $informationsUser[0]['uidnumber'][0]);
                $user->setOrganizationName($organizationName);

                $this->userService->setUserRank($user, (string) $informationsUser[0]['employeetype'][0]);

                if (isset($informationsUser[0]['description'][0])) {
                    $user->setDescription($informationsUser[0]['description'][0]);
                } else {
                    $user->setDescription('-');
                }

                $this->setUserAccountType($user, $informationsUser[0]['title'][0]);
                $this->applyLastConnectionFromLdap($user, $informationsUser[0]);
            }

            $this->closeLdap();
        }

        return $user;
    }

    /**
     * Function to get a user in LDAP with a login.
     *
     * @param string $organizationName Organization name
     * @param string $login            User login
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     */
    public function getUser(string $organizationName, string $login): ?User {
        $user = null;
        $this->openLdap($this->ldapServer, $this->ldapLogin, $this->ldapPassword);

        $attributes = $this->appendLastbindAttribute(['uid', 'sn', 'givenname', 'uidnumber', 'mail', 'description', 'employeetype', 'mobile', 'telephonenumber', 'title']);

        $informationsUser = $this->search(self::LDAP_DOMAIN . $organizationName . $this->getLdapGlobalSuffix(), 'uid=' . $login, $attributes);
        if ($informationsUser && isset($informationsUser['count']) && 1 == $informationsUser['count']) {
            $user = new User($informationsUser[0]['givenname'][0], $informationsUser[0]['sn'][0], $informationsUser[0]['uid'][0], $informationsUser[0]['mail'][0]);
            $user->setId((int) $informationsUser[0]['uidnumber'][0]);
            $user->setOrganizationName($organizationName);

            $this->userService->setUserRank($user, (string) $informationsUser[0]['employeetype'][0]);

            if (isset($informationsUser[0]['description'][0])) {
                $user->setDescription($informationsUser[0]['description'][0]);
            } else {
                $user->setDescription('-');
            }

            if (isset($informationsUser[0]['mobile'][0])) {
                $user->setMobilePhone($informationsUser[0]['mobile'][0]);
            } else {
                $user->setMobilePhone('');
            }

            if (isset($informationsUser[0]['telephonenumber'][0]) && intval($informationsUser[0]['telephonenumber'][0])) {
                $user->setTelephoneNumber($informationsUser[0]['telephonenumber'][0]);
            } else {
                $user->setTelephoneNumber('');
            }

            $this->applyLastConnectionFromLdap($user, $informationsUser[0]);
        }

        $this->closeLdap();

        return $user;
    }

    /**
     * Function to add user to an organization in LDAP.
     *
     * @param string $organizationName Organization name in which user must be created
     * @param User   $user             User with informations
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     *
     * @throws GaapseException when user already exists
     */
    public function addUser(string $organizationName, User $user): bool {
        if (is_null($this->getUser($organizationName, $user->getLogin()))) {
            // throws GaapseException if login or email is invalid before saving it in ldap.
            $this->validateUserLogin($user);
            $this->validateUserEmail($user);

            // LDAP structure preparation
            $ldapMemberInfo = [];
            // Classes
            $ldapMemberInfo['objectClass'][0] = 'top';
            $ldapMemberInfo['objectClass'][1] = 'person';
            $ldapMemberInfo['objectClass'][2] = 'inetOrgPerson';
            $ldapMemberInfo['objectClass'][3] = 'organizationalPerson';
            $ldapMemberInfo['objectClass'][4] = 'posixAccount';
            $ldapMemberInfo['objectClass'][5] = 'shadowAccount';
            if ($this->useLdapSamba()) {
                $ldapMemberInfo['objectClass'][6] = 'sambaSamAccount';
            }

            // Data preparation
            $ldapMemberInfo['uid']       = trim($user->getLogin());
            $ldapMemberInfo['sn']        = trim($user->getLastname());
            $ldapMemberInfo['givenName'] = trim($user->getFirstname());

            // telephone number can't be empty on add
            $ldapMemberInfo['telephonenumber'] = '0000000000';
            if (0 !== intval($user->getTelephoneNumber())) {
                $ldapMemberInfo['telephonenumber'] = trim((string) $user->getTelephoneNumber());
            }

            if (!in_array($user->getMobilePhone(), [null, '', '0'], true)) {
                $ldapMemberInfo['mobile'] = $user->getMobilePhone();
            }

            $ldapMemberInfo['mail'] = $user->getEmail();

            // This postOfficeBox attribute is used as "Username LDAP attribute" in Keycloak for SSO connexion
            // It must be unique thoughout all organizations
            $ldapMemberInfo['postOfficeBox'] = trim($user->getLogin()) . '@' . trim($organizationName);

            // Initialization of privilege
            $ldapMemberInfo['description'] = $user->getDescription();

            $ldapMemberInfo['userPassword'] = StringUtils::hashPasswordWithSalt($user->getPassword());
            if ($this->useLdapSamba()) {
                $ldapMemberInfo['sambaNTPassword'] = StringUtils::hashSambaNtPassword($user->getPassword());
                $ldapMemberInfo['sambaPwdLastSet'] = date('U');
            }

            if (Rank::ADMINGN === $user->getRank()) {
                $ldapMemberInfo['employeeType'] = 2;
            } elseif (Rank::ADMIN === $user->getRank()) {
                $ldapMemberInfo['employeeType'] = 1;
            } else {
                $ldapMemberInfo['employeeType'] = 0;
            }

            $accountType = $user->getAccountType();
            if ($accountType instanceof AccountType) {
                $ldapMemberInfo['title'] = $accountType->name;
            }

            $ldapMemberInfo['displayName'] = $user->getLastname() . ' ' . $user->getFirstname();
            $ldapMemberInfo['gecos']       = StringUtils::deleteAccents($ldapMemberInfo['displayName']);

            $ldapMemberInfo['uidNumber']     = $this->getNextUID();
            $ldapMemberInfo['gidNumber']     = '100';
            $ldapMemberInfo['loginShell']    = '/sbin/nologin';
            $ldapMemberInfo['homeDirectory'] = '/home/' . strtr($organizationName, '.', '_') . '/' . $user->getLogin();
            $ldapMemberInfo['cn']            = trim($user->getLogin());
            if ($this->useLdapSamba()) {
                $ldapMemberInfo['sambaSID'] = StringUtils::generateSambaID($organizationName, $ldapMemberInfo['uidNumber']);
            }

            $userDn  = 'uid=' . $user->getLogin() . self::COMMA_LDAP_DOMAIN . $organizationName . $this->getLdapGlobalSuffix();
            $results = $this->writeToAllLdapServers(
                fn (Connection $connection): bool => $this->addUserOnSingleServer($connection, $userDn, $ldapMemberInfo)
            );
            $isSynced = $this->summarizeReplicationResult('add_user ' . $userDn, $results);

            if (!$results->anySucceeded()) {
                throw new GaapseException("Une erreur est survenue lors de la cr&eacute;ation de l'utilisateur " . $user->getLogin());
            }

            // After user in LDAPS, activate mailbox
            if ($user->getMailboxStatus()) {
                $this->activateMailbox($organizationName, trim($user->getLogin()));
            }

            $this->invalidateOrganizationUserCache($organizationName, $user->getLogin());

            return $isSynced;
        }

        throw new UserAlreadyExistsException($user->getLogin(), $organizationName, $user->getFirstname(), $user->getLastname());
    }

    /**
     * Function to get the logins of the users in an organization in LDAP.
     * Used specifically in ManageOpenLdap command to iterate over the logins to delete them from a given ldap server.
     *
     * @param string      $organizationName Organization name
     * @param string|null $server           Ldap server
     *
     * @return list<string>
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function getLdapUsersLogins(string $organizationName, ?string $server = null): array {
        $server ??= $this->ldapServer;
        $this->openLdap($server, $this->ldapLogin, $this->ldapPassword);
        $ldapUsers = $this->search(self::LDAP_DOMAIN . $organizationName . $this->getLdapGlobalSuffix(), 'uid=*', ['uid']);
        $this->closeLdap();
        $ldapUserLogins = array_map(fn (mixed $item): false|string => $item['uid'][0] ?? false, $ldapUsers);
        $filtered       = array_filter($ldapUserLogins);

        return array_values($filtered);
    }

    /**
     * Function to get users from an organization in LDAP.
     *
     * @param string $organizationName Organization name
     *
     * @return list<User>
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     */
    public function getUsersByOrganization(string $organizationName): array {
        return $this->cache->get($organizationName . '_all_users', function (ItemInterface $organizationCacheItem) use ($organizationName): array {
            $this->logger->debug('Renerating cache for  all users for organization ' . $organizationName);
            $organizationCacheItem->expiresAfter(3600);

            // Get list of mailboxes active
            $mailboxesActive = GemelService::getActiveMailboxes($organizationName);
            // Flip to convert in_array to hash-map based lookup for performance.
            $flippedMailboxesActive = array_flip($mailboxesActive);

            $usersLastConnections = [];
            $usersActivities      = [];
            if (!$this->useLdapLastbind()) {
                $usersLastConnections = $this->getSlapdLastBindsByOrganizationMatch($organizationName);
                $usersActivities      = $this->getSlapdActivityByOrganizationMatch($organizationName);
            }

            $array = [];
            $this->openLdap($this->ldapServer, $this->ldapLogin, $this->ldapPassword);
            $attributes = $this->appendLastbindAttribute(['uid', 'sn', 'givenname', 'uidnumber', 'mail', 'description', 'employeetype', 'mobile', 'telephonenumber', 'title']);

            $ldapUsers = $this->search(self::LDAP_DOMAIN . $organizationName . $this->getLdapGlobalSuffix(), 'uid=*', $attributes);
            $this->closeLdap();
            unset($ldapUsers['count']);
            foreach ($ldapUsers as $ldapUser) {
                $dn                      = $ldapUser['dn'];
                $shortUserLogin          = strtolower(trim((string) $ldapUser['uid'][0]));
                $userFullyQualifiedLogin = $shortUserLogin . '@' . $organizationName;

                $lastConnectionTimestamp = null;
                $userActivity            = null;
                $appliedFromLdap         = false;

                $user = $this->cache->withSubNamespace($organizationName)->get(
                    CacheUtils::normalizeCacheKey($shortUserLogin),
                    function (ItemInterface $userCacheItem) use ($ldapUser, $organizationName, $userFullyQualifiedLogin): User {
                        $this->logger->debug('Renerating cache for user ' . $userFullyQualifiedLogin);
                        $userCacheItem->expiresAfter(3600);

                        $user = new User($ldapUser['givenname'][0], $ldapUser['sn'][0], $ldapUser['uid'][0], $ldapUser['mail'][0]);
                        $user->setId((int) $ldapUser['uidnumber'][0]);
                        $user->setOrganizationName($organizationName);
                        if (isset($ldapUser['description'])) {
                            $user->setDescription($ldapUser['description'][0]);
                        } else {
                            $user->setDescription('-');
                        }

                        $this->userService->setUserRank($user, (string) $ldapUser['employeetype'][0]);

                        $accountTypeKeyFromLdap = $ldapUser['title'][0] ?? '';
                        $this->setUserAccountType($user, $accountTypeKeyFromLdap);

                        if (isset($ldapUser['mobile'][0])) {
                            $user->setMobilePhone($ldapUser['mobile'][0]);
                        }

                        if (isset($ldapUser['telephonenumber'][0]) && intval($ldapUser['telephonenumber'][0])) {
                            $user->setTelephoneNumber($ldapUser['telephonenumber'][0]);
                        }

                        return $user;
                    }
                );

                if ($this->useLdapLastbind()) {
                    $appliedFromLdap = $this->applyLastConnectionFromLdap($user, $ldapUser);
                }

                if (!$appliedFromLdap) {
                    $lastConnectionTimestamp = $usersLastConnections[$dn] ?? null;
                    $userActivity            = $usersActivities[$userFullyQualifiedLogin] ?? null;

                    if ($lastConnectionTimestamp) {
                        $user->setLastConnection(
                            DateTimeImmutable::createFromFormat('U', (string) (int) $lastConnectionTimestamp),
                        );
                    }

                    $user->setActivity($userActivity);
                }

                // User mailbox
                $user->setMailboxStatus(isset($flippedMailboxesActive[$user->getLogin()]));

                $user->setApplicationsArray($this->applicationDao->getApplicationsForUser($user->getFullyQualifiedLogin()));

                $array[] = $user;
            }

            return $array;
        });
    }

    /**
     * Function to get the last binds of the users in an organization in Redis.
     * Used to optimize the loading of lastConnection timestamps for users in an organization.
     * instead of looping over the users in the organization and getting the lastConnection timestamp for each user.
     *
     * @param string $organizationName Organization name
     *
     * @return array<string, int>
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    private function getSlapdLastBindsByOrganizationMatch(string $organizationName): array {
        $cursor             = 0; // Start with cursor 0
        $filteredTimestamps = [];

        $hscanOptions = [
            'MATCH' => 'uid=*' . self::COMMA_LDAP_DOMAIN . $organizationName . $this->getLdapGlobalSuffix(),
            'COUNT' => 100,
        ];

        do {
            // Use HSCAN to fetch a chunk of the hash
            $result  = $this->redisLdap->hscan(self::REDIS_SLAPD_LAST_BIND_KEY, $cursor, $hscanOptions);
            $cursor  = (int) $result[0]; // Update cursor for the next iteration
            $entries = $result[1]; // Current chunk of key-value pairs

            $filteredTimestamps = array_merge($filteredTimestamps, $entries);
        } while (0 !== $cursor); // Loop until cursor returns to 0

        // $filteredTimestamps now contains all lastBindTimestamp for the given organization
        return $filteredTimestamps;
    }

    /**
     * Append configured lastbind attribute when LDAP_USE_LASTBIND is enabled.
     *
     * @param list<string> $attributes
     *
     * @return list<string>
     */
    private function appendLastbindAttribute(array $attributes): array {
        if ($this->useLdapLastbind()) {
            $attributes[] = $this->getLastbindAttribute();
        }

        return $attributes;
    }

    /**
     * Set lastConnection and activity from LDAP lastbind attribute when enabled and parse succeeds.
     *
     * @param array<string, mixed> $ldapEntry
     */
    private function applyLastConnectionFromLdap(User $user, array $ldapEntry): bool {
        if (!$this->useLdapLastbind()) {
            return false;
        }

        $attributeKey = strtolower($this->getLastbindAttribute());
        if (!isset($ldapEntry[$attributeKey][0])) {
            return false;
        }

        $lastConnectionTimestamp = LdapTimestampUtils::parseGeneralizedTimeToUnix((string) $ldapEntry[$attributeKey][0]);
        if (null === $lastConnectionTimestamp) {
            $this->logger->warning('Failed to parse LDAP lastbind timestamp', [
                'attribute' => $this->getLastbindAttribute(),
                'value'     => $ldapEntry[$attributeKey][0] ?? null,
            ]);

            return false;
        }

        $lastConnectionDateTime = DateTimeImmutable::createFromFormat('U', (string) $lastConnectionTimestamp);
        if (false === $lastConnectionDateTime) {
            return false;
        }

        $user->setLastConnection($lastConnectionDateTime);

        $activityStatus = $this->userActivityService->resolveStatus(
            $lastConnectionDateTime,
            (int) ($this->settings->get('inactivity.short_time') ?? 2),
            (int) ($this->settings->get('inactivity.long_time') ?? 6),
        );

        $user->setActivity(new Activity($activityStatus));

        return true;
    }

    /**
     * Function to get slapd activity records for users in an organization from Redis.
     *
     * @param string $organizationName Organization name
     *
     * @return array<string, ?Activity>
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    private function getSlapdActivityByOrganizationMatch(string $organizationName): array {
        $cursor             = 0; // Start with cursor 0
        $filteredActivities = [];

        $hscanOptions = [
            'MATCH' => '*' . $organizationName,
            'COUNT' => 100,
        ];

        do {
            // Use HSCAN to fetch a chunk of the hash
            $result  = $this->redisLdap->hscan(self::REDIS_SLAPD_ACTIVITY_KEY, $cursor, $hscanOptions);
            $cursor  = (int) $result[0]; // Update cursor for the next iteration
            $entries = $result[1]; // Current chunk of key-value pairs

            foreach ($entries as $key => $entry) {
                try {
                    $activity                 = \json_decode((string) $entry, false, 10);
                    $filteredActivities[$key] = new Activity(
                        ActivityStatus::from($activity->status),
                        (isset($activity->warningDate) && '' !== $activity->warningDate) ? DateTimeImmutable::createFromFormat(DateTimeImmutable::ATOM, $activity->warningDate) : null
                    );
                } catch (Throwable $e) {
                    $this->logger->error(
                        'Error decoding activity for {key} : {message} {eol} Raw entry: {entry}',
                        [
                            'key'     => $key,
                            'message' => $e->getMessage(),
                            'eol'     => PHP_EOL,
                            'entry'   => $entry,
                        ]
                    );
                }
            }
        } while (0 !== $cursor); // Loop until cursor returns to 0

        // $filteredActivities now contains all activities for the given user fully qualified login
        return $filteredActivities;
    }

    /**
     * Function to get info like uid, gecos, home directory from a user in LDAP with a login.
     *
     * @param User $user User object
     *
     * @return array<string, mixed>
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     */
    public function getUserAdvancedSettings(User $user): array {
        $arraySettings = [];
        $this->openLdap($this->ldapServer, $this->ldapLogin, $this->ldapPassword);
        // Get user informations
        $informationsUser = $this->search(self::LDAP_DOMAIN . $user->getOrganizationName() . $this->getLdapGlobalSuffix(), 'uid=' . $user->getLogin());
        if (1 == $informationsUser['count']) {
            $arraySettings['uidnumber']     = $informationsUser[0]['uidnumber'][0];
            $arraySettings['gecos']         = $informationsUser[0]['gecos'][0];
            $arraySettings['homedirectory'] = $informationsUser[0]['homedirectory'][0];
            $arraySettings['loginshell']    = $informationsUser[0]['loginshell'][0];
            $arraySettings['gidnumber']     = $informationsUser[0]['gidnumber'][0];

            $arraySettings['telephonenumber'] = '';
            if (isset($informationsUser[0]['telephonenumber'][0])) {
                // because in ldap, sometimes telephonenumber equals 0000000000 when empty
                $arraySettings['telephonenumber'] = 0 !== intval($informationsUser[0]['telephonenumber'][0]) ? $informationsUser[0]['telephonenumber'][0] : '';
            }
        }

        $this->closeLdap();

        return $arraySettings;
    }

    /**
     * Function to get mobilephone and image signaturefrom a user in LDAP with a login.
     *
     * @param User $user User object
     *
     * @return array<string, mixed>
     *
     * @author Daniel ROCHE <d.roche@girondenumerique.fr>
     */
    public function getUserSignatureInfos(User $user): array {
        $signInfos = [];
        $this->openLdap($this->ldapServer, $this->ldapLogin, $this->ldapPassword);
        // Get user informations
        $informationsUser = $this->search(self::LDAP_DOMAIN . $user->getOrganizationName() . $this->getLdapGlobalSuffix(), 'uid=' . $user->getLogin());
        if (1 == $informationsUser['count']) {
            $signInfos['mobile'] = '';
            if (isset($informationsUser[0]['mobile'][0])) {
                $signInfos['mobile'] = $informationsUser[0]['mobile'][0];
            }

            if (isset($informationsUser[0]['jpegphoto'][0])) {
                $finfo                       = new finfo(FILEINFO_MIME_TYPE);
                $mime_type                   = $finfo->buffer($informationsUser[0]['jpegphoto'][0]);
                $signInfos['mimetype']       = $mime_type;
                $signInfos['imageSignature'] = base64_encode($informationsUser[0]['jpegphoto'][0]);
            } else {
                $signInfos['imageSignature'] = false;
            }
        }

        $this->closeLdap();

        return $signInfos;
    }

    /**
     * Function to get number of users from an organization in LDAP.
     *
     * We don't $this->openLdap and $this->closeLdap inside this function
     * anymore, because it is used in a huge foreach to populate organizations.
     * Instead, in OrganizationDAO::getOrganizations we openLdap before the
     * foreach and closeLdap after the loop.
     *
     * @param string $organizationName Organization name
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     */
    public function getNumberOfUsers(string $organizationName): int {
        $usersCount = $this->search(self::LDAP_DOMAIN . $organizationName . $this->getLdapGlobalSuffix(), 'uid=*');

        return $usersCount['count'];
    }

    /**
     * Function to get number of admins from an organization in LDAP.
     *
     * We don't $this->openLdap and $this->closeLdap inside this function
     * anymore, because it is used in a huge foreach to populate organizations.
     * Instead, in OrganizationDAO::getOrganizations we openLdap before the
     * foreach and closeLdap after the loop.
     *
     * @param string $organizationName Organization name
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     */
    public function getNumberOfAdmins(string $organizationName): int {
        $adminsCount = $this->search(self::LDAP_DOMAIN . $organizationName . $this->getLdapGlobalSuffix(), '(&(employeeType=1)(!(uid=admingn)))');

        return $adminsCount['count'];
    }

    /**
     * Function to get number of deactivated users from an organization in LDAP.
     *
     * Deactivated users are identified through the `givenName` attribute prefix
     * (`User::DEACTIVATED_PREFIX`, i.e. "Desactive_").
     *
     * We don't $this->openLdap and $this->closeLdap inside this function
     * anymore, because it is used in OrganizationDAO::getOrganizationByName
     * after LDAP has been opened there.
     *
     * @param string $organizationName Organization name
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function getNumberOfDeactivatedUsers(string $organizationName): int {
        $deactivatedUsersCount = $this->search(
            self::LDAP_DOMAIN . $organizationName . $this->getLdapGlobalSuffix(),
            '(&(uid=*)(givenName=' . User::DEACTIVATED_PREFIX . '*))'
        );

        return $deactivatedUsersCount['count'];
    }

    /**
     * Optimized batch alternative to N×getNumberOfUsers + N×getNumberOfAdmins.
     * Requires LDAP to be already open (same pattern as getNumberOfUsers/getNumberOfAdmins).
     * Returns user, admin and deactivated counts per organization.
     *
     * Deactivated users are identified through the `givenName` attribute prefix
     * (`User::DEACTIVATED_PREFIX`, i.e. "Desactive_").
     *
     * @return array<string, array{users: int, admins: int, deactivatedUsers: int}> Map of organization name => [users, admins, deactivatedUsers]
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function getUserAndAdminCountsByOrganization(): array {
        $this->openLdap($this->ldapServer, $this->ldapLogin, $this->ldapPassword);

        $baseDn      = $this->getLdapBaseDn();
        $countsByOrg = [];

        // Optimization: single search at base for all users (request only dn) instead of one search per org.

        $usersResult = $this->search($baseDn, '(uid=*)', ['dn']);

        $usersByOrg = [];
        $count      = $usersResult['count'] ?? 0;
        for ($i = 0; $i < $count; ++$i) {
            $entry = $usersResult[$i] ?? null;
            if (!$entry) {
                continue;
            }

            if (!isset($entry['dn'])) {
                continue;
            }

            $orgName = $this->extractOrganizationNameFromDn($entry['dn']);
            if (null !== $orgName) {
                $usersByOrg[$orgName] = ($usersByOrg[$orgName] ?? 0) + 1;
            }
        }

        foreach ($usersByOrg as $org => $c) {
            $countsByOrg[$org] = ['users' => $c, 'admins' => 0, 'deactivatedUsers' => 0];
        }

        // Optimization: single search at base for all admins (request only dn) instead of one search per org.
        $adminsResult = $this->search($baseDn, '(&(employeeType=1)(!(uid=admingn)))', ['dn']);
        $count        = $adminsResult['count'] ?? 0;
        for ($i = 0; $i < $count; ++$i) {
            $entry = $adminsResult[$i] ?? null;
            if (!$entry) {
                continue;
            }

            if (!isset($entry['dn'])) {
                continue;
            }

            $orgName = $this->extractOrganizationNameFromDn($entry['dn']);
            if (null !== $orgName) {
                $countsByOrg[$orgName] ??= ['users' => 0, 'admins' => 0, 'deactivatedUsers' => 0];

                ++$countsByOrg[$orgName]['admins'];
            }
        }

        // Optimization: single search at base for all deactivated users (request only dn).
        $deactivatedResult = $this->search(
            $baseDn,
            '(&(uid=*)(givenName=' . User::DEACTIVATED_PREFIX . '*))',
            ['dn']
        );

        $count = $deactivatedResult['count'] ?? 0;
        for ($i = 0; $i < $count; ++$i) {
            $entry = $deactivatedResult[$i] ?? null;
            if (!$entry) {
                continue;
            }

            if (!isset($entry['dn'])) {
                continue;
            }

            $orgName = $this->extractOrganizationNameFromDn($entry['dn']);
            if (null !== $orgName) {
                $countsByOrg[$orgName] ??= ['users' => 0, 'admins' => 0, 'deactivatedUsers' => 0];

                ++$countsByOrg[$orgName]['deactivatedUsers'];
            }
        }

        $this->closeLdap();

        return $countsByOrg;
    }

    /**
     * Extract organization name from LDAP DN (e.g. "uid=x,ou=users,o=OrgName,dc=…" → "OrgName").
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    private function extractOrganizationNameFromDn(string $dn): ?string {
        $parts = explode(',', $dn);
        foreach ($parts as $part) {
            $part = trim($part);
            if (str_starts_with($part, 'o=')) {
                return substr($part, 2);
            }
        }

        return null;
    }

    /**
     * Function to update user informations.
     *
     * @param string $organizationName Organization name
     * @param User   $user             User with informations
     */
    public function updateUser(string $organizationName, User $user): bool {
        $fieldsToRemove = [];

        $infosUser              = [];
        $infosUser['givenName'] = $user->getFirstname();
        $infosUser['sn']        = $user->getLastname();
        $infosUser['mail']      = $user->getEmail();
        if (!in_array($user->getPassword(), [null, '', '0'], true)) {
            $infosUser['userPassword'] = StringUtils::hashPasswordWithSalt($user->getPassword());
            if ($this->useLdapSamba()) {
                $infosUser['sambaNTPassword'] = StringUtils::hashSambaNtPassword($user->getPassword());
                $infosUser['sambaPwdLastSet'] = date('U');
            }
        }

        $infosUser['displayName'] = $user->getLastname() . ' ' . $user->getFirstname();
        $infosUser['gecos']       = StringUtils::deleteAccents($infosUser['displayName']);

        $infosUser['employeeType'] = $this->computeLdapEmployeeTypeValue($user);

        $accountType = $user->getAccountType();
        if ($accountType instanceof AccountType) {
            $infosUser['title'] = $accountType->name;
        }

        if (!in_array($user->getMobilePhone(), [null, '', '0'], true)) {
            $infosUser['mobile'] = $user->getMobilePhone();
        } else {
            $fieldsToRemove['mobile'] = [];
        }

        if (!in_array($user->getTelephoneNumber(), [null, '', '0'], true)) {
            $infosUser['telephonenumber'] = $user->getTelephoneNumber();
        } else {
            $fieldsToRemove['telephonenumber'] = [];
        }

        if (!in_array($user->getImageSignature(), [null, '', '0'], true)) {
            if ('signature-delete' === $user->getImageSignature()) {
                $fieldsToRemove['jpegphoto'] = [];
            } else {
                $infosUser['jpegphoto'] = $user->getImageSignature();
            }
        }

        // Initialization of privilege
        $infosUser['description'] = $user->getDescription();

        $userDn  = 'uid=' . $user->getLogin() . self::COMMA_LDAP_DOMAIN . $organizationName . $this->getLdapGlobalSuffix();
        $results = $this->writeToAllLdapServers(
            fn (Connection $connection): bool => $this->updateUserOnSingleServer($connection, $userDn, $infosUser, $fieldsToRemove)
        );

        $this->invalidateOrganizationUserCache($organizationName, $user->getLogin());
        // clear Keycloak Users cache
        $this->keycloakUtils->clearUsersCache();

        // Activate mailbox
        if ($user->getMailboxStatus()) {
            $this->activateMailbox($organizationName, trim($user->getLogin()));
        }

        $isSynced = $this->summarizeReplicationResult('update_user ' . $userDn, $results);
        if (!$results->anySucceeded()) {
            throw new GaapseException("Une erreur est survenue lors de la mise &agrave; jour de l'utilisateur " . $user->getLogin());
        }

        return $isSynced;
    }

    /**
     * Function to update user's password on every applications.
     *
     * @param string $organizationName Organization name
     * @param        $login            User login
     * @param        $password         User password
     *
     * @return array<string, list<array<string, string>>>
     */
    public function updatePasswordInExternalApplications(string $organizationName, string $login, #[SensitiveParameter] string $password): array {
        $output        = null;
        $result_code   = null;
        $commandString = sprintf(
            'php %s/console.php UpdatePassword -d %s -l %s -p %s',
            $this->binDir,
            escapeshellarg($organizationName),
            escapeshellarg($login),
            escapeshellarg($password)
        );

        \exec($commandString, $output, $result_code);

        $apps = [];
        foreach ($output as $outputLine) {
            if (str_starts_with($outputLine, 'UpdatePasswordMessage#')) {
                [$app, $status, $message] = explode('|', str_replace('UpdatePasswordMessage#', '', $outputLine));
                $apps[$app][]             = ['status' => $status, 'message' => $message];
            }
        }

        return $apps;
    }

    /**
     * Function to deactivate an user with optional programming.
     *
     * @param string $organizationName Organization name
     * @param string $login            User login
     * @param string $date             Programming for the deactivation
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     *
     * @throws GaapseException
     */
    public function deactivateUser(string $organizationName, string $login, bool $disableMailbox = false, ?string $date = null): bool {
        if (is_null($date)) {
            $user = $this->getUser($organizationName, $login);
            $user->setFirstname(User::DEACTIVATED_PREFIX . $user->getFirstname());
            $user->setPassword(StringUtils::generateRandomPassword(64));

            if ($this->updateUser($organizationName, $user)) {
                if ($disableMailbox) {
                    // Deactivate user mailbox
                    $mailboxesActive = GemelService::getActiveMailboxes($organizationName);
                    if (
                        in_array($login, $mailboxesActive)
                        && !$this->deactivateMailbox($organizationName, $login)
                    ) {
                        throw new GaapseException("Une erreur est survenue lors de la d&eacute;sactivation de la bo&icirc;te mail de l'utilisateur " . $login . ". Le mot de passe de l'utilisateur a cependant &eacute;t&eacute; chang&eacute;");
                    }
                }

                return true;
            }

            return false;
        }

        $executor      = $this->currentLoggedInUser;
        $programmedKey = $login . '@' . $organizationName . '|' . $executor->getLogin() . '@' . $executor->getOrganizationName() . '|' . (int) $disableMailbox;

        return 1 == $this->redisLdap->hset('deactivateUserProgramming', $programmedKey, $date);
    }

    /**
     * Function to deactivate an user with optional programming.
     *
     * @param string $organizationName Organization name
     * @param string $login            User login
     * @param string $password         User new password
     * @param bool   $activateMailbox  Flag to reactivate mailbox
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     *
     * @throws GaapseException
     */
    public function reactivateUser(
        string $organizationName,
        string $login,
        #[SensitiveParameter]
        string $password,
        bool $activateMailbox,
    ): bool {
        $user = $this->getUser($organizationName, $login);
        $user->setFirstname(str_replace(User::DEACTIVATED_PREFIX, '', $user->getFirstname()));
        $user->setPassword($password);

        if ($this->updateUser($organizationName, $user)) {
            if ($activateMailbox && !$this->activateMailbox($organizationName, $login)) {
                throw new GaapseException("Une erreur est survenue lors de la r&eacute;activation de la bo&icirc;te mail de l'utilisateur " . $login . ". Le compte de l'utilisateur a cependant &eacute;t&eacute; r&eacute;activ&eacute;");
            }

            return true;
        }

        return false;
    }

    /**
     * Function to delete user from LDAP.
     *
     * @param string $organizationName        Organization name
     * @param string $login                   User login
     * @param bool   $disableMailboxInstantly if false, don't disable mailbox in this function
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     *
     * @throws GaapseException
     */
    public function deleteUser(string $organizationName, string $login, bool $disableMailboxInstantly = true): bool {
        if ($disableMailboxInstantly) {
            // Deactivate user mailbox
            $mailboxesActive = GemelService::getActiveMailboxes($organizationName);
            if (in_array($login, $mailboxesActive)) {
                try {
                    if (!$this->deactivateMailbox($organizationName, $login)) {
                        throw new GaapseException("Une erreur est survenue lors de la d&eacute;sactivation de la bo&icirc;te mail de l'utilisateur <i>" . $login . '</i>.<br />La suppression a &eacute;t&eacute; annul&eacute;.', 500);
                    }
                } catch (Exception $e) {
                    throw new GaapseException("Une erreur est survenue lors de la d&eacute;sactivation de la bo&icirc;te mail de l'utilisateur <i>" . $login . '</i>.<br /><i>' . $e->getMessage() . '</i>', 500, $e);
                }
            }
        }

        $userDn  = 'uid=' . $login . self::COMMA_LDAP_DOMAIN . $organizationName . $this->getLdapGlobalSuffix();
        $results = $this->writeToAllLdapServers(
            fn (Connection $connection): bool => $this->deleteUserOnSingleServer($connection, $userDn)
        );
        $isSynced = $this->summarizeReplicationResult('delete_user ' . $userDn, $results);

        if (!$results->anySucceeded()) {
            throw new GaapseException("Une erreur est survenue lors de la suppression de l'utilisateur " . $login);
        }

        $this->invalidateOrganizationUserCache($organizationName, $login);

        return $isSynced;
    }

    /**
     * @param array<string, mixed> $ldapMemberInfo
     */
    private function addUserOnSingleServer(Connection $connection, string $userDn, array $ldapMemberInfo): bool {
        return ldap_add($connection, $userDn, $ldapMemberInfo);
    }

    /**
     * @param array<string, mixed> $infosUser
     * @param array<string, mixed> $fieldsToRemove
     */
    private function updateUserOnSingleServer(Connection $connection, string $userDn, array $infosUser, array $fieldsToRemove): bool {
        $updated = ldap_mod_replace($connection, $userDn, $infosUser);
        if ([] === $fieldsToRemove) {
            return $updated;
        }

        return $updated && ldap_mod_replace($connection, $userDn, $fieldsToRemove);
    }

    private function deleteUserOnSingleServer(Connection $connection, string $userDn): bool {
        return ldap_delete($connection, $userDn);
    }

    /**
     * Function to activate multiple mailboxes.
     *
     * @param string             $organizationName Organization name
     * @param array<int, string> $logins           array of user logins
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     *
     * @throws GaapseException API call error
     */
    public function activateMailboxes(string $organizationName, array $logins): bool {
        return GemelService::changeMailboxesStatus($organizationName, $logins, $this->currentLoggedInUser, GemelService::GEMEL_MAILBOX_ACTIVATE);
    }

    /**
     * Function to deactivate multiple mailboxes.
     *
     * @param string             $organizationName Organization name
     * @param array<int, string> $logins           array of user logins
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     *
     * @throws GaapseException API call error
     */
    public function deactivateMailboxes(string $organizationName, array $logins): bool {
        return GemelService::changeMailboxesStatus($organizationName, $logins, $this->currentLoggedInUser, GemelService::GEMEL_MAILBOX_DEACTIVATE);
    }

    /**
     * Function to verify password strength length.
     *
     * @param string $password User password
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     */
    public function checkPasswordStrengthLength(#[SensitiveParameter] string $password): bool {
        if (strlen($password) < $this->settings->get('password_policy.min_length')) {
            return false;
        }

        $score = 0;
        if (1 == preg_match('|[A-Z]+|', $password)) {
            ++$score;
        }

        if (1 == preg_match('|[a-z]+|', $password)) {
            ++$score;
        }

        if (1 == preg_match('|[0-9]+|', $password)) {
            ++$score;
        }

        return $score >= 3;
    }

    /**
     * Function to set user account type, handling invalid accountTypeKey and historical behaviour for Fonctionnel type.
     *
     * @param User    $user           user by reference
     * @param ?string $accountTypeKey account type key
     *
     * @author William BLANc DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function setUserAccountType(User &$user, ?string $accountTypeKey): void {
        if (!in_array($accountTypeKey, [null, '', '0'], true) && AccountType::tryFromName($accountTypeKey) instanceof AccountType) {
            $accountType = AccountType::fromName($accountTypeKey);
        } else {
            $accountType = AccountType::AGENT;
            if (!in_array($user->getFirstname(), ['', '0'], true) && 'Fonctionnel' === $user->getFirstname()) {
                $accountType = AccountType::FONCTIONNEL;
            }
        }

        $user->setAccountType($accountType);
    }

    private function isCli(): bool {
        return 'cli' === PHP_SAPI;
    }

    private function validateUserLogin(User $user): void {
        $user->getLogin();
        if (
            !filter_var(
                $user->getLogin(),
                FILTER_VALIDATE_REGEXP,
                [
                    'options' => [
                        'regexp' => '/^[a-z0-9-\.]+$/',
                    ],
                ]
            )
        ) {
            throw new GaapseException(sprintf('Le login "%s" est  invalide.', $user->getLogin()));
        }
    }

    private function validateUserEmail(User $user): void {
        if (!filter_var($user->getEmail(), FILTER_VALIDATE_EMAIL)) {
            throw new GaapseException(sprintf('L\'email "%s" est invalide.', $user->getEmail()));
        }
    }

    /**
     * Function to activate mailbox.
     *
     * @param string $organizationName Organization name
     * @param string $login            User login
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     *
     * @throws GaapseException API call error
     */
    private function activateMailbox(string $organizationName, string $login): bool {
        return GemelService::changeMailboxStatus($organizationName, $login, $this->currentLoggedInUser, GemelService::GEMEL_MAILBOX_ACTIVATE);
    }

    /**
     * Function to deactivate mailbox.
     *
     * @param string $organizationName Organization name
     * @param string $login            User login
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     *
     * @throws GaapseException API call error
     */
    private function deactivateMailbox(string $organizationName, string $login): bool {
        return GemelService::changeMailboxStatus($organizationName, $login, $this->currentLoggedInUser, GemelService::GEMEL_MAILBOX_DEACTIVATE);
    }

    /**
     * Function to increment UID of user.
     *
     * @author Daniel ROCHE <d.roche@girondenumerique.fr>
     */
    private function getNextUID(): int {
        return $this->redisLdap->incr('UniqueUidNumber');
    }

    /**
     * Computes the integer value for ldap employee_type attribute.
     */
    private function computeLdapEmployeeTypeValue(User $user): int {
        $employeeType = 0;
        if (Rank::ADMINGN === $user->getRank()) {
            $employeeType = 2;
        } elseif (Rank::ADMIN === $user->getRank()) {
            $employeeType = 1;
        }

        return $employeeType;
    }

    private function invalidateOrganizationUserCache(string $organizationName, string $login): void {
        if ($this->cache->withSubNamespace($organizationName)->delete(CacheUtils::normalizeCacheKey($login))) {
            $this->logger->info('Deleted user cache for login ' . $login . ' in organization ' . $organizationName);
        }

        if ($this->cache->delete($organizationName . '_all_users')) {
            $this->logger->info('Invalidated all_users cache for organization ' . $organizationName);
        }

        // OrganizationDAO::getOrganizations() is cached using a tag. User mutations that
        // can change deactivated/active status must invalidate those aggregated counts.
        $this->cache->invalidateTags([OrganizationDAO::ORGANIZATIONS_CACHE_TAG]);
    }
}
