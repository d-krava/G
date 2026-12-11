<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Console;

use Gaapse\Service\PersonalizationService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Throwable;

/**
 * Render personalization templates to output files.
 *
 * This command delegates planning and rendering to `PersonalizationService`.
 *
 * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
#[AsCommand(
    name: 'app:personalize',
    description: 'Render personalization templates to output files',
    help: 'Renders personalization templates described by PERSONALIZATION_CONF / personalization.json into configured output_path(s).',
)]
final class PersonalizeAppCommand extends Command {
    private const int BYTES_UNITS_FACTOR = 1024;

    /**
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function __construct(
        private readonly PersonalizationService $personalizationService,
    ) {
        parent::__construct();
    }

    /**
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function __invoke(
        SymfonyStyle $io,
        #[Option(description: 'List source and target files without writing output files')]
        bool $dryRun = false,
    ): int {
        $io->title('Executing personalization script');

        try {
            $plan = $this->personalizationService->buildRenderPlan();
            if ([] === $plan) {
                $io->warning('No personalization templates to process.');

                return Command::SUCCESS;
            }

            if ($dryRun) {
                $previewRows = [];
                foreach ($plan as $item) {
                    $previewRows[] = [
                        strtoupper($item['type']),
                        $item['sourceTemplate'],
                        $item['targetPath'],
                    ];
                }

                $io->table(['Type', 'Source template', 'Target file'], $previewRows);
                $io->success('Dry run complete.');

                return Command::SUCCESS;
            }

            $results    = $this->personalizationService->personalize($plan);
            $resultRows = [];
            foreach ($results as $result) {
                $resultRows[] = [
                    strtoupper($result['type']),
                    $result['sourceTemplate'],
                    $result['targetPath'],
                    $this->formatHumanFileSize($result['bytesWritten']),
                ];
            }

            $io->table(['Type', 'Source template', 'Target file', 'Generated file size'], $resultRows);

            $io->success('Successfully finished personalization templates rendering');

            return Command::SUCCESS;
        } catch (Throwable $throwable) {
            $io->error('Error: ' . $throwable->getMessage());

            return Command::FAILURE;
        }
    }

    /**
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    private function formatHumanFileSize(int $bytes): string {
        if ($bytes < self::BYTES_UNITS_FACTOR) {
            return $bytes . ' B';
        }

        $kb = $bytes / self::BYTES_UNITS_FACTOR;
        if ($kb < self::BYTES_UNITS_FACTOR) {
            return round($kb, 1) . ' KB';
        }

        $mb = $kb / self::BYTES_UNITS_FACTOR;
        if ($mb < self::BYTES_UNITS_FACTOR) {
            return round($mb, 1) . ' MB';
        }

        return round($mb / self::BYTES_UNITS_FACTOR, 1) . ' GB';
    }
}
