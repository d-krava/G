<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Service;

use Fig\Http\Message\StatusCodeInterface;
use Gaapse\Entity\Application;
use Gaapse\Entity\Exception\GaapseException;
use Gaapse\Entity\Organization;
use Gaapse\Entity\User;
use Gaapse\Lib\ApplicationDAO;
use Gaapse\Lib\OrganizationDAO;
use Gaapse\Lib\UserDAO;
use Psr\Log\LoggerInterface;

/**
 * Service class for applications and their memberships.
 *
 * @package Gaapse\Service
 */
final readonly class ApplicationService {
    public function __construct(
        private ApplicationDAO $applicationDao,
        private UserDAO $userDao,
        private OrganizationDAO $organizationDao,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @throws GaapseException
     */
    public function addUsersToApplication(string $applicationCode, string $userLoginsAsString): ApplicationMembershipBulkResult {
        $application = $this->applicationDao->getApplicationByCode(trim($applicationCode));
        if (!$application instanceof Application) {
            throw new GaapseException("Le groupe d'application « " . $applicationCode . " » n'existe plus.", StatusCodeInterface::STATUS_NOT_FOUND);
        }

        $result = new ApplicationMembershipBulkResult();
        foreach ($this->extractUniqueUserReferences($userLoginsAsString) as $userReference) {
            $parsedReference = $this->parseUserReference($userReference);
            if (null === $parsedReference) {
                $result->addError($userReference, 'Format invalide (attendu: login@domaine.tld ou *@domaine.tld).');
                $this->logger->warning('application_membership_bulk_add_invalid_login', [
                    'applicationCode' => $application->getCode(),
                    'reference'       => $userReference,
                    'status'          => 'error',
                ]);
                continue;
            }

            ['login' => $login, 'organization' => $organizationName, 'isWildcard' => $isWildcard] = $parsedReference;
            if (!$this->organizationExists($organizationName)) {
                $result->addError($userReference, ApplicationMembershipBulkResult::REASON_UNKNOWN_ORGANIZATION);
                $this->logger->warning('application_membership_bulk_add_invalid_organization', [
                    'applicationCode' => $application->getCode(),
                    'reference'       => $userReference,
                    'organization'    => $organizationName,
                    'status'          => 'error',
                ]);
                continue;
            }

            if ($isWildcard) {
                $users = $this->userDao->getUsersByOrganization($organizationName);
                if ([] === $users) {
                    $result->addSkipped($userReference, ApplicationMembershipBulkResult::REASON_WILDCARD_EMPTY_ORGANIZATION);
                    $this->logger->info('application_membership_bulk_add_wildcard_empty_organization', [
                        'applicationCode' => $application->getCode(),
                        'reference'       => $userReference,
                        'organization'    => $organizationName,
                        'status'          => 'skipped',
                    ]);
                    continue;
                }

                $alreadyMemberReferences = [];
                foreach ($this->applicationDao->getUsersByApplication($application->getCode()) as $existingUser) {
                    $alreadyMemberReferences[strtolower($existingUser['login'] . '@' . $existingUser['domain'])] = true;
                }

                $usersToAdd = [];
                foreach ($users as $user) {
                    $fullyQualifiedLogin = strtolower($user->getFullyQualifiedLogin());
                    if (!isset($alreadyMemberReferences[$fullyQualifiedLogin])) {
                        $usersToAdd[] = $user;
                    }
                }

                if ([] === $usersToAdd) {
                    $result->addSkipped($userReference, ApplicationMembershipBulkResult::REASON_WILDCARD_ALL_ALREADY_PRESENT);
                    $this->logger->info('application_membership_bulk_add_wildcard_all_already_present', [
                        'applicationCode' => $application->getCode(),
                        'reference'       => $userReference,
                        'organization'    => $organizationName,
                        'status'          => 'skipped',
                    ]);
                    continue;
                }

                foreach ($usersToAdd as $user) {
                    if (!$this->addOneUserToApplication($application, $user->getFullyQualifiedLogin(), $result)) {
                        break 2;
                    }
                }

                continue;
            }

            if (!$this->userExistsInOrganization($organizationName, $login)) {
                $result->addError($userReference, ApplicationMembershipBulkResult::REASON_UNKNOWN_USER_IN_DOMAIN);
                $this->logger->warning('application_membership_bulk_add_unknown_user', [
                    'applicationCode' => $application->getCode(),
                    'reference'       => $userReference,
                    'organization'    => $organizationName,
                    'status'          => 'error',
                ]);
                continue;
            }

            if (!$this->addOneUserToApplication($application, $userReference, $result)) {
                break;
            }
        }

        return $result;
    }

    /**
     * @return list<string>
     */
    public function extractUniqueUserReferences(string $userLoginsAsString): array {
        $lines = preg_split('/\R/u', trim($userLoginsAsString)) ?: [];
        $lines = array_map(trim(...), $lines);
        $lines = array_values(array_filter($lines, static fn (string $line): bool => '' !== $line));

        return array_values(array_unique($lines));
    }

    public function isWildcardOrganizationReference(string $reference): bool {
        return 1 === preg_match('/^\*@[a-z0-9.-]+\.[a-z]{2,}$/i', trim($reference));
    }

    private function organizationExists(string $organizationName): bool {
        return $this->organizationDao->getOrganizationByName($organizationName) instanceof Organization;
    }

    /**
     * @return array{login: string, organization: string, isWildcard: bool}|null
     */
    private function parseUserReference(string $userReference): ?array {
        $parts = explode('@', strtolower(trim($userReference)), 2);
        if (2 !== count($parts)) {
            return null;
        }

        $login        = trim($parts[0]);
        $organization = trim($parts[1]);
        if ('' === $login || '' === $organization) {
            return null;
        }

        if ('*' === $login) {
            return $this->isWildcardOrganizationReference($userReference)
                ? ['login' => $login, 'organization' => $organization, 'isWildcard' => true]
                : null;
        }

        if (false === filter_var($userReference, FILTER_VALIDATE_EMAIL)) {
            return null;
        }

        return ['login' => $login, 'organization' => $organization, 'isWildcard' => false];
    }

    private function userExistsInOrganization(string $organizationName, string $login): bool {
        return $this->userDao->getUser($organizationName, $login) instanceof User;
    }

    private function addOneUserToApplication(Application $application, string $userLogin, ApplicationMembershipBulkResult $result): bool {
        try {
            $isSynced = $this->applicationDao->addUserToApplication($application->getCode(), $userLogin);
            if ($isSynced) {
                $result->addSuccess($userLogin);
                $this->logger->info('application_membership_bulk_add', [
                    'applicationCode' => $application->getCode(),
                    'userLogin'       => $userLogin,
                    'status'          => 'success',
                ]);
            } else {
                $result->addSkipped($userLogin, ApplicationMembershipBulkResult::REASON_PARTIAL_REPLICATION);
                $this->logger->warning('application_membership_bulk_add_partial_replication', [
                    'applicationCode' => $application->getCode(),
                    'userLogin'       => $userLogin,
                    'status'          => 'skipped',
                ]);
            }

            return true;
        } catch (GaapseException $gaapseException) {
            $httpCode = $gaapseException->getCode();
            if (StatusCodeInterface::STATUS_CONFLICT === $httpCode) {
                $result->addSkipped($userLogin, ApplicationMembershipBulkResult::REASON_ALREADY_IN_GROUP);
                $this->logger->warning('application_membership_bulk_add_skipped', [
                    'applicationCode' => $application->getCode(),
                    'userLogin'       => $userLogin,
                    'status'          => 'skipped',
                    'errorCode'       => $httpCode,
                    'errorMessage'    => $gaapseException->getMessage(),
                ]);

                return true;
            }

            if (StatusCodeInterface::STATUS_NOT_FOUND === $httpCode) {
                $result->addError($userLogin, ApplicationMembershipBulkResult::REASON_UNKNOWN_USER_IN_DOMAIN);
                $this->logger->warning('application_membership_bulk_add_unknown_user', [
                    'applicationCode' => $application->getCode(),
                    'userLogin'       => $userLogin,
                    'status'          => 'error',
                    'errorCode'       => $httpCode,
                    'errorMessage'    => $gaapseException->getMessage(),
                ]);

                return true;
            }

            $result->addError($userLogin, $gaapseException->getMessage());
            $result->stop($gaapseException->getMessage());
            $this->logger->error('application_membership_bulk_add_stopped', [
                'applicationCode' => $application->getCode(),
                'userLogin'       => $userLogin,
                'status'          => 'error',
                'errorCode'       => $httpCode,
                'errorMessage'    => $gaapseException->getMessage(),
            ]);

            return false;
        }
    }
}
