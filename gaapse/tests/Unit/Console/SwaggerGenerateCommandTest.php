<?php

declare(strict_types=1);

use Gaapse\App\Settings\SettingsInterface;
use Gaapse\Console\SwaggerGenerateCommand;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;

// OpenAPI attribute constants required by SwaggerGenerateCommand. Defined here so tests
// can run outside the full app bootstrap. Constants are immutable, so we guard with defined().
foreach (
    [
        'OPENAPI_PROVIDER'           => 'TestProvider',
        'OPENAPI_PROVIDER_FULLNAME'  => 'Test Provider Full Name',
        'OPENAPI_SERVER'             => 'https://test.example/api/v1',
        'OPENAPI_SERVER_DESCRIPTION' => 'Test environment for ',
    ] as $openApiConstantName => $openApiConstantValue
) {
    if (!defined($openApiConstantName)) {
        define($openApiConstantName, $openApiConstantValue);
    }
}

/**
 * Create an in-memory SettingsInterface exposing app.root_dir and app.public_dir.
 *
 * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
function makeSwaggerSettings(string $rootDir, string $publicDir): SettingsInterface {
    return new readonly class($rootDir, $publicDir) implements SettingsInterface {
        public function __construct(
            private string $rootDir,
            private string $publicDir,
        ) {
        }

        public function get(string $key = ''): mixed {
            return match ($key) {
                'app.root_dir'   => $this->rootDir,
                'app.public_dir' => $this->publicDir,
                default          => null,
            };
        }
    };
}

/**
 * Unique temp directory for a swagger fixture project root.
 *
 * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
function makeSwaggerTempRoot(): string {
    $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gaapse-swagger-' . bin2hex(random_bytes(6));
    mkdir($path, 0o775, true);

    return $path;
}

/**
 * Create a minimal PHP source file carrying OpenAPI attributes inside a given directory.
 *
 * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
function writeSwaggerFixtureSource(string $sourceDir, string $title = 'Test API'): void {
    if (!is_dir($sourceDir)) {
        mkdir($sourceDir, 0o775, true);
    }

    $uniqueClassSuffix = bin2hex(random_bytes(6));
    $className         = 'TestApiDoc_' . $uniqueClassSuffix;
    $code              = <<<PHP
        <?php
        use OpenApi\\Attributes as OAT;

        #[OAT\\Info(title: '{$title}', version: '1.0.0')]
        class {$className} {
            #[OAT\\Get(path: '/ping', description: 'ping')]
            #[OAT\\Response(response: '200', description: 'OK')]
            public function ping(): void {}
        }
        PHP;

    $filePath = $sourceDir . DIRECTORY_SEPARATOR . $className . '.php';
    file_put_contents($filePath, $code);

    // Required so swagger-php ReflectionAnalyser can resolve the class when scanning the file.
    require_once $filePath;
}

/**
 * Recursively remove a directory.
 *
 * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
function rmdirSwaggerRecursive(string $path): void {
    if (!is_dir($path)) {
        return;
    }

    $items = scandir($path);
    if (false === $items) {
        return;
    }

    foreach ($items as $item) {
        if ('.' === $item) {
            continue;
        }

        if ('..' === $item) {
            continue;
        }

        $full = $path . DIRECTORY_SEPARATOR . $item;
        if (is_dir($full)) {
            rmdirSwaggerRecursive($full);
        } else {
            unlink($full);
        }
    }

    rmdir($path);
}

/**
 * Build a configured CommandTester for the SwaggerGenerateCommand.
 *
 * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
function makeSwaggerCommandTester(SettingsInterface $settings): CommandTester {
    $command     = new SwaggerGenerateCommand($settings);
    $application = new Application();
    $application->addCommand($command);

    return new CommandTester($application->find('app:swagger:generate'));
}

describe('SwaggerGenerateCommand', function (): void {
    /** @var list<string> */
    $tempRootsToRemove = [];

    afterEach(function () use (&$tempRootsToRemove): void {
        foreach ($tempRootsToRemove as $root) {
            rmdirSwaggerRecursive($root);
        }

        $tempRootsToRemove = [];
    });

    test('writes swagger.json to default <public_dir>/resources/api/v1/swagger.json when no options are provided', function () use (&$tempRootsToRemove): void {
        $rootDir             = makeSwaggerTempRoot();
        $tempRootsToRemove[] = $rootDir;

        $sourceDir = $rootDir . DIRECTORY_SEPARATOR . 'src';
        $publicDir = $rootDir . DIRECTORY_SEPARATOR . 'public';
        mkdir($publicDir, 0o775, true);
        writeSwaggerFixtureSource($sourceDir);

        $tester = makeSwaggerCommandTester(makeSwaggerSettings($rootDir, $publicDir));
        $status = $tester->execute([]);

        expect($status)->toBe(0);

        $expected = $publicDir . DIRECTORY_SEPARATOR . 'resources/api/v1/swagger.json';
        expect($expected)->toBeFile();

        $decoded = json_decode((string) file_get_contents($expected), true);
        expect($decoded)->toBeArray()
            ->toHaveKey('openapi')
        ;
    });

    test('respects explicit --output file path', function () use (&$tempRootsToRemove): void {
        $rootDir             = makeSwaggerTempRoot();
        $tempRootsToRemove[] = $rootDir;

        $sourceDir = $rootDir . DIRECTORY_SEPARATOR . 'src';
        $publicDir = $rootDir . DIRECTORY_SEPARATOR . 'public';
        mkdir($publicDir, 0o775, true);
        writeSwaggerFixtureSource($sourceDir);

        $outputFile = $rootDir . DIRECTORY_SEPARATOR . 'custom.json';
        $tester     = makeSwaggerCommandTester(makeSwaggerSettings($rootDir, $publicDir));
        $status     = $tester->execute(['--output' => $outputFile]);

        expect($status)->toBe(0)
            ->and($outputFile)->toBeFile()
        ;
    });

    test('appends default filename when --output points to an existing directory', function () use (&$tempRootsToRemove): void {
        $rootDir             = makeSwaggerTempRoot();
        $tempRootsToRemove[] = $rootDir;

        $sourceDir = $rootDir . DIRECTORY_SEPARATOR . 'src';
        $publicDir = $rootDir . DIRECTORY_SEPARATOR . 'public';
        $outputDir = $rootDir . DIRECTORY_SEPARATOR . 'out';
        mkdir($publicDir, 0o775, true);
        mkdir($outputDir, 0o775, true);
        writeSwaggerFixtureSource($sourceDir);

        $tester = makeSwaggerCommandTester(makeSwaggerSettings($rootDir, $publicDir));
        $status = $tester->execute(['--output' => $outputDir]);

        expect($status)->toBe(0)
            ->and($outputDir . DIRECTORY_SEPARATOR . 'swagger.json')->toBeFile()
        ;
    });

    test('appends default filename when --output ends with a directory separator', function () use (&$tempRootsToRemove): void {
        $rootDir             = makeSwaggerTempRoot();
        $tempRootsToRemove[] = $rootDir;

        $sourceDir = $rootDir . DIRECTORY_SEPARATOR . 'src';
        $publicDir = $rootDir . DIRECTORY_SEPARATOR . 'public';
        mkdir($publicDir, 0o775, true);
        writeSwaggerFixtureSource($sourceDir);

        $outputDirPathWithTrailingSlash = $rootDir . DIRECTORY_SEPARATOR . 'auto-created' . DIRECTORY_SEPARATOR;
        $tester                         = makeSwaggerCommandTester(makeSwaggerSettings($rootDir, $publicDir));
        $status                         = $tester->execute(['--output' => $outputDirPathWithTrailingSlash]);

        expect($status)->toBe(0)
            ->and(rtrim($outputDirPathWithTrailingSlash, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'swagger.json')->toBeFile()
        ;
    });

    test('creates missing output directory', function () use (&$tempRootsToRemove): void {
        $rootDir             = makeSwaggerTempRoot();
        $tempRootsToRemove[] = $rootDir;

        $sourceDir = $rootDir . DIRECTORY_SEPARATOR . 'src';
        $publicDir = $rootDir . DIRECTORY_SEPARATOR . 'public';
        mkdir($publicDir, 0o775, true);
        writeSwaggerFixtureSource($sourceDir);

        $nestedFile = $rootDir . DIRECTORY_SEPARATOR . 'deep/nested/dir/swagger.json';
        $tester     = makeSwaggerCommandTester(makeSwaggerSettings($rootDir, $publicDir));
        $status     = $tester->execute(['--output' => $nestedFile]);

        expect($status)->toBe(0)
            ->and($nestedFile)->toBeFile()
        ;
    });

    test('uses custom --source path when provided', function () use (&$tempRootsToRemove): void {
        $rootDir             = makeSwaggerTempRoot();
        $tempRootsToRemove[] = $rootDir;

        $publicDir = $rootDir . DIRECTORY_SEPARATOR . 'public';
        mkdir($publicDir, 0o775, true);

        $customSourceDir = $rootDir . DIRECTORY_SEPARATOR . 'custom-src';
        writeSwaggerFixtureSource($customSourceDir);

        $tester = makeSwaggerCommandTester(makeSwaggerSettings($rootDir, $publicDir));
        $status = $tester->execute(['--source' => 'custom-src']);

        expect($status)->toBe(0);
        $defaultOutput = $publicDir . DIRECTORY_SEPARATOR . 'resources/api/v1/swagger.json';
        expect($defaultOutput)->toBeFile();

        $decoded = json_decode((string) file_get_contents($defaultOutput), true);
        expect($decoded)->toBeArray()
            ->and($decoded['info']['title'] ?? null)->toBe('Test API')
        ;
    });

    test('fails with a runtime exception when a required OPENAPI_* constant is missing or empty', function (array $openApiConstantOverrides, string $expectedMessageFragment): void {
        // Spawned in a fresh PHP process because OPENAPI_* constants are immutable
        // globals defined once at the top of this test file; we need a clean slate
        // to exercise the "not defined" and "empty" branches of
        // SwaggerGenerateCommand::assertOpenApiConstantsDefined().
        $rootDir   = makeSwaggerTempRoot();
        $sourceDir = $rootDir . DIRECTORY_SEPARATOR . 'src';
        $publicDir = $rootDir . DIRECTORY_SEPARATOR . 'public';
        mkdir($publicDir, 0o775, true);

        try {
            writeSwaggerFixtureSource($sourceDir);

            $autoloadPath = realpath(__DIR__ . '/../../../vendor/autoload.php');
            expect($autoloadPath)->not->toBeFalse();

            $defines = '';
            foreach ($openApiConstantOverrides as $name => $value) {
                $defines .= sprintf("define(%s, %s);\n", var_export($name, true), var_export($value, true));
            }

            $autoloadExport  = var_export($autoloadPath, true);
            $rootDirExport   = var_export($rootDir, true);
            $publicDirExport = var_export($publicDir, true);

            $script = <<<PHP
                <?php
                require {$autoloadExport};
                {$defines}
                \$settings = new class({$rootDirExport}, {$publicDirExport}) implements \\Gaapse\\App\\Settings\\SettingsInterface {
                    public function __construct(private string \$rootDir, private string \$publicDir) {}
                    public function get(string \$key = ''): mixed {
                        return match (\$key) {
                            'app.root_dir'   => \$this->rootDir,
                            'app.public_dir' => \$this->publicDir,
                            default          => null,
                        };
                    }
                };
                \$command     = new \\Gaapse\\Console\\SwaggerGenerateCommand(\$settings);
                \$application = new \\Symfony\\Component\\Console\\Application();
                \$application->addCommand(\$command);
                \$tester = new \\Symfony\\Component\\Console\\Tester\\CommandTester(\$application->find('app:swagger:generate'));
                \$status = \$tester->execute([], ['capture_stderr_separately' => true]);
                fwrite(STDOUT, (string) \$status . "\\n");
                fwrite(STDOUT, \$tester->getErrorOutput());
                PHP;

            $scriptPath = $rootDir . DIRECTORY_SEPARATOR . 'run.php';
            file_put_contents($scriptPath, $script);

            $command = escapeshellcmd(PHP_BINARY) . ' ' . escapeshellarg($scriptPath) . ' 2>&1';
            $output  = (string) shell_exec($command);

            expect($output)->toStartWith("1\n")
                ->toContain($expectedMessageFragment)
            ;
        } finally {
            rmdirSwaggerRecursive($rootDir);
        }
    })->with([
        'missing constants' => [
            [],
            'not defined',
        ],
        'empty constant'    => [
            [
                'OPENAPI_PROVIDER'           => '',
                'OPENAPI_PROVIDER_FULLNAME'  => 'Test Provider Full Name',
                'OPENAPI_SERVER'             => 'https://test.example/api/v1',
                'OPENAPI_SERVER_DESCRIPTION' => 'Test environment',
            ],
            'empty',
        ],
    ]);

    test('fails gracefully when app.root_dir is missing', function (): void {
        $settings = new readonly class implements SettingsInterface {
            public function get(string $key = ''): mixed {
                return null;
            }
        };

        $tester = makeSwaggerCommandTester($settings);
        $status = $tester->execute([], ['capture_stderr_separately' => true]);

        expect($status)->toBe(1)
            ->and($tester->getErrorOutput())->toContain('app.root_dir')
        ;
    });

    test('emits verbose details when -v is provided', function () use (&$tempRootsToRemove): void {
        $rootDir             = makeSwaggerTempRoot();
        $tempRootsToRemove[] = $rootDir;

        $sourceDir = $rootDir . DIRECTORY_SEPARATOR . 'src';
        $publicDir = $rootDir . DIRECTORY_SEPARATOR . 'public';
        mkdir($publicDir, 0o775, true);
        writeSwaggerFixtureSource($sourceDir);

        $tester = makeSwaggerCommandTester(makeSwaggerSettings($rootDir, $publicDir));
        $status = $tester->execute([], ['verbosity' => OutputInterface::VERBOSITY_VERBOSE]);

        expect($status)->toBe(0);

        $display = $tester->getDisplay();
        expect($display)->toContain('Source path: ')
            ->toContain('Output path: ')
            ->toContain('Generation completed in ')
        ;
    });
});
