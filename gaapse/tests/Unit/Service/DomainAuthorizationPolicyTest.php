<?php

/**
 * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */

declare(strict_types=1);

use Gaapse\Entity\Enum\Rank;
use Gaapse\Entity\User;
use Gaapse\Service\AdministratedDomainsProviderInterface;
use Gaapse\Service\DomainAuthorizationPolicy;

describe('DomainAuthorizationPolicy', function (): void {
    test('ADMINGN can administer any organization', function (): void {
        $user = new User('John', 'Doe', 'admin.gn')->setOrganizationName('girondenumerique.fr')->setRank(Rank::ADMINGN);

        $policy = new DomainAuthorizationPolicy(new class implements AdministratedDomainsProviderInterface {
            /**
             * @return list<string>
             *
             * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
             */
            public function getOrganizationsByAuthorisedAdmin(User $user): array {
                return [];
            }
        });

        expect($policy->canAdministerOrganization($user, 'unknown-domain.fr'))->toBeTrue();
    });

    test('ADMIN can administer delegated organization', function (): void {
        $user = new User('Jane', 'Admin', 'jane')->setOrganizationName('example.fr')->setRank(Rank::ADMIN);

        $policy = new DomainAuthorizationPolicy(new class implements AdministratedDomainsProviderInterface {
            /**
             * @return list<string>
             *
             * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
             */
            public function getOrganizationsByAuthorisedAdmin(User $user): array {
                return ['delegated.fr', 'other.fr'];
            }
        });

        expect($policy->canAdministerOrganization($user, 'delegated.fr'))->toBeTrue();
    });

    test('ADMIN own organization is always allowed', function (): void {
        $user = new User('Jane', 'Admin', 'jane')->setOrganizationName('example.fr')->setRank(Rank::ADMIN);

        $policy = new DomainAuthorizationPolicy(new class implements AdministratedDomainsProviderInterface {
            /**
             * @return list<string>
             *
             * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
             */
            public function getOrganizationsByAuthorisedAdmin(User $user): array {
                return ['delegated.fr'];
            }
        });

        expect($policy->canAdministerOrganization($user, 'example.fr'))->toBeTrue();
    });

    test('ADMIN is denied for non delegated organization', function (): void {
        $user = new User('Jane', 'Admin', 'jane')->setOrganizationName('example.fr')->setRank(Rank::ADMIN);

        $policy = new DomainAuthorizationPolicy(new class implements AdministratedDomainsProviderInterface {
            /**
             * @return list<string>
             *
             * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
             */
            public function getOrganizationsByAuthorisedAdmin(User $user): array {
                return ['delegated.fr'];
            }
        });

        expect($policy->canAdministerOrganization($user, 'forbidden.fr'))->toBeFalse();
    });

    test('AGENT is denied even when domain appears delegated', function (): void {
        $user = new User('Alice', 'Agent', 'alice')->setOrganizationName('example.fr')->setRank(Rank::AGENT);

        $policy = new DomainAuthorizationPolicy(new class implements AdministratedDomainsProviderInterface {
            /**
             * @return list<string>
             *
             * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
             */
            public function getOrganizationsByAuthorisedAdmin(User $user): array {
                return ['example.fr', 'delegated.fr'];
            }
        });

        expect($policy->canAdministerOrganization($user, 'delegated.fr'))->toBeFalse();
    });
});
