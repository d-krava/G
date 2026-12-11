<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

use Gaapse\App\Settings\SettingsInterface;
use Gaapse\Console\ManageOpenLdap;
use Gaapse\Lib\OrganizationDAO;
use Psr\Container\ContainerInterface;
use Symfony\Component\Console\Tester\CommandTester;

describe('ManageOpenLdap::getServerURL', function (): void {
    test('reports an unknown server when ldap_servers is missing', function (): void {
        $tester = makeManageOpenLdapTester(null);

        $tester->execute(['action' => 'list', '--server' => 'ldap1']);

        expect($tester->getStatusCode())->toBe(1)
            ->and(normalizeConsole($tester->getDisplay()))->toContain('Le nom du serveur renseigné est inconnu.')
        ;
    });

    test('reports an unknown server when the name is absent from the list', function (): void {
        $tester = makeManageOpenLdapTester(['ldap1' => 'ldap1.example']);

        $tester->execute(['action' => 'list', '--server' => 'missing']);

        expect($tester->getStatusCode())->toBe(1)
            ->and(normalizeConsole($tester->getDisplay()))->toContain('Le nom du serveur renseigné est inconnu.')
        ;
    });

    test('resolves a configured server host before listing domains', function (): void {
        $organizationDao = test()->createMock(OrganizationDAO::class);
        $organizationDao->expects(test()->once())
            ->method('getNameOfOrganizations')
            ->with('ldap1.example')
            ->willReturn(['example.fr'])
        ;
        $tester = makeManageOpenLdapTester(['ldap1' => 'ldap1.example'], $organizationDao);

        ob_start();
        try {
            $tester->execute(['action' => 'list', '--server' => 'ldap1']);
        } finally {
            ob_end_clean();
        }

        expect($tester->getStatusCode())->toBe(0);
    });
});

function normalizeConsole(string $display): string {
    return preg_replace('/\s+/', ' ', $display) ?? $display;
}

function makeManageOpenLdapTester(mixed $servers, ?OrganizationDAO $organizationDao = null): CommandTester {
    $settings = test()->createMock(SettingsInterface::class);
    $settings->method('get')->willReturnCallback(
        static fn (string $key): mixed => 'ldap_servers' === $key ? $servers : null
    );

    $entries = [
        SettingsInterface::class => $settings,
        OrganizationDAO::class   => $organizationDao ?? test()->createMock(OrganizationDAO::class),
    ];

    $container = new class($entries) implements ContainerInterface {
        /**
         * @param array<string, mixed> $entries
         */
        public function __construct(private array $entries) {
        }

        public function get(string $id): mixed {
            if (!$this->has($id)) {
                throw new RuntimeException('Entry not found in test container: ' . $id);
            }

            return $this->entries[$id];
        }

        public function has(string $id): bool {
            return array_key_exists($id, $this->entries);
        }
    };

    return new CommandTester(new ManageOpenLdap($container));
}
