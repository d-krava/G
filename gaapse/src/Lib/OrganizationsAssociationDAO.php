<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Lib;

use Gaapse\Entity\Exception\GaapseException;
use Gaapse\Entity\OrganizationsAssociation;
use Predis\Client;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;

/**
 * DAO class for treatments organizations associations.
 *
 * Redis layout:
 * - HSET organizations_association:<uuid> with field "name" = association name
 * - SET organizations_association:<uuid>:organizations = organization names (e.g. org.tld)
 * - SET organizations_association:<uuid>:admins = admin fully qualified logins
 * - SET organizations:<org.tld>:associations = uuids (reverse index)
 * - SET admins:<adminLogin@org.tld>:associations = uuids (reverse index)
 * - SET organizations_association_all = all association uuids
 *
 * @package Gaapse\Lib
 *
 * @author  William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
final readonly class OrganizationsAssociationDAO {
    private Client $redisLdap;

    private const string KEY_PREFIX = 'organizations_association';

    private const string KEY_SUFFIX_ORGANIZATIONS = 'organizations';

    private const string KEY_SUFFIX_ADMINS = 'admins';

    private const string REVERSE_ORGANIZATIONS_PREFIX = 'organizations';

    private const string REVERSE_ORGANIZATIONS_SUFFIX = 'associations';

    private const string REVERSE_ADMINS_PREFIX = 'admins';

    private const string REVERSE_ADMINS_SUFFIX = 'associations';

    private const string ALL_ASSOCIATIONS_KEY = 'organizations_association_all';

    public function __construct(RedisConnection $redisConnection) {
        $this->redisLdap = $redisConnection->getRedisLdap();
    }

    /**
     * Build Redis key for an association's main hash.
     */
    private function keyAssociation(string $uuid): string {
        return self::KEY_PREFIX . ':' . $uuid;
    }

    /**
     * Build Redis key for an association's organizations set.
     */
    private function keyAssociationOrganizations(string $uuid): string {
        return self::KEY_PREFIX . ':' . $uuid . ':' . self::KEY_SUFFIX_ORGANIZATIONS;
    }

    /**
     * Build Redis key for an association's admins set.
     */
    private function keyAssociationAdmins(string $uuid): string {
        return self::KEY_PREFIX . ':' . $uuid . ':' . self::KEY_SUFFIX_ADMINS;
    }

    /**
     * Build Redis key for reverse index: organizations by org name.
     */
    private function keyOrganizationsAssociations(string $organizationName): string {
        return self::REVERSE_ORGANIZATIONS_PREFIX . ':' . $organizationName . ':' . self::REVERSE_ORGANIZATIONS_SUFFIX;
    }

    /**
     * Build Redis key for reverse index: associations by admin login.
     */
    private function keyAdminsAssociations(string $adminFullyQualifiedLogin): string {
        return self::REVERSE_ADMINS_PREFIX . ':' . $adminFullyQualifiedLogin . ':' . self::REVERSE_ADMINS_SUFFIX;
    }

    /**
     * Get organization names from an association (list<string>).
     *
     * @return list<string>
     */
    private function getOrganizationNames(OrganizationsAssociation $association): array {
        return $association->getOrganizations();
    }

    /**
     * Create (save) an organizations association and update reverse index sets.
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function createOrganizationsAssociation(OrganizationsAssociation $association): void {
        $uuid = $association->getUuid();
        if (!$uuid instanceof UuidInterface) {
            throw new GaapseException('OrganizationsAssociation must have a UUID to be saved', 400);
        }

        $uuidStr = $uuid->toString();

        $this->redisLdap->hset($this->keyAssociation($uuidStr), 'name', $association->getName());

        $orgNames = $this->getOrganizationNames($association);
        if ([] !== $orgNames) {
            $this->redisLdap->sadd($this->keyAssociationOrganizations($uuidStr), $orgNames);
        }

        $admins = $association->getAuthorizedAdministrators();
        if ([] !== $admins) {
            $this->redisLdap->sadd($this->keyAssociationAdmins($uuidStr), $admins);
        }

        $this->updateReverseIndexes($uuidStr, $orgNames, $admins);
        $this->redisLdap->sadd(self::ALL_ASSOCIATIONS_KEY, [$uuidStr]);
    }

    /**
     * Update an existing organizations association and refresh reverse index sets.
     * Removes old reverse index entries and adds new ones.
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function updateOrganizationsAssociation(OrganizationsAssociation $association): void {
        $uuid = $association->getUuid();
        if (!$uuid instanceof UuidInterface) {
            throw new GaapseException('OrganizationsAssociation must have a UUID to be updated', 400);
        }

        $uuidStr = $uuid->toString();

        $existing    = $this->getOrganizationsAssociationByUuid($uuidStr);
        $oldOrgNames = $existing instanceof OrganizationsAssociation ? $this->getOrganizationNames($existing) : [];
        $oldAdmins   = $existing instanceof OrganizationsAssociation ? $existing->getAuthorizedAdministrators() : [];

        $this->removeFromReverseIndexes($uuidStr, $oldOrgNames, $oldAdmins);

        $this->redisLdap->hset($this->keyAssociation($uuidStr), 'name', $association->getName());

        $keyOrgs = $this->keyAssociationOrganizations($uuidStr);
        $this->redisLdap->del([$keyOrgs]);
        $orgNames = $this->getOrganizationNames($association);
        if ([] !== $orgNames) {
            $this->redisLdap->sadd($keyOrgs, $orgNames);
        }

        $keyAdmins = $this->keyAssociationAdmins($uuidStr);
        $this->redisLdap->del([$keyAdmins]);
        $admins = $association->getAuthorizedAdministrators();
        if ([] !== $admins) {
            $this->redisLdap->sadd($keyAdmins, $admins);
        }

        $this->updateReverseIndexes($uuidStr, $orgNames, $admins);
    }

    /**
     * Delete an organizations association and remove it from all reverse index sets.
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function deleteOrganizationsAssociation(OrganizationsAssociation $association): void {
        $uuid = $association->getUuid();
        if ($uuid instanceof UuidInterface) {
            $this->deleteOrganizationsAssociationByUuid($uuid->toString());
        }
    }

    /**
     * Delete an organizations association by UUID and remove it from all reverse index sets.
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function deleteOrganizationsAssociationByUuid(string $uuid): void {
        $existing = $this->getOrganizationsAssociationByUuid($uuid);
        if ($existing instanceof OrganizationsAssociation) {
            $oldOrgNames = $this->getOrganizationNames($existing);
            $oldAdmins   = $existing->getAuthorizedAdministrators();
            $this->removeFromReverseIndexes($uuid, $oldOrgNames, $oldAdmins);
        }

        $this->redisLdap->del([
            $this->keyAssociation($uuid),
            $this->keyAssociationOrganizations($uuid),
            $this->keyAssociationAdmins($uuid),
        ]);
        $this->redisLdap->srem(self::ALL_ASSOCIATIONS_KEY, [$uuid]);
    }

    /**
     * Add this association's uuid to reverse index sets.
     *
     * @param list<string> $organizationNames
     * @param list<string> $adminLogins
     */
    private function updateReverseIndexes(string $uuid, array $organizationNames, array $adminLogins): void {
        foreach ($organizationNames as $orgName) {
            $this->redisLdap->sadd($this->keyOrganizationsAssociations($orgName), [$uuid]);
        }

        foreach ($adminLogins as $admin) {
            $this->redisLdap->sadd($this->keyAdminsAssociations($admin), [$uuid]);
        }
    }

    /**
     * Remove this association's uuid from reverse index sets.
     *
     * @param list<string> $organizationNames
     * @param list<string> $adminLogins
     */
    private function removeFromReverseIndexes(string $uuid, array $organizationNames, array $adminLogins): void {
        foreach ($organizationNames as $orgName) {
            $this->redisLdap->srem($this->keyOrganizationsAssociations($orgName), [$uuid]);
        }

        foreach ($adminLogins as $admin) {
            $this->redisLdap->srem($this->keyAdminsAssociations($admin), [$uuid]);
        }
    }

    /**
     * Get a single organizations association by UUID.
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function getOrganizationsAssociationByUuid(string $uuid): ?OrganizationsAssociation {
        $key  = $this->keyAssociation($uuid);
        $name = $this->redisLdap->hget($key, 'name');
        if (null === $name || '' === $name) {
            return null;
        }

        $association = new OrganizationsAssociation();
        $association->setUuid(Uuid::fromString($uuid));
        $association->setName($name);

        $orgNames = $this->redisLdap->smembers($this->keyAssociationOrganizations($uuid));
        $association->setOrganizations($orgNames);

        $admins = $this->redisLdap->smembers($this->keyAssociationAdmins($uuid));

        $association->setAuthorizedAdministrators($admins);

        return $association;
    }

    /**
     * Get organizations associations that include the given organization (by organization name/domain).
     *
     * @return list<OrganizationsAssociation>
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function getOrganizationsAssociationsByOrganization(string $organizationName): array {
        $uuids  = $this->redisLdap->smembers($this->keyOrganizationsAssociations($organizationName));
        $result = [];
        foreach ($uuids as $uuid) {
            $association = $this->getOrganizationsAssociationByUuid($uuid);
            if ($association instanceof OrganizationsAssociation) {
                $result[] = $association;
            }
        }

        return $result;
    }

    /**
     * Get organizations associations for which the given admin is authorized.
     *
     * @return list<OrganizationsAssociation>
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function getOrganizationsAssociationsByAuthorizedAdmin(string $adminFullyQualifiedLogin): array {
        $uuids  = $this->redisLdap->smembers($this->keyAdminsAssociations($adminFullyQualifiedLogin));
        $result = [];
        foreach ($uuids as $uuid) {
            $association = $this->getOrganizationsAssociationByUuid($uuid);
            if ($association instanceof OrganizationsAssociation) {
                $result[] = $association;
            }
        }

        return $result;
    }

    /**
     * Get all organizations associations (using organizations_association_all set).
     *
     * @return list<OrganizationsAssociation>
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function getOrganizationsAssociations(): array {
        $uuids = $this->redisLdap->smembers(self::ALL_ASSOCIATIONS_KEY);
        if (empty($uuids)) {
            return [];
        }

        $result = [];
        foreach ($uuids as $uuid) {
            $association = $this->getOrganizationsAssociationByUuid($uuid);
            if ($association instanceof OrganizationsAssociation) {
                $result[] = $association;
            }
        }

        return $result;
    }

    /**
     * Add (create) an organizations association. Kept for backward compatibility; delegates to createOrganizationsAssociation.
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    public function addOrganizationsAssociation(OrganizationsAssociation $organizationsAssociation): int {
        $this->createOrganizationsAssociation($organizationsAssociation);

        return 1;
    }
}
