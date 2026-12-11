<?php

/**
 * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
 */

declare(strict_types=1);

use Gaapse\App\Settings\SettingsInterface;
use Gaapse\Service\HelpCenterService;

function makeHelpCenterSettings(?string $contentFile, string $imagesUrl = '/help/images', bool $enabled = true): SettingsInterface {
    return new readonly class($contentFile, $imagesUrl, $enabled) implements SettingsInterface {
        public function __construct(
            private ?string $contentFile,
            private string $imagesUrl,
            private bool $enabled,
        ) {
        }

        public function get(string $key = ''): mixed {
            if ('help.enabled' === $key) {
                return $this->enabled;
            }

            if ('help.content_file' === $key) {
                return $this->contentFile;
            }

            if ('help.images_url' === $key) {
                return $this->imagesUrl;
            }

            return null;
        }
    };
}

describe('HelpCenterService', function (): void {
    test('returns unavailable help when help is disabled in settings', function (): void {
        $fixture = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'Fixtures' . DIRECTORY_SEPARATOR . 'help' . DIRECTORY_SEPARATOR . 'help.md';
        $help    = new HelpCenterService(makeHelpCenterSettings($fixture, '/help/images', false))->load();

        expect($help->available)->toBeFalse()
            ->and($help->sections)->toBeEmpty()
        ;
    });

    test('returns unavailable help when the markdown file is missing', function (): void {
        $help = new HelpCenterService(makeHelpCenterSettings('/tmp/gaapse-missing-help.md'))->load();

        expect($help->available)->toBeFalse()
            ->and($help->title)->toBe("Centre d'aide")
            ->and($help->sections)->toBeEmpty()
        ;
    });

    test('parses help-centers markdown into accordion sections', function (): void {
        $fixture = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'Fixtures' . DIRECTORY_SEPARATOR . 'help' . DIRECTORY_SEPARATOR . 'help.md';
        $help    = new HelpCenterService(makeHelpCenterSettings($fixture))->load();

        expect($help->available)->toBeTrue()
            ->and($help->title)->toBe('Centre d’aide')
            ->and($help->sections)->toHaveCount(2)
            ->and($help->sections[0]->id)->toBe('principes-generaux')
            ->and($help->sections[0]->title)->toBe('ℹ️ Principes généraux')
            ->and($help->sections[0]->items)->toHaveCount(1)
            ->and($help->sections[0]->items[0]->question)->toBe("Qu'est-ce que le service ?")
            ->and($help->sections[0]->items[0]->answerHtml)->toContain('/help/images/capture.png')
            ->and($help->sections[1]->items)->toHaveCount(3)
            ->and($help->sections[1]->items[0]->question)->toBe('Comment me connecter ?')
            ->and($help->sections[1]->items[1]->question)->toBe('Comment bloquer un administré ?')
            ->and($help->sections[1]->items[2]->question)->toContain('prestataires de service')
            ->and($help->footerHtml)->toContain('pied de page')
        ;
    });

    test('renders a markdown table inside an answer', function (): void {
        $path = tempnam(sys_get_temp_dir(), 'gaapse-help-');
        file_put_contents($path, <<<'MD'
            # Centre d'aide

            ## Variables

            - **Quelles variables ?**

                | Variable | Phase |
                | --- | --- |
                | HELP_CENTERS_ENABLED | Build |
            MD);

        try {
            $help       = new HelpCenterService(makeHelpCenterSettings($path))->load();
            $answerHtml = $help->sections[0]->items[0]->answerHtml;

            expect($answerHtml)->toContain('<table>')
                ->and($answerHtml)->toContain('<th>Variable</th>')
                ->and($answerHtml)->toContain('<td>HELP_CENTERS_ENABLED</td>')
                ->and($answerHtml)->not->toContain('| Variable |')
            ;
        } finally {
            unlink($path);
        }
    });
});
