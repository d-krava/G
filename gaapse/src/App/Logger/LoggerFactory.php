<?php

declare(strict_types=1);

namespace Gaapse\App\Logger;

use Gaapse\App\Settings\SettingsInterface;
use Monolog\Formatter\JsonFormatter;
use Monolog\Formatter\LineFormatter;
use Monolog\Handler\RotatingFileHandler;
use Monolog\Logger;
use Monolog\Processor\PsrLogMessageProcessor;
use Psr\Log\LoggerInterface;

/**
 * LoggerFactory class.
 *
 * @package Gaapse\App\Logger
 *
 * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
class LoggerFactory {
    public function __construct(private readonly SettingsInterface $settings) {
    }

    public function createLogger(string $channel): LoggerInterface {
        $logger = new Logger($channel);

        $filename = sprintf(
            '%s/%s.log',
            $this->settings->get('logger.path'),
            $channel
        );

        $rotatingFileHandler = new RotatingFileHandler(
            $filename,
            7, // Keep logs for 7 days
            $this->settings->get('logger.level'),
            true,
            0o777
        );

        $rotatingFileHandler->setFormatter(new LineFormatter(null, null, false, true));

        $logger->pushHandler($rotatingFileHandler);

        $psr3LogProcessor = new PsrLogMessageProcessor(null, true);
        $logger->pushProcessor($psr3LogProcessor);

        return $logger;
    }

    /**
     * Create a logger configured with JSON formatted records.
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function createJsonLogger(string $channel): LoggerInterface {
        $logger = new Logger($channel);

        $filename = sprintf(
            '%s/%s.log',
            $this->settings->get('logger.path'),
            $channel
        );

        $rotatingFileHandler = new RotatingFileHandler(
            $filename,
            7, // Keep logs for 7 days
            $this->settings->get('logger.level'),
            true,
            0o777
        );

        $rotatingFileHandler->setFormatter(new JsonFormatter());

        $logger->pushHandler($rotatingFileHandler);

        $psr3LogProcessor = new PsrLogMessageProcessor(null, true);
        $logger->pushProcessor($psr3LogProcessor);

        return $logger;
    }
}
