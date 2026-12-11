<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Lib;

use DateTime;
use Gaapse\App\Settings\SettingsInterface;
use Gaapse\Entity\Enum\Action;
use Gaapse\Entity\Executor;
use Gaapse\Entity\Log;
use Gaapse\Entity\User;
use stdClass;
use ValueError;

/**
 * DAO class for treatments logs.
 *
 * @package Gaapse\Lib
 *
 * @author  Alexis ZUCHER <a.zucher@girondenumerique.fr>
 */
class LogDAO extends RedisConnection {
    private const string DEFAULT_ROBOT_CLIENT_IDENTIFIER = 'robot@admin.gn';

    private readonly string $binDir;

    public const string DOMAINS_LOGS_CACHE_KEY = 'domains_logs';

    private readonly string $domainsLogsFilePath;

    private readonly string $robotClientIdentifier;

    public function __construct(SettingsInterface $settings) {
        parent::__construct($settings);
        $this->binDir                = $settings->get('app.bin_dir');
        $this->domainsLogsFilePath   = $settings->get('app.cache_dir') . DIRECTORY_SEPARATOR . 'domains-logs.json';
        $this->robotClientIdentifier = $settings->get('app.robot_client_identifier') ?? self::DEFAULT_ROBOT_CLIENT_IDENTIFIER;
    }

    /**
     * getDomainsLogsFilePath.
     */
    public function getDomainsLogsFilePath(): string {
        return $this->domainsLogsFilePath;
    }

    /**
     * Get the value of robotClientIdentifier.
     */
    public function getRobotClientIdentifier(): string {
        return $this->robotClientIdentifier;
    }

    /**
     * getCachedDomainsLogs.
     *
     * @return resource|false File handle of the json file containing the data used by bootstrap-table
     */
    public function getCachedDomainsLogs(): mixed {
        // Needed to check cache status and rebuild cached json file if needed
        \exec('php ' . $this->binDir . '/console.php DomainsLogs', $output);

        /* then give file handler to the controller to stream the json file */
        return fopen($this->getDomainsLogsFilePath(), 'r');
    }

    /**
     * Function to add log for user modification in Redis database.
     *
     * @param Log $log log object
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    public function addLog(Log $log): bool {
        // Skip Logging if Log from robot
        if ($this->isRobotExecutor($log->getExecutor())) {
            return false;
        }

        $this->redisLdap->hset(
            'log_' . $log->getConcernedOrganizationName() . '_' . $log->getExecutor()->getId(),
            (string) microtime(true),
            json_encode($log, JSON_PRETTY_PRINT)
        );

        return true;
    }

    /**
     * isRobotExecutor.
     */
    public function isRobotExecutor(Executor $executor): bool {
        $executorClientIdentifier = $executor->getLogin() . '@' . $executor->getOrganizationName();

        return $executorClientIdentifier === $this->getRobotClientIdentifier();
    }

    /**
     * Function to get logs for a specific user.
     *
     * @param string $organizationName Organization name
     * @param int    $uid              User unique identifier
     *
     * @return list<Log>|null
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    public function getLogsByUser(string $organizationName, int $uid): ?array {
        $logs = $this->redisLdap->hgetall('log_' . $organizationName . '_' . $uid);

        $arrayLogs = [];
        // refs #61 - on ordonne les logs
        krsort($logs);
        foreach ($logs as $key => $jsonLog) {
            if (!\json_decode((string) $jsonLog)) {
                error_log(
                    'ERROR - Invalid log entry, json_decode impossible :Hash( log_'
                        . $organizationName . '_' . $uid . ' ) key( ' . $key . ' ), jsonLog value: ' . $jsonLog
                );

                continue;
            }

            $logTimestamp  = (string) intval($key);
            $dateObj       = DateTime::createFromFormat('U', $logTimestamp);
            $formattedDate = $dateObj ? $dateObj->format('d/m/Y à H\hi') : '';
            $log           = $this->getLogFromJson(\json_decode((string) $jsonLog), $formattedDate);
            if (!is_null($log)) {
                $arrayLogs[] = $log;
            }
        }

        return $arrayLogs;
    }

    /**
     * Function to get logs for a specific domain.
     *
     * @param string $organizationName organization name
     *
     * @return list<Log>|null
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    public function getLogsByDomain(string $organizationName): ?array {
        $redisKeys = $this->redisLdap->keys('log_' . $organizationName . '_*');

        return $this->getRedisLogsArray($redisKeys);
    }

    /**
     * Function to get every logs.
     *
     * @return list<Log>|null
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     */
    public function getLogs(): ?array {
        $redisKeys = $this->redisLdap->keys('log_*');
        if (empty($redisKeys)) {
            return null;
        }

        return $this->getRedisLogsArray($redisKeys);
    }

    /**
     * @param array<int, string> $redisKeys
     *
     * @return array<int, Log>
     */
    private function getRedisLogsArray(array $redisKeys): array {
        $arrayLogs = [];
        foreach ($redisKeys as $redisKey) {
            $logs = $this->redisLdap->hgetall($redisKey);
            foreach ($logs as $key => $jsonLog) {
                if (!\json_decode((string) $jsonLog)) {
                    error_log(
                        'ERROR - Invalid log entry, json_decode impossible : Hash( ' . $redisKey . ' ), HashKey( '
                            . $key . ' ), jsonLog value: ' . $jsonLog
                    );

                    continue;
                }

                $logTimestamp = (string) intval($key);
                // strftime is deprecated, use DateTime instead
                $dateObj       = DateTime::createFromFormat('U', $logTimestamp);
                $formattedDate = $dateObj ? $dateObj->format('Y-m-d\TH:i') : '';
                $log           = $this->getLogFromJson(\json_decode((string) $jsonLog), $formattedDate);
                if (!is_null($log)) {
                    $arrayLogs[] = $log;
                }
            }
        }

        return $arrayLogs;
    }

    /**
     * Function to get log object from JSON decoded data.
     *
     * @param stdClass $data JSON decoded data
     * @param string   $date Formatted log date
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    private function getLogFromJson(stdClass $data, string $date): ?Log {
        // TODO: revoir cette partie pour gérer les actions inconnues
        try {
            $action = Action::from($data->action);
        } catch (ValueError) {
            // Backward compatibility for legacy enum value in stored logs
            if ('Modification siren organisation' === $data->action) {
                $action = Action::EDITORGANIZATIONSIREN;
            } else {
                error_log(sprintf("WARNING - Unknown action value in log: '%s'", $data->action));

                return null;
            }
        }

        $executor = new Executor();
        $executor->setLogin($data->executor->login);
        if (!is_null($data->executor->id)) {
            $executor->setId($data->executor->id);
        }

        if (!is_null($data->executor->organizationName)) {
            $executor->setOrganizationName($data->executor->organizationName);
        }

        $concernedUser = null;
        if (!is_null($data->concernedUser)) {
            $concernedUser = new User(null, null, $data->concernedUser->login);
            if (!is_null($data->concernedUser->id)) {
                $concernedUser->setId($data->concernedUser->id);
            }

            $concernedUser->setOrganizationName($data->concernedOrganizationName);
        }

        $log = new Log(
            $action,
            $data->message,
            $executor,
            $data->concernedOrganizationName,
            $concernedUser
        );
        $log->setDate($date);

        return $log;
    }
}
