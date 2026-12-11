<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Console;

use Gaapse\Lib\RedisConnection;
use Gaapse\Lib\UserDAO;
use Psr\Container\ContainerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Deactivate User command to deactivate an user with an optional programming on OpenLDAP server.
 *
 * @package Gaapse\Console
 *
 * @author  Alexis ZUCHER <a.zucher@girondenumerique.fr>
 */
final class DeactivateUser extends Command {
    private ?SymfonyStyle $io = null;

    private readonly RedisConnection $redis;

    private readonly UserDAO $userDao;

    /**
     * Constructor.
     *
     * @param ContainerInterface $container The container
     * @param string|null        $name      The script name
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     */
    public function __construct(ContainerInterface $container, ?string $name = null) {
        parent::__construct($name);
        $this->userDao = $container->get(UserDAO::class);
        $this->redis   = $container->get(RedisConnection::class);
        setlocale(LC_ALL, 'fr_FR.UTF-8');
    }

    /**
     * Configure command.
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     */
    protected function configure(): void {
        parent::configure();
        $this->setName('DeactivateUser')
            ->setDescription('Deactivate user with programming in Redis')
            ->setHelp('Script command : DeactivateUser')
        ;
    }

    /**
     * Deactivate user execute command.
     *
     * @param InputInterface  $input  The input
     * @param OutputInterface $output The output
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     *
     * @return int The error code, 0 on success
     */
    protected function execute(InputInterface $input, OutputInterface $output): int {
        $this->io = new SymfonyStyle($input, $output);
        $this->io->title('Exécution du script deactivate user');

        $failure                     = false;
        $nbToDeactivate              = 0;
        $usersDesactivateProgramming = $this->redis->getRedisLdap()->hgetall('deactivateUserProgramming');
        foreach ($usersDesactivateProgramming as $programmedKey => $date) {
            if ($date < date('Y-m-d')) {
                ++$nbToDeactivate;
                [$concernedUser, $executorUser, $disableMailbox] = explode('|', (string) $programmedKey);

                [$login, $organizationName]                 = explode('@', $concernedUser);
                [$executorLogin, $executorOrganizationName] = explode('@', $executorUser);
                $executorUser                               = $this->userDao->getUser($executorOrganizationName, $executorLogin);
                $this->userDao->setCurrentLoggedInUser($executorUser);
                if ($this->userDao->deactivateUser($organizationName, $login, (bool) $disableMailbox)) {
                    $this->redis->getRedisLdap()->hdel('deactivateUserProgramming', [$programmedKey]);
                    $output->writeln("Désactivation de l'utilisateur " . $login . " de l'organisation " . $organizationName . ' effectuée');
                } else {
                    $failure = true;
                }
            }
        }

        if ($failure) {
            $this->io->section("FAILURE : Certains utilisateurs n'ont pas pu être désactivé");

            return Command::FAILURE;
        }

        if (0 !== $nbToDeactivate) {
            $this->io->section("SUCCESS : La désactivation des utilisateurs s'est bien passée");
        } else {
            $this->io->section('SUCCESS : Aucune désactivation a effectuer.');
        }

        return Command::SUCCESS;
    }
}
