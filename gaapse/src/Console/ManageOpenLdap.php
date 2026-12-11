<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Console;

use Exception;
use Gaapse\App\Settings\SettingsInterface;
use Gaapse\Lib\OrganizationDAO;
use Gaapse\Utils\ArrayUtils;
use Psr\Container\ContainerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Manage openLdap command to list/create/delete on OpenLDAP server.
 *
 * @package Gaapse\Console
 *
 * @author  Xavier MADIOT <x.madiot@girondenumerique.fr>
 */
final class ManageOpenLdap extends Command {
    public const string LDAP_CONNECTION_ERROR = "Impossible d'établir la connexion au serveur LDAP";

    public const string LDAP_DOMAIN = ',ou=users,o=';

    private ?SymfonyStyle $io = null;

    private readonly OrganizationDAO $organizationDao;

    private readonly SettingsInterface $settings;

    /**
     * Constructor.
     *
     * @param ContainerInterface $container The container
     * @param string|null        $name      The script name
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    public function __construct(ContainerInterface $container, ?string $name = null) {
        parent::__construct($name);
        $this->organizationDao = $container->get(OrganizationDAO::class);
        $this->settings        = $container->get(SettingsInterface::class);
        setlocale(LC_ALL, 'fr_FR.UTF-8');
    }

    /**
     * Configure command.
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    protected function configure(): void {
        parent::configure();
        $this->setName('ManageOpenLdap')
            ->setDescription('Manage OpenLDAP server for listing, creation or delete')
            ->setHelp('Script command : ManageOpenLdap action [c or create | l or list | d or delete] [-d --domain] [-s --server] [-v --verbose]')
            ->addArgument('action', InputArgument::REQUIRED, 'Create a new domain : c or create, Delete a specified domain : d or delete, List domains : l or list')
            ->addOption('domain', 'd', InputOption::VALUE_REQUIRED, 'Domain name as xxxxxx.yy')
            ->addOption('server', 's', InputOption::VALUE_REQUIRED, 'Specify server')
        ;
    }

    /**
     * Manage OpenLDAP execute command.
     *
     * @param InputInterface  $input  The input
     * @param OutputInterface $output The output
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     *
     * @return int The error code, 0 on success
     */
    protected function execute(InputInterface $input, OutputInterface $output): int {
        $this->io = new SymfonyStyle($input, $output);
        $this->io->title('Exécution du script manage OpenLDAP');

        $executionStatus = null;

        try {
            switch ($input->getArgument('action')) {
                case 'l':
                case 'list':
                    $executionStatus = $this->listDomains($input);
                    break;

                case 'c':
                case 'create':
                    $executionStatus = $this->createDomain($input);
                    break;

                case 'd':
                case 'delete':
                    $executionStatus = $this->deleteDomain($input);
                    break;

                default:
                    $this->io->error("Aucune action saisie lors de l'exécution du script : c ou create pour une création de domaine, d ou delete pour une suppression de domaine, l ou list pour lister les domaines");
                    $executionStatus = Command::FAILURE;
            }
        } catch (Exception $exception) {
            $this->io->error("Erreur lors de l'exécution du script : " . $exception->getMessage());
            $executionStatus = Command::FAILURE;
        }

        return $executionStatus;
    }

    /**
     * List domains function.
     *
     * @param InputInterface $input The input
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     *
     * @return int The error code, 0 on success
     */
    private function listDomains(InputInterface $input): int {
        try {
            $this->io->section('Lister les domaines');
            $server = $this->getServerURL($input->getOption('server'));

            $domains = $this->organizationDao->getNameOfOrganizations($server);
            foreach ($domains as $domain) {
                echo $domain . "\n";
            }

            return Command::SUCCESS;
        } catch (Exception $exception) {
            $this->io->error('Erreur lors de la liste des domaines : ' . $exception->getMessage());

            return Command::FAILURE;
        }
    }

    /**
     * Domain creation function.
     *
     * @param InputInterface $input The input
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     *
     * @return int The error code, 0 on success
     */
    private function createDomain(InputInterface $input): int {
        $this->io->section('Créer un nouveau domaine');
        $server = $this->getServerURL($input->getOption('server'));
        $domain = $input->getOption('domain');

        if (!empty($domain)) {
            if ($this->organizationDao->createOrganizationOnServer($server, $domain)) {
                return Command::SUCCESS;
            }

            $this->io->error(self::LDAP_CONNECTION_ERROR);

            return Command::FAILURE;
        }

        if (empty($domain)) {
            $this->io->error('L\'option "domain" est obligatoire pour une création');
        }

        return Command::FAILURE;
    }

    /**
     * Domain deletion function.
     *
     * @param InputInterface $input The input
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     *
     * @return int The error code, 0 on success
     */
    private function deleteDomain(InputInterface $input): int {
        $this->io->section('Supprimer un domaine');

        $server = $this->getServerURL($input->getOption('server'));
        $domain = $input->getOption('domain');

        if (!empty($domain)) {
            if ($this->organizationDao->deleteOrganizationOnServer($server, $domain)) {
                return Command::SUCCESS;
            }

            $this->io->error(self::LDAP_CONNECTION_ERROR);

            return Command::FAILURE;
        }

        if (empty($domain)) {
            $this->io->error('L\'option "domain" est obligatoire pour une suppression');
        }

        return Command::FAILURE;
    }

    /**
     * Get OpenLDAP server URL by its name from environment properties file.
     * Return null if the server name is not implemented in the environment or if is unknown.
     *
     * @param string $serverName OpenLDAP server name
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    private function getServerURL(?string $serverName): string {
        $servers = $this->settings->get('ldap_servers');
        if (!is_string($serverName) || in_array($serverName, ['', '0'], true) || !is_array($servers)) {
            throw new Exception('Le nom du serveur renseigné est inconnu.');
        }

        $server = ArrayUtils::get($servers, $serverName);
        if (!is_string($server) || '' === $server) {
            throw new Exception('Le nom du serveur renseigné est inconnu.');
        }

        return $server;
    }
}
