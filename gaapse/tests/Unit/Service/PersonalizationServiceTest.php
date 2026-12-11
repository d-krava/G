<?php

/**
 * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */

declare(strict_types=1);

use Gaapse\App\Settings\SettingsInterface;
use Gaapse\Service\PersonalizationService;
use Slim\Views\Twig;
use Twig\Loader\FilesystemLoader;

/**
 * @param array<string, mixed>|null       $personalizationData
 * @param list<array<string, mixed>>|null $personalizationInputs
 *
 * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
function makePersonalizationSettings(
    string $rootDir,
    ?array $personalizationData = ['entity' => 'Gironde Numérique'],
    ?array $personalizationInputs = [[
        'type'           => 'css',
        'templates_path' => 'css',
        'output_path'    => 'public/resources/css',
        'templates'      => ['header.css.twig'],
    ]],
): SettingsInterface {
    return new readonly class($rootDir, $personalizationData, $personalizationInputs) implements SettingsInterface {
        /**
         * @param array<string, mixed>|null       $personalizationData
         * @param list<array<string, mixed>>|null $personalizationInputs
         */
        public function __construct(
            private string $rootDir,
            private ?array $personalizationData,
            private ?array $personalizationInputs,
        ) {
        }

        public function get(string $key = ''): mixed {
            if ('app.root_dir' === $key) {
                return $this->rootDir;
            }

            if ('twig.templates_path' === $key) {
                return $this->rootDir . DIRECTORY_SEPARATOR . 'templates';
            }

            if ('app.personalization' === $key) {
                return $this->personalizationData;
            }

            if ('app.personalization_inputs' === $key) {
                return $this->personalizationInputs;
            }

            return null;
        }
    };
}

/**
 * Unique temp directory path for a personalization fixture (not created on disk yet).
 *
 * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
function makePersonalizationTempRoot(): string {
    return sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gaapse-personalization-' . bin2hex(random_bytes(6));
}

/**
 * Standard `templates/personalization/css` and `public/resources/css` paths under a project root.
 *
 * @return array{templatesCss: string, outputCss: string}
 *
 * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
function personalizationCssFixtureDirs(string $projectRoot): array {
    $templatesCss = $projectRoot . DIRECTORY_SEPARATOR . 'templates' . DIRECTORY_SEPARATOR . 'personalization' . DIRECTORY_SEPARATOR . 'css';
    $outputCss    = $projectRoot . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'resources' . DIRECTORY_SEPARATOR . 'css';

    return ['templatesCss' => $templatesCss, 'outputCss' => $outputCss];
}

/**
 * Slim Twig instance with loader rooted at `{projectRoot}/templates`.
 *
 * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
function twigForPersonalizationProject(string $projectRoot): Twig {
    return new Twig(new FilesystemLoader($projectRoot . DIRECTORY_SEPARATOR . 'templates'));
}

/**
 * Remove a directory tree (for test teardown).
 *
 * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
function deleteDirectoryRecursive(string $path): void {
    $path = rtrim($path, DIRECTORY_SEPARATOR);
    if ('' === $path || !is_dir($path)) {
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
            deleteDirectoryRecursive($full);
        } else {
            unlink($full);
        }
    }

    rmdir($path);
}

describe('PersonalizationService', function (): void {
    /** @var list<string> */
    $tempRootsToRemove = [];

    afterEach(function () use (&$tempRootsToRemove): void {
        foreach ($tempRootsToRemove as $root) {
            deleteDirectoryRecursive($root);
        }

        $tempRootsToRemove = [];
    });

    // ---- buildRenderPlan throws (validation) ----

    test('buildRenderPlan throws when an input is missing templates_path', function () use (&$tempRootsToRemove): void {
        $projectRoot         = makePersonalizationTempRoot();
        $tempRootsToRemove[] = $projectRoot;

        ['templatesCss' => $templatesDir, 'outputCss' => $outputDir] = personalizationCssFixtureDirs($projectRoot);
        mkdir($templatesDir, 0o775, true);
        mkdir($outputDir, 0o775, true);
        file_put_contents($templatesDir . DIRECTORY_SEPARATOR . 'header.css.twig', 'x');

        $settings = makePersonalizationSettings(
            $projectRoot,
            ['entity' => 'Gironde Numérique'],
            [[
                'type'        => 'css',
                'output_path' => 'public/resources/css',
                'templates'   => ['header.css.twig'],
            ]],
        );

        $service = new PersonalizationService(twigForPersonalizationProject($projectRoot), $settings);

        expect(fn (): array => $service->buildRenderPlan())->toThrow(RuntimeException::class, 'missing "templates_path"');
    });

    test('buildRenderPlan includes input index in exception message', function () use (&$tempRootsToRemove): void {
        $projectRoot         = makePersonalizationTempRoot();
        $tempRootsToRemove[] = $projectRoot;

        ['templatesCss' => $templatesDir, 'outputCss' => $outputDir] = personalizationCssFixtureDirs($projectRoot);
        mkdir($templatesDir, 0o775, true);
        mkdir($outputDir, 0o775, true);
        file_put_contents($templatesDir . DIRECTORY_SEPARATOR . 'header.css.twig', 'x');

        $settings = makePersonalizationSettings(
            $projectRoot,
            ['entity' => 'Gironde Numérique'],
            [
                [
                    'type'           => 'css',
                    'templates_path' => 'css',
                    'output_path'    => 'public/resources/css',
                    'templates'      => ['header.css.twig'],
                ],
                [
                    'type'        => 'css',
                    'output_path' => 'public/resources/css',
                    'templates'   => ['header.css.twig'],
                    // Missing templates_path on purpose.
                ],
            ],
        );

        $service = new PersonalizationService(twigForPersonalizationProject($projectRoot), $settings);

        $caught = null;
        try {
            $service->buildRenderPlan();
        } catch (RuntimeException $runtimeException) {
            $caught = $runtimeException;
        }

        expect($caught)->not->toBeNull()
            ->and($caught->getMessage())->toContain('input #1')
        ;
    });

    test('buildRenderPlan throws when an input is missing templates array', function () use (&$tempRootsToRemove): void {
        $projectRoot         = makePersonalizationTempRoot();
        $tempRootsToRemove[] = $projectRoot;

        ['templatesCss' => $templatesDir, 'outputCss' => $outputDir] = personalizationCssFixtureDirs($projectRoot);
        mkdir($templatesDir, 0o775, true);
        mkdir($outputDir, 0o775, true);
        file_put_contents($templatesDir . DIRECTORY_SEPARATOR . 'header.css.twig', 'x');

        $settings = makePersonalizationSettings(
            $projectRoot,
            ['entity' => 'Gironde Numérique'],
            [[
                'type'           => 'css',
                'templates_path' => 'css',
                'output_path'    => 'public/resources/css',
            ]],
        );

        $service = new PersonalizationService(twigForPersonalizationProject($projectRoot), $settings);

        expect(fn (): array => $service->buildRenderPlan())->toThrow(RuntimeException::class, 'missing "templates" array');
    });

    test('buildRenderPlan throws when an input is missing output_path', function () use (&$tempRootsToRemove): void {
        $projectRoot         = makePersonalizationTempRoot();
        $tempRootsToRemove[] = $projectRoot;

        ['templatesCss' => $templatesDir] = personalizationCssFixtureDirs($projectRoot);
        mkdir($templatesDir, 0o775, true);
        file_put_contents($templatesDir . DIRECTORY_SEPARATOR . 'header.css.twig', 'x');

        $settings = makePersonalizationSettings(
            $projectRoot,
            ['entity' => 'Gironde Numérique'],
            [[
                'type'           => 'css',
                'templates_path' => 'css',
                'templates'      => ['header.css.twig'],
            ]],
        );

        $service = new PersonalizationService(twigForPersonalizationProject($projectRoot), $settings);

        expect(fn (): array => $service->buildRenderPlan())->toThrow(RuntimeException::class, 'missing "output_path"');
    });

    test('buildRenderPlan throws when templates_path is empty after trim', function () use (&$tempRootsToRemove): void {
        $projectRoot         = makePersonalizationTempRoot();
        $tempRootsToRemove[] = $projectRoot;

        ['templatesCss' => $templatesDir, 'outputCss' => $outputDir] = personalizationCssFixtureDirs($projectRoot);
        mkdir($templatesDir, 0o775, true);
        mkdir($outputDir, 0o775, true);
        file_put_contents($templatesDir . DIRECTORY_SEPARATOR . 'header.css.twig', 'x');

        $settings = makePersonalizationSettings(
            $projectRoot,
            ['entity' => 'Gironde Numérique'],
            [[
                'type'           => 'css',
                'templates_path' => '  /  ',
                'output_path'    => 'public/resources/css',
                'templates'      => ['header.css.twig'],
            ]],
        );

        $service = new PersonalizationService(twigForPersonalizationProject($projectRoot), $settings);

        expect(fn (): array => $service->buildRenderPlan())->toThrow(RuntimeException::class, '"templates_path" cannot be empty');
    });

    test('buildRenderPlan throws when templates is not an array', function () use (&$tempRootsToRemove): void {
        $projectRoot         = makePersonalizationTempRoot();
        $tempRootsToRemove[] = $projectRoot;

        ['templatesCss' => $templatesDir, 'outputCss' => $outputDir] = personalizationCssFixtureDirs($projectRoot);
        mkdir($templatesDir, 0o775, true);
        mkdir($outputDir, 0o775, true);
        file_put_contents($templatesDir . DIRECTORY_SEPARATOR . 'header.css.twig', 'x');

        $settings = makePersonalizationSettings(
            $projectRoot,
            ['entity' => 'Gironde Numérique'],
            [[
                'type'           => 'css',
                'templates_path' => 'css',
                'output_path'    => 'public/resources/css',
                'templates'      => 'header.css.twig',
            ]],
        );

        $service = new PersonalizationService(twigForPersonalizationProject($projectRoot), $settings);

        expect(fn (): array => $service->buildRenderPlan())->toThrow(RuntimeException::class, 'missing "templates" array');
    });

    test('buildRenderPlan throws when templates_path is not a string', function () use (&$tempRootsToRemove): void {
        $projectRoot         = makePersonalizationTempRoot();
        $tempRootsToRemove[] = $projectRoot;

        ['templatesCss' => $templatesDir, 'outputCss' => $outputDir] = personalizationCssFixtureDirs($projectRoot);
        mkdir($templatesDir, 0o775, true);
        mkdir($outputDir, 0o775, true);
        file_put_contents($templatesDir . DIRECTORY_SEPARATOR . 'header.css.twig', 'x');

        $settings = makePersonalizationSettings(
            $projectRoot,
            ['entity' => 'Gironde Numérique'],
            [[
                'type'           => 'css',
                'templates_path' => ['css'],
                'output_path'    => 'public/resources/css',
                'templates'      => ['header.css.twig'],
            ]],
        );

        $service = new PersonalizationService(twigForPersonalizationProject($projectRoot), $settings);

        expect(fn (): array => $service->buildRenderPlan())->toThrow(RuntimeException::class, 'missing "templates_path"');
    });

    test('buildRenderPlan throws when an explicit templates file does not exist', function () use (&$tempRootsToRemove): void {
        $projectRoot         = makePersonalizationTempRoot();
        $tempRootsToRemove[] = $projectRoot;

        ['templatesCss' => $templatesDir, 'outputCss' => $outputDir] = personalizationCssFixtureDirs($projectRoot);
        mkdir($templatesDir, 0o775, true);
        mkdir($outputDir, 0o775, true);
        file_put_contents($templatesDir . DIRECTORY_SEPARATOR . 'header.css.twig', 'x');

        $settings = makePersonalizationSettings(
            $projectRoot,
            ['entity' => 'Gironde Numérique'],
            [[
                'type'           => 'css',
                'templates_path' => 'css',
                'output_path'    => 'public/resources/css',
                'templates'      => ['missing.css.twig'],
            ]],
        );

        $service = new PersonalizationService(twigForPersonalizationProject($projectRoot), $settings);

        expect(fn (): array => $service->buildRenderPlan())->toThrow(RuntimeException::class, 'template not found');
    });

    test('buildRenderPlan throws when output_path is not a string', function () use (&$tempRootsToRemove): void {
        $projectRoot         = makePersonalizationTempRoot();
        $tempRootsToRemove[] = $projectRoot;

        ['templatesCss' => $templatesDir, 'outputCss' => $outputDir] = personalizationCssFixtureDirs($projectRoot);
        mkdir($templatesDir, 0o775, true);
        mkdir($outputDir, 0o775, true);
        file_put_contents($templatesDir . DIRECTORY_SEPARATOR . 'header.css.twig', 'x');

        $settings = makePersonalizationSettings(
            $projectRoot,
            ['entity' => 'Gironde Numérique'],
            [[
                'type'           => 'css',
                'templates_path' => 'css',
                'output_path'    => ['public/resources/css'],
                'templates'      => ['header.css.twig'],
            ]],
        );

        $service = new PersonalizationService(twigForPersonalizationProject($projectRoot), $settings);

        expect(fn (): array => $service->buildRenderPlan())->toThrow(RuntimeException::class, 'missing "output_path"');
    });

    // ---- personalize throws (runtime config / filesystem) ----

    test('personalize throws when app.personalization_inputs is missing', function () use (&$tempRootsToRemove): void {
        $projectRoot         = makePersonalizationTempRoot();
        $tempRootsToRemove[] = $projectRoot;

        ['templatesCss' => $templatesDir] = personalizationCssFixtureDirs($projectRoot);
        mkdir($templatesDir, 0o775, true);
        file_put_contents($templatesDir . DIRECTORY_SEPARATOR . 'header.css.twig', 'Hello {{ entity }}');

        $service = new PersonalizationService(
            twigForPersonalizationProject($projectRoot),
            makePersonalizationSettings($projectRoot, ['entity' => 'Gironde Numérique'], null),
        );

        expect(fn (): array => $service->personalize())->toThrow(RuntimeException::class, 'app.personalization_inputs');
    });

    test('personalize throws when app.personalization is missing', function () use (&$tempRootsToRemove): void {
        $projectRoot         = makePersonalizationTempRoot();
        $tempRootsToRemove[] = $projectRoot;

        ['templatesCss' => $templatesDir] = personalizationCssFixtureDirs($projectRoot);
        mkdir($templatesDir, 0o775, true);
        file_put_contents($templatesDir . DIRECTORY_SEPARATOR . 'header.css.twig', 'Hello {{ entity }}');

        $service = new PersonalizationService(
            twigForPersonalizationProject($projectRoot),
            makePersonalizationSettings($projectRoot, null),
        );

        expect(fn (): array => $service->personalize())->toThrow(RuntimeException::class, 'app.personalization');
    });

    test('personalize throws when output directory is not writable', function () use (&$tempRootsToRemove): void {
        $projectRoot         = makePersonalizationTempRoot();
        $tempRootsToRemove[] = $projectRoot;

        ['templatesCss' => $templatesDir, 'outputCss' => $outputDir] = personalizationCssFixtureDirs($projectRoot);
        mkdir($templatesDir, 0o775, true);
        mkdir($outputDir, 0o775, true);
        file_put_contents($templatesDir . DIRECTORY_SEPARATOR . 'header.css.twig', 'Hello {{ entity }}');

        $settings = makePersonalizationSettings($projectRoot);
        $service  = new PersonalizationService(twigForPersonalizationProject($projectRoot), $settings);
        $plan     = $service->buildRenderPlan();

        // chmod on a directory is unreliable in CI (php:8.3-cli runs as root). A directory at the
        // target file path makes file_put_contents fail for any user, including root.
        mkdir($outputDir . DIRECTORY_SEPARATOR . 'header.css', 0o755);

        set_error_handler(static fn (int $errno, string $errstr): bool => E_WARNING === $errno && str_contains($errstr, 'file_put_contents'));
        try {
            expect(fn (): array => $service->personalize($plan))->toThrow(RuntimeException::class, 'Could not write rendered template to:');
        } finally {
            restore_error_handler();
        }
    });

    // ---- buildRenderPlan success ----

    test('buildRenderPlan expands wildcard to template-target mapping', function () use (&$tempRootsToRemove): void {
        $projectRoot         = makePersonalizationTempRoot();
        $tempRootsToRemove[] = $projectRoot;

        ['templatesCss' => $templatesDir, 'outputCss' => $outputDir] = personalizationCssFixtureDirs($projectRoot);
        mkdir($templatesDir, 0o775, true);
        mkdir($outputDir, 0o775, true);
        file_put_contents($templatesDir . DIRECTORY_SEPARATOR . 'header.css.twig', 'header');
        file_put_contents($templatesDir . DIRECTORY_SEPARATOR . 'portail.css.twig', 'portail');

        $settings = makePersonalizationSettings(
            $projectRoot,
            ['entity' => 'Gironde Numérique'],
            [[
                'type'           => 'css',
                'templates_path' => 'css',
                'output_path'    => 'public/resources/css',
                'templates'      => ['*'],
            ]]
        );

        $service = new PersonalizationService(twigForPersonalizationProject($projectRoot), $settings);
        $plan    = $service->buildRenderPlan();

        expect($plan)->toHaveCount(2)
            ->and($plan[0])->toHaveKeys(['type', 'sourceTemplate', 'targetPath'])
        ;

        $sources = array_column($plan, 'sourceTemplate');
        expect($sources)->toContain('personalization/css/header.css.twig')
            ->toContain('personalization/css/portail.css.twig')
        ;
    });

    test('buildRenderPlan respects explicit template list', function () use (&$tempRootsToRemove): void {
        $projectRoot         = makePersonalizationTempRoot();
        $tempRootsToRemove[] = $projectRoot;

        ['templatesCss' => $templatesDir, 'outputCss' => $outputDir] = personalizationCssFixtureDirs($projectRoot);
        mkdir($templatesDir, 0o775, true);
        mkdir($outputDir, 0o775, true);
        file_put_contents($templatesDir . DIRECTORY_SEPARATOR . 'header.css.twig', 'header');
        file_put_contents($templatesDir . DIRECTORY_SEPARATOR . 'portail.css.twig', 'portail');

        $settings = makePersonalizationSettings(
            $projectRoot,
            ['entity' => 'Gironde Numérique'],
            [[
                'type'           => 'css',
                'templates_path' => 'css',
                'output_path'    => 'public/resources/css',
                'templates'      => ['header.css.twig'],
            ]]
        );

        $service = new PersonalizationService(twigForPersonalizationProject($projectRoot), $settings);
        $plan    = $service->buildRenderPlan();

        expect($plan)->toHaveCount(1)
            ->and($plan[0])->toMatchArray(['sourceTemplate' => 'personalization/css/header.css.twig', 'targetPath' => 'public/resources/css' . DIRECTORY_SEPARATOR . 'header.css'])
        ;
    });

    test('buildRenderPlan merges multiple personalization inputs', function () use (&$tempRootsToRemove): void {
        $projectRoot         = makePersonalizationTempRoot();
        $tempRootsToRemove[] = $projectRoot;

        $cssDir = $projectRoot . DIRECTORY_SEPARATOR . 'templates' . DIRECTORY_SEPARATOR . 'personalization' . DIRECTORY_SEPARATOR . 'css';
        $jsDir  = $projectRoot . DIRECTORY_SEPARATOR . 'templates' . DIRECTORY_SEPARATOR . 'personalization' . DIRECTORY_SEPARATOR . 'js';
        $outCss = $projectRoot . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'resources' . DIRECTORY_SEPARATOR . 'css';
        $outJs  = $projectRoot . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'resources' . DIRECTORY_SEPARATOR . 'js';
        mkdir($cssDir, 0o775, true);
        mkdir($jsDir, 0o775, true);
        mkdir($outCss, 0o775, true);
        mkdir($outJs, 0o775, true);
        file_put_contents($cssDir . DIRECTORY_SEPARATOR . 'a.css.twig', 'a');
        file_put_contents($jsDir . DIRECTORY_SEPARATOR . 'b.css.twig', 'b');

        $settings = makePersonalizationSettings(
            $projectRoot,
            ['entity' => 'Gironde Numérique'],
            [
                [
                    'type'           => 'css',
                    'templates_path' => 'css',
                    'output_path'    => 'public/resources/css',
                    'templates'      => ['a.css.twig'],
                ],
                [
                    'type'           => 'js',
                    'templates_path' => 'js',
                    'output_path'    => 'public/resources/js',
                    'templates'      => ['b.css.twig'],
                ],
            ],
        );

        $service = new PersonalizationService(twigForPersonalizationProject($projectRoot), $settings);
        $plan    = $service->buildRenderPlan();

        expect($plan)->toHaveCount(2);
        $sources = array_column($plan, 'sourceTemplate');
        expect($sources)->toContain('personalization/css/a.css.twig')
            ->toContain('personalization/js/b.css.twig')
        ;
    });

    // ---- personalize success ----

    test('personalize renders templates and writes output files', function () use (&$tempRootsToRemove): void {
        $projectRoot         = makePersonalizationTempRoot();
        $tempRootsToRemove[] = $projectRoot;

        ['templatesCss' => $templatesDir, 'outputCss' => $outputDir] = personalizationCssFixtureDirs($projectRoot);
        mkdir($templatesDir, 0o775, true);
        mkdir($outputDir, 0o775, true);
        file_put_contents($templatesDir . DIRECTORY_SEPARATOR . 'header.css.twig', 'Hello {{ entity }}');

        $settings = makePersonalizationSettings($projectRoot);
        $service  = new PersonalizationService(twigForPersonalizationProject($projectRoot), $settings);
        $plan     = $service->buildRenderPlan();
        $results  = $service->personalize($plan);

        expect($results)->toHaveCount(1)
            ->and($results[0])->toHaveKeys(['type', 'sourceTemplate', 'targetPath', 'bytesWritten'])
            ->and($results[0]['bytesWritten'])->toBe(strlen('Hello Gironde Numérique'))
        ;

        $writtenFile = $outputDir . DIRECTORY_SEPARATOR . 'header.css';
        expect($writtenFile)->toBeFile()
            ->and(file_get_contents($writtenFile))->toBe('Hello Gironde Numérique')
        ;
    });

    test('personalize writes files for multiple personalization inputs', function () use (&$tempRootsToRemove): void {
        $projectRoot         = makePersonalizationTempRoot();
        $tempRootsToRemove[] = $projectRoot;

        $cssDir = $projectRoot . DIRECTORY_SEPARATOR . 'templates' . DIRECTORY_SEPARATOR . 'personalization' . DIRECTORY_SEPARATOR . 'css';
        $jsDir  = $projectRoot . DIRECTORY_SEPARATOR . 'templates' . DIRECTORY_SEPARATOR . 'personalization' . DIRECTORY_SEPARATOR . 'js';
        $outCss = $projectRoot . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'resources' . DIRECTORY_SEPARATOR . 'css';
        $outJs  = $projectRoot . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'resources' . DIRECTORY_SEPARATOR . 'js';
        mkdir($cssDir, 0o775, true);
        mkdir($jsDir, 0o775, true);
        mkdir($outCss, 0o775, true);
        mkdir($outJs, 0o775, true);
        file_put_contents($cssDir . DIRECTORY_SEPARATOR . 'a.css.twig', 'A{{ entity }}');
        file_put_contents($jsDir . DIRECTORY_SEPARATOR . 'b.css.twig', 'B{{ entity }}');

        $settings = makePersonalizationSettings(
            $projectRoot,
            ['entity' => 'X'],
            [
                [
                    'type'           => 'css',
                    'templates_path' => 'css',
                    'output_path'    => 'public/resources/css',
                    'templates'      => ['a.css.twig'],
                ],
                [
                    'type'           => 'js',
                    'templates_path' => 'js',
                    'output_path'    => 'public/resources/js',
                    'templates'      => ['b.css.twig'],
                ],
            ],
        );

        $service = new PersonalizationService(twigForPersonalizationProject($projectRoot), $settings);
        $plan    = $service->buildRenderPlan();
        $results = $service->personalize($plan);

        expect($results)->toHaveCount(2)
            ->and(file_get_contents($outCss . DIRECTORY_SEPARATOR . 'a.css'))->toBe('AX')
            ->and(file_get_contents($outJs . DIRECTORY_SEPARATOR . 'b.css'))->toBe('BX')
        ;
    });
});
