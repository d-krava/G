<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Console;

use Exception;
use Gaapse\Lib\Cache\AppTagAwareCachePoolInterface;
use Gaapse\Lib\LogDAO;
use Psr\Container\ContainerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Build an json of all Domains Logs.
 *
 * @package Gaapse\Console
 *
 * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
final class DomainsLogs extends Command {
    private SymfonyStyle $io;

    private readonly AppTagAwareCachePoolInterface $cache;

    private readonly LogDAO $logDao;

    /**
     * Constructor.
     *
     * @param ContainerInterface $container The container
     * @param string|null        $name      The script name
     */
    public function __construct(ContainerInterface $container, ?string $name = null) {
        parent::__construct($name);
        $this->logDao = $container->get(LogDAO::class);
        $this->cache  = $container->get(AppTagAwareCachePoolInterface::class);

        setlocale(LC_ALL, 'fr_FR.UTF-8');
    }

    /**
     * Configure command.
     */
    protected function configure(): void {
        parent::configure();
        $this->setName('DomainsLogs')
            ->setDescription('Build an json of all Domains Logs')
            ->setHelp('Script command : DomainsLogs')
        ;
    }

    /**
     * Check and Refresh All Domains Logs into a private json file  execute command.
     *
     * @param InputInterface  $input  The input
     * @param OutputInterface $output The output
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return int The error code, 0 on success
     */
    protected function execute(InputInterface $input, OutputInterface $output): int {
        $this->io = new SymfonyStyle($input, $output);
        $this->io->title('Exécution du script DomainsLogs');

        try {
            $cacheItem = $this->cache->getItem(LogDAO::DOMAINS_LOGS_CACHE_KEY);
            if ($cacheItem->isHit() && filesize($this->logDao->getDomainsLogsFilePath())) {
                $this->io->info('Le json est bien en cache');
            } else {
                $logs = $this->logDao->getLogs();
                $data = ['total' => count($logs), 'totalNotFiltered' => count($logs), 'rows' => $logs];

                $jsonDomainsLogs = json_encode($data);

                $cacheItem->set(json_encode([
                    'created'         => date('Y-m-d H:i:s'),
                    'generation_time' => round((microtime(true) - $_SERVER['REQUEST_TIME_FLOAT']) * 1000),
                ]));
                $cacheItem->expiresAfter(60);
                $this->cache->save($cacheItem);
                $this->io->info("Le json vient d'être généré et mis en cache");
                $fp = fopen($this->logDao->getDomainsLogsFilePath(), 'w');
                fwrite($fp, $jsonDomainsLogs);
                fclose($fp);
            }

            return Command::SUCCESS;
        } catch (Exception $exception) {
            $this->io->error($exception->getMessage());

            return Command::FAILURE;
        }
    }
}
