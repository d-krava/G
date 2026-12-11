<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Console;

use Error;
use MatthiasMullie\Minify\CSS;
use MatthiasMullie\Minify\JS;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Finder\SplFileInfo as FinderSplFileInfo;
use Throwable;

/**
 * Minify CSS and JS assets in public/resources.
 * Run via app CLI: php bin/console.php assets:minify.
 * Composer script gn:minify invokes this via @php bin/console.php assets:minify (full autoload context).
 *
 * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
#[AsCommand(
    name: 'assets:minify',
    description: 'Minify CSS and JS assets in public/resources',
    help: 'Minifies non-minified .css and .js files under public/resources, writing .min.css and .min.js alongside.',
)]
final class MinifyAssetsCommand extends Command {
    private const string RESOURCES_DIR = 'public/resources';

    private const string CSS_DIR = 'css';

    private const string JAVASCRIPT_DIR = 'javascript';

    private const int ONE_KILOBYTE = 1024;

    private const array DETAIL_TABLE_HEADERS = ['Source', 'Target', 'Source size', 'Minified size', 'Reduction'];

    private const array SUMMARY_TABLE_HEADERS = ['', 'Total size', 'Minified size', 'Reduction'];

    /** @var array<string, array{0: string, 1: string}> type => [directory, extension] */
    private const array TYPE_CONFIG = [
        'css' => [self::CSS_DIR, 'css'],
        'js'  => [self::JAVASCRIPT_DIR, 'js'],
    ];

    public function __invoke(
        SymfonyStyle $io,
        #[Option(description: 'List source and target files without writing minified output')]
        bool $dryRun = false,
        #[Option(description: 'Show per-file and total size statistics')]
        bool $showStats = false,
    ): int {
        if ($dryRun) {
            $io->note('Dry run — no files will be written.');
        }

        $io->info('Starting assets minification');

        $displayStats = $showStats || $dryRun;

        try {
            if ($displayStats) {
                $io->section('Minifying CSS files');
            }

            [$cssSource, $cssTarget] = $this->minifyFilesByType($io, 'css', $dryRun, $displayStats);
            if ($displayStats) {
                $io->section('Minifying JS files');
            }

            [$jsSource, $jsTarget] = $this->minifyFilesByType($io, 'js', $dryRun, $displayStats);

            $totalSource = $cssSource + $jsSource;
            if ($displayStats && $totalSource > 0) {
                if ($dryRun) {
                    $this->outputDryRunTotal($io, $totalSource);
                } else {
                    $totalTarget = $cssTarget + $jsTarget;
                    $this->outputStatsSummary($io, $cssSource, $cssTarget, $jsSource, $jsTarget, $totalSource, $totalTarget);
                }
            }

            $io->success($dryRun ? 'Dry run complete.' : 'Successfully finished assets minification');
        } catch (Throwable $throwable) {
            $io->error('Error: ' . $throwable->getMessage());

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }

    private function getResourcesDir(): string {
        return dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . self::RESOURCES_DIR;
    }

    /**
     * @return array<string, string>
     */
    private function getFilesByType(string $type): array {
        $config = self::TYPE_CONFIG[$type] ?? null;
        if (null === $config) {
            throw new Error('Unknown type to process');
        }

        [$typeDir, $typeExt] = $config;

        $basePath = $this->getResourcesDir() . '/' . $typeDir;
        $finder   = Finder::create()
            ->in($basePath)
            ->files()
            ->name('*.' . $typeExt)
            ->notName('*.min.' . $typeExt)
        ;

        $files = [];
        foreach ($finder as $file) {
            $files[$file->getPathname()] = $this->getMinifiedPathName($file);
        }

        return $files;
    }

    private function getMinifiedPathName(FinderSplFileInfo $file): string {
        $base = $file->getBasename('.' . $file->getExtension());

        return $file->getPath() . '/' . $base . '.min.' . $file->getExtension();
    }

    private function formatBytes(int $bytes): string {
        if ($bytes >= self::ONE_KILOBYTE) {
            return round($bytes / self::ONE_KILOBYTE, 1) . ' KB';
        }

        return $bytes . ' B';
    }

    private function reductionPercent(int $sourceSize, int $targetSize): float {
        return $sourceSize > 0 ? round((1 - $targetSize / $sourceSize) * 100, 1) : 0.0;
    }

    /**
     * Output per-file details table and section total (only when showStats).
     *
     * @param array<int, array<string>> $rows Table rows [Source, Target, Source size, Minified size, Reduction]
     */
    private function outputDetails(
        SymfonyStyle $io,
        string $sectionLabel,
        array $rows,
        int $totalSource,
        int $totalTarget,
        bool $dryRun,
    ): void {
        if ([] === $rows) {
            return;
        }

        $io->table(self::DETAIL_TABLE_HEADERS, $rows);
        if (!$dryRun && $totalSource > 0) {
            $reduction = $this->reductionPercent($totalSource, $totalTarget);
            $io->writeln(sprintf(
                '  <comment>%s total: %s → %s (%s%% reduction)</comment>',
                $sectionLabel,
                $this->formatBytes($totalSource),
                $this->formatBytes($totalTarget),
                $reduction
            ));
        }
    }

    private function outputDryRunTotal(SymfonyStyle $io, int $totalSource): void {
        $io->writeln(sprintf(
            '<info>Total source size (dry run): %s</info>',
            $this->formatBytes($totalSource)
        ));
    }

    /**
     * @return array{0: string, 1: string, 2: string, 3: string}
     */
    private function buildSummaryRow(string $label, int $sourceSize, int $targetSize): array {
        $reduction = $sourceSize > 0 ? $this->reductionPercent($sourceSize, $targetSize) . '%' : '—';

        return [
            $label,
            $this->formatBytes($sourceSize),
            $this->formatBytes($targetSize),
            $reduction,
        ];
    }

    private function outputStatsSummary(
        SymfonyStyle $io,
        int $cssSource,
        int $cssTarget,
        int $jsSource,
        int $jsTarget,
        int $totalSource,
        int $totalTarget,
    ): void {
        $io->section('Summary');
        $io->table(
            self::SUMMARY_TABLE_HEADERS,
            [
                $this->buildSummaryRow('CSS', $cssSource, $cssTarget),
                $this->buildSummaryRow('JS', $jsSource, $jsTarget),
                $this->buildSummaryRow('Total', $totalSource, $totalTarget),
            ]
        );
    }

    /**
     * @return array{0: int, 1: int} [totalSourceBytes, totalTargetBytes]
     */
    private function minifyFilesByType(SymfonyStyle $io, string $type, bool $dryRun, bool $showStats): array {
        $files = $this->getFilesByType($type);
        if ([] === $files) {
            if ($showStats) {
                $io->writeln(sprintf('No %s files to minify.', strtoupper($type)));
            }

            return [0, 0];
        }

        $rows        = [];
        $totalSource = 0;
        $totalTarget = 0;
        foreach ($files as $source => $target) {
            $sourceSize = (int) filesize($source);
            $totalSource += $sourceSize;
            if ($dryRun) {
                $rows[] = [
                    basename($source),
                    basename($target),
                    $this->formatBytes($sourceSize),
                    '—',
                    '—',
                ];
                continue;
            }

            if ('css' === $type) {
                $minifier = new CSS($source);
                $minifier->setImportExtensions([]);
                $minifier->minify($target);
            } else {
                $minifier = new JS($source);
                $minifier->minify($target);
            }

            $targetSize = (int) filesize($target);
            $totalTarget += $targetSize;
            $rows[] = [
                basename($source),
                basename($target),
                $this->formatBytes($sourceSize),
                $this->formatBytes($targetSize),
                $this->reductionPercent($sourceSize, $targetSize) . '%',
            ];
        }

        if ($showStats) {
            $this->outputDetails($io, strtoupper($type), $rows, $totalSource, $totalTarget, $dryRun);
        }

        return [$totalSource, $totalTarget];
    }
}
