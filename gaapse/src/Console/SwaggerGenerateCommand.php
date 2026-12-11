<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Console;

use Gaapse\App\Settings\SettingsInterface;
use InvalidArgumentException;
use OpenApi\Generator;
use RuntimeException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Filesystem\Path;
use Throwable;

/**
 * Generate OpenAPI documentation via PHP API.
 *
 * Replaces the legacy `gn:swagger-update` composer script which shelled out to
 * `vendor/bin/openapi`. Uses zircote/swagger-php's Generator directly. The
 * OPENAPI_* constants referenced by API attributes are defined by the app
 * bootstrap (`src/App/bootstrap/settings.php`), so no extra bootstrap step
 * is needed when the command runs in application context.
 *
 * @see https://zircote.com/swagger-php/reference/generator.html
 *
 * Notes for back-porting to Symfony Console 5.x / 6.x (pre-7.4):
 *   - The invokable command pattern (`__invoke` with auto-wired arguments)
 *     is only supported as of Symfony Console 7.4. On 5.x/6.x, replace
 *     `__invoke(SymfonyStyle $io, #[Option] ...)` with:
 *       protected function configure(): void {
 *           $this
 *               ->addOption('output', null, InputOption::VALUE_REQUIRED, '...')
 *               ->addOption('source', null, InputOption::VALUE_REQUIRED, '...');
 *       }
 *       protected function execute(InputInterface $input, OutputInterface $output): int {
 *           $io     = new SymfonyStyle($input, $output);
 *           $outOpt = $input->getOption('output');
 *           $srcOpt = $input->getOption('source');
 *           // ...existing body...
 *       }
 *   - The `#[AsCommand]` attribute exists from Symfony 5.3+, so it can stay.
 *     On older versions, declare the name via `protected static $defaultName`
 *     (and `$defaultDescription` on 6.1+).
 *   - The `#[Option]` PHP attribute is 7.4+. Remove it and declare options in
 *     `configure()` as shown above.
 *   - `SymfonyStyle::getErrorStyle()` is available since 3.4, so no change.
 *   - `Path::canonicalize()` (symfony/filesystem) is stable since 5.4+.
 *   - `Application::addCommand()` is the 7.4 replacement of `add()`. On
 *     5.x/6.x, register the command via `$application->add($command)`.
 *
 * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
#[AsCommand(
    name: 'app:swagger:generate',
    description: 'Generate OpenAPI JSON document from source attributes',
    help: 'Generates the OpenAPI JSON specification with zircote/swagger-php Generator.',
)]
final class SwaggerGenerateCommand extends Command {
    private const string DEFAULT_SOURCE_RELATIVE_PATH = 'src';

    private const string DEFAULT_OUTPUT_RELATIVE_DIR = 'resources/api/v1';

    private const string DEFAULT_OUTPUT_FILENAME = 'swagger.json';

    /** @var list<string> */
    private const array REQUIRED_OPENAPI_CONSTANTS = [
        'OPENAPI_PROVIDER',
        'OPENAPI_PROVIDER_FULLNAME',
        'OPENAPI_SERVER',
        'OPENAPI_SERVER_DESCRIPTION',
    ];

    public function __construct(
        private readonly SettingsInterface $settings,
    ) {
        parent::__construct();
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option(
            description: 'Output file path (absolute, or relative to project root).' . "\n"
            . 'A directory is accepted and "' . self::DEFAULT_OUTPUT_FILENAME . '" will be appended.' . "\n"
            . 'Default: <app.public_dir>/' . self::DEFAULT_OUTPUT_RELATIVE_DIR . '/' . self::DEFAULT_OUTPUT_FILENAME
        )]
        ?string $output = null,
        #[Option(
            description: 'Source path (absolute, or relative to project root).' . "\n"
            . 'Default: <app.root_dir>/' . self::DEFAULT_SOURCE_RELATIVE_PATH
        )]
        ?string $source = null,
    ): int {
        $errorOutput = $io->getErrorStyle();

        try {
            $this->assertOpenApiConstantsDefined();

            $rootDir   = $this->getRequiredPathSetting('app.root_dir');
            $publicDir = $this->getRequiredPathSetting('app.public_dir');

            $sourcePath = $this->resolvePath($rootDir, $source ?? self::DEFAULT_SOURCE_RELATIVE_PATH);
            $outputPath = $this->resolveOutputPath($rootDir, $publicDir, $output);

            $this->ensureOutputDirectory($outputPath);

            if ($io->isVerbose()) {
                $io->writeln(sprintf('Source path: %s', $sourcePath));
                $io->writeln(sprintf('Output path: %s', $outputPath));
            }

            $start   = microtime(true);
            $openApi = new Generator()->generate([$sourcePath]);
            $this->atomicWrite($outputPath, $openApi->toJson());
            $elapsedMilliseconds = (int) round((microtime(true) - $start) * 1000);

            if ($io->isVerbose()) {
                $io->writeln(sprintf('Generation completed in %d ms', $elapsedMilliseconds));
            }

            $io->success(sprintf(
                'OpenAPI JSON generated: %s',
                Path::canonicalize($outputPath)
            ));

            return Command::SUCCESS;
        } catch (Throwable $throwable) {
            $errorOutput->error('Error: ' . $throwable->getMessage());

            return Command::FAILURE;
        }
    }

    private function assertOpenApiConstantsDefined(): void {
        foreach (self::REQUIRED_OPENAPI_CONSTANTS as $constantName) {
            if (!defined($constantName)) {
                throw new RuntimeException(sprintf('Required OpenAPI constant "%s" is not defined.', $constantName));
            }

            $value = constant($constantName);
            if (!is_string($value) || '' === $value) {
                throw new RuntimeException(sprintf('Required OpenAPI constant "%s" is empty.', $constantName));
            }
        }
    }

    private function getRequiredPathSetting(string $key): string {
        $value = $this->settings->get($key);
        if (!is_string($value) || '' === $value) {
            throw new RuntimeException(sprintf('Missing required setting "%s".', $key));
        }

        return $value;
    }

    private function resolvePath(string $rootDir, string $path): string {
        $normalizedPath = trim($path);
        if ('' === $normalizedPath) {
            throw new InvalidArgumentException('Path cannot be empty.');
        }

        if (str_starts_with($normalizedPath, DIRECTORY_SEPARATOR)) {
            return $normalizedPath;
        }

        return $rootDir . DIRECTORY_SEPARATOR . $normalizedPath;
    }

    private function resolveOutputPath(string $rootDir, string $publicDir, ?string $output): string {
        if (null === $output || '' === trim($output)) {
            return $publicDir . DIRECTORY_SEPARATOR . self::DEFAULT_OUTPUT_RELATIVE_DIR . DIRECTORY_SEPARATOR . self::DEFAULT_OUTPUT_FILENAME;
        }

        $resolved = $this->resolvePath($rootDir, $output);
        if (is_dir($resolved) || str_ends_with($resolved, DIRECTORY_SEPARATOR)) {
            return rtrim($resolved, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . self::DEFAULT_OUTPUT_FILENAME;
        }

        return $resolved;
    }

    private function ensureOutputDirectory(string $outputPath): void {
        $outputDirectory = dirname($outputPath);
        if (!is_dir($outputDirectory) && !mkdir($outputDirectory, 0o775, true) && !is_dir($outputDirectory)) {
            throw new RuntimeException(sprintf('Unable to create output directory "%s".', $outputDirectory));
        }
    }

    private function atomicWrite(string $outputPath, string $content): void {
        $temporaryPath = $outputPath . '.tmp';
        if (false === file_put_contents($temporaryPath, $content)) {
            throw new RuntimeException(sprintf('Unable to write OpenAPI JSON to "%s".', $temporaryPath));
        }

        if (!rename($temporaryPath, $outputPath)) {
            @unlink($temporaryPath);

            throw new RuntimeException(sprintf('Unable to move OpenAPI JSON to "%s".', $outputPath));
        }
    }
}
