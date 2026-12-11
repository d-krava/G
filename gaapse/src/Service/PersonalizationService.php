<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Service;

use Gaapse\App\Settings\SettingsInterface;
use RuntimeException;
use Slim\Views\Twig;
use Symfony\Component\Finder\Finder;

/**
 * Service responsible for rendering "personalization" Twig templates to output files.
 *
 * This service uses the application's Slim Twig view (`fetch()`), including default view variables.
 *
 * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
final readonly class PersonalizationService {
    // @phpstan-ignore typeCoverage.constantTypeCoverage
    public const string DEFAULT_PERSONALIZATION_FILE = 'personalization.json';

    /** Directory name under `twig.templates_path` and Twig logical path prefix for personalization sources. */
    // @phpstan-ignore typeCoverage.constantTypeCoverage
    private const string PERSONALIZATION_TEMPLATES_SEGMENT = 'personalization';

    private string $rootDir;

    private string $personalizationTemplateDir;

    public function __construct(
        private Twig $twig,
        private SettingsInterface $settings,
    ) {
        $this->rootDir                    = (string) $this->settings->get('app.root_dir');
        $this->personalizationTemplateDir = $this->buildPersonalizationTemplateDir();
    }

    /**
     * Build absolute path to personalization templates directory.
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @throws RuntimeException When the directory does not exist
     */
    private function buildPersonalizationTemplateDir(): string {
        $dir = rtrim((string) $this->settings->get('twig.templates_path'), DIRECTORY_SEPARATOR)
            . DIRECTORY_SEPARATOR
            . self::PERSONALIZATION_TEMPLATES_SEGMENT;

        if (!is_dir($dir)) {
            throw new RuntimeException('Personalization templates directory not found: ' . $dir);
        }

        return $dir;
    }

    /**
     * Build rendering plan from personalization inputs.
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return array<int, array{type: string, sourceTemplate: string, targetPath: string}>
     *
     * @throws RuntimeException When configuration or rendering fails
     */
    public function buildRenderPlan(): array {
        $inputs = $this->getConfigurationInputs();

        $plan = [];
        foreach ($inputs as $inputIndex => $input) {
            $plan = [...$plan, ...$this->buildInputRenderPlan($input, $inputIndex)];
        }

        return $plan;
    }

    /**
     * Render personalization templates to output files.
     *
     * @param array<int, array{type: string, sourceTemplate: string, targetPath: string}>|null $plan plan from {@see buildRenderPlan()}; when null, the plan is built again
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return array<int, array{type: string, sourceTemplate: string, targetPath: string, bytesWritten: int}>
     *
     * @throws RuntimeException When configuration or rendering fails
     */
    public function personalize(?array $plan = null): array {
        $data = $this->getPersonalizationData();
        $plan ??= $this->buildRenderPlan();

        $results = [];
        foreach ($plan as $item) {
            $absoluteTargetPath = $this->resolvePath($item['targetPath']);
            $rendered           = $this->twig->fetch($item['sourceTemplate'], $data);
            $bytesWritten       = file_put_contents($absoluteTargetPath, $rendered);
            if (false === $bytesWritten) {
                throw new RuntimeException('Could not write rendered template to: ' . $absoluteTargetPath);
            }

            $results[] = [
                'type'           => $item['type'],
                'sourceTemplate' => $item['sourceTemplate'],
                'targetPath'     => $item['targetPath'],
                'bytesWritten'   => $bytesWritten,
            ];
        }

        return $results;
    }

    /**
     * Build rendering plan entries for a single personalization input.
     *
     * @param array<string, mixed> $input
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return array<int, array{type: string, sourceTemplate: string, targetPath: string}>
     */
    private function buildInputRenderPlan(array $input, int|string $inputIndex): array {
        $type = isset($input['type']) && is_string($input['type']) ? $input['type'] : 'unknown';

        if (!isset($input['templates_path']) || !is_string($input['templates_path'])) {
            throw new RuntimeException('Invalid personalization configuration (input #' . $inputIndex . '): missing "templates_path" for an input');
        }

        if (!isset($input['templates']) || !is_array($input['templates'])) {
            throw new RuntimeException('Invalid personalization configuration (input #' . $inputIndex . '): missing "templates" array for an input');
        }

        if (!isset($input['output_path']) || !is_string($input['output_path'])) {
            throw new RuntimeException('Invalid personalization configuration (input #' . $inputIndex . '): missing "output_path" for an input');
        }

        $templatesPath = trim($input['templates_path'], " \t\n\r\0\x0B/\\");
        if ('' === $templatesPath) {
            throw new RuntimeException('Invalid personalization configuration (input #' . $inputIndex . '): "templates_path" cannot be empty');
        }

        $templatesDir = $this->personalizationTemplateDir
            . DIRECTORY_SEPARATOR
            . trim($templatesPath, '/\\');

        if (!is_dir($templatesDir)) {
            throw new RuntimeException('Templates path not found: ' . $templatesDir);
        }

        $templateFiles      = $this->getTemplateFilesToProcess($templatesDir, $input['templates']);
        $outputBase         = rtrim($input['output_path'], '/\\');
        $absoluteOutputBase = $this->resolvePath($outputBase);
        if (!is_dir($absoluteOutputBase)) {
            throw new RuntimeException('Output path not found: ' . $outputBase);
        }

        $isWildcardMode = isset($input['templates'][0]) && '*' === $input['templates'][0];

        $plan = [];
        foreach ($templateFiles as $templateFile) {
            if (!str_ends_with($templateFile, '.twig')) {
                continue;
            }

            if (!$isWildcardMode) {
                $absoluteTemplateFilePath = $templatesDir . DIRECTORY_SEPARATOR . str_replace('\\', DIRECTORY_SEPARATOR, $templateFile);
                if (!is_file($absoluteTemplateFilePath)) {
                    throw new RuntimeException('Invalid personalization configuration (input #' . $inputIndex . '): template not found: ' . $templateFile);
                }
            }

            $targetFile = preg_replace('/\.twig$/', '', $templateFile);
            if (null === $targetFile || '' === $targetFile) {
                throw new RuntimeException('Could not determine output file name for template: ' . $templateFile);
            }

            $sourceTemplate = self::PERSONALIZATION_TEMPLATES_SEGMENT . '/' . trim($templatesPath, '/\\') . '/' . $templateFile;
            $sourceTemplate = str_replace('\\', '/', $sourceTemplate);

            $plan[] = [
                'type'           => $type,
                'sourceTemplate' => $sourceTemplate,
                'targetPath'     => rtrim($outputBase, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $targetFile,
            ];
        }

        return $plan;
    }

    private function resolvePath(string $path): string {
        if ('' === $path) {
            throw new RuntimeException('Invalid path');
        }

        if ('/' === $path[0] || '\\' === $path[0]) {
            return $path;
        }

        return $this->rootDir . DIRECTORY_SEPARATOR . $path;
    }

    /**
     * List Twig template files in a directory (non recursive).
     *
     * @return array<int, string>
     */
    private function listDirectory(string $dir): array {
        $finder = Finder::create()
            ->in($dir)
            ->files()
            ->depth('== 0')
            ->name('*.twig')
        ;

        $files = [];
        foreach ($finder as $fileInfo) {
            $files[] = $fileInfo->getFilename();
        }

        return $files;
    }

    /**
     * Resolve list of template files to process.
     *
     * @param array<int, mixed> $templatesSetting
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return array<int, string>
     */
    private function getTemplateFilesToProcess(string $templatesDir, array $templatesSetting): array {
        if (isset($templatesSetting[0]) && '*' === $templatesSetting[0]) {
            return $this->listDirectory($templatesDir);
        }

        $files = [];
        foreach ($templatesSetting as $templateFile) {
            $files[] = (string) $templateFile;
        }

        return $files;
    }

    /**
     * Retrieve and validate personalization input configuration.
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return array<int, array<string, mixed>>
     */
    private function getConfigurationInputs(): array {
        $inputs = $this->settings->get('app.personalization_inputs');
        if (!is_array($inputs) || [] === $inputs) {
            throw new RuntimeException('Missing personalization inputs in settings (key "app.personalization_inputs").');
        }

        return $inputs;
    }

    /**
     * Retrieve and validate personalization template data.
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return array<string, mixed>
     */
    private function getPersonalizationData(): array {
        $data = $this->settings->get('app.personalization');
        if (!is_array($data) || [] === $data) {
            throw new RuntimeException('Missing personalization data in settings (key "app.personalization").');
        }

        return $data;
    }
}
