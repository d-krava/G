<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Service;

use Gaapse\App\Settings\SettingsInterface;
use Gaapse\Dto\HelpCenter;
use Gaapse\Dto\HelpCenterItem;
use Gaapse\Dto\HelpCenterSection;
use Gaapse\Utils\StringUtils;
use League\CommonMark\GithubFlavoredMarkdownConverter;

/**
 * Loads and parses a help-centers `help.md` file into accordion sections.
 *
 * @see https://gitlab.girondenumerique.fr/GirNumOpenSource/help-centers
 *
 * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
 */
final readonly class HelpCenterService {
    private const string DEFAULT_TITLE = "Centre d'aide";

    private const string DEFAULT_IMAGES_URL = '/help/images';

    private GithubFlavoredMarkdownConverter $markdownConverter;

    public function __construct(
        private SettingsInterface $settings,
    ) {
        // GFM (tables, strikethrough). Local help Markdown may contain intentional HTML.
        $this->markdownConverter = new GithubFlavoredMarkdownConverter([
            'html_input'         => 'allow',
            'allow_unsafe_links' => false,
        ]);
    }

    /**
     * Load the configured help Markdown file.
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    public function load(): HelpCenter {
        if (false === $this->settings->get('help.enabled')) {
            return new HelpCenter(self::DEFAULT_TITLE, [], '', false);
        }

        $contentFile = (string) ($this->settings->get('help.content_file') ?? '');
        $imagesUrl   = (string) ($this->settings->get('help.images_url') ?? self::DEFAULT_IMAGES_URL);
        if ('' === trim($imagesUrl)) {
            $imagesUrl = self::DEFAULT_IMAGES_URL;
        }

        if ('' === $contentFile || !is_readable($contentFile)) {
            return new HelpCenter(self::DEFAULT_TITLE, [], '', false);
        }

        $markdown = file_get_contents($contentFile);
        if (false === $markdown || '' === trim($markdown)) {
            return new HelpCenter(self::DEFAULT_TITLE, [], '', false);
        }

        return $this->parse($markdown, rtrim($imagesUrl, '/'));
    }

    /**
     * Parse help-centers Markdown into a typed document.
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    private function parse(string $markdown, string $imagesUrl): HelpCenter {
        $lines = preg_split('/\R/u', $markdown);
        if (false === $lines) {
            $lines = [];
        }

        $title                 = self::DEFAULT_TITLE;
        $titleFound            = false;
        $sectionsData          = [];
        $currentSectionTitle   = null;
        $introLines            = [];
        $items                 = [];
        $currentQuestion       = null;
        $bodyLines             = [];
        $awaitingQuestionClose = false;
        $collectingFooter      = false;
        $footerLines           = [];

        foreach ($lines as $line) {
            if ($collectingFooter) {
                $footerLines[] = $line;

                continue;
            }

            if (!$titleFound && 1 === preg_match('/^#\s+(.+)$/u', $line, $matches) && !str_starts_with($line, '##')) {
                $title      = trim($matches[1]);
                $titleFound = true;

                continue;
            }

            if (1 === preg_match('/^##\s+(.+)$/u', $line, $matches)) {
                $this->flushItem($currentQuestion, $bodyLines, $items);
                $this->flushSection($currentSectionTitle, $introLines, $items, $sectionsData);
                $currentSectionTitle = trim($matches[1]);

                continue;
            }

            if ($awaitingQuestionClose && is_string($currentQuestion)) {
                $currentQuestion .= ' ' . trim($line);
                if (str_ends_with(rtrim($line), '**')) {
                    $currentQuestion       = $this->unwrapQuestion($currentQuestion);
                    $awaitingQuestionClose = false;
                }

                continue;
            }

            if (null !== $currentSectionTitle && 1 === preg_match('/^-\s+(.*)$/u', $line, $matches)) {
                $this->flushItem($currentQuestion, $bodyLines, $items);
                $question = trim($matches[1]);
                if (str_starts_with($question, '**') && !str_ends_with($question, '**')) {
                    $currentQuestion       = substr($question, 2);
                    $awaitingQuestionClose = true;

                    continue;
                }

                $currentQuestion = $this->unwrapQuestion($question);

                continue;
            }

            if (is_string($currentQuestion)) {
                if ($this->isDocumentFooterStart($line, $bodyLines)) {
                    $this->flushItem($currentQuestion, $bodyLines, $items);
                    $this->flushSection($currentSectionTitle, $introLines, $items, $sectionsData);
                    $footerLines[]    = $line;
                    $collectingFooter = true;

                    continue;
                }

                $bodyLines[] = $line;

                continue;
            }

            if (null !== $currentSectionTitle) {
                $introLines[] = $line;
            }
        }

        $this->flushItem($currentQuestion, $bodyLines, $items);
        $this->flushSection($currentSectionTitle, $introLines, $items, $sectionsData);

        return $this->buildHelpCenter($title, $sectionsData, $footerLines, $imagesUrl);
    }

    /**
     * @param list<string>                                           $bodyLines
     * @param list<array{question: string, bodyLines: list<string>}> $items
     *
     * @param-out null                                               $currentQuestion
     */
    private function flushItem(?string &$currentQuestion, array &$bodyLines, array &$items): void {
        if (null === $currentQuestion) {
            return;
        }

        $items[]         = ['question' => $currentQuestion, 'bodyLines' => $bodyLines];
        $currentQuestion = null;
        $bodyLines       = [];
    }

    /**
     * @param list<string>                                                                                                        $introLines
     * @param list<array{question: string, bodyLines: list<string>}>                                                              $items
     * @param list<array{title: string, introLines: list<string>, items: list<array{question: string, bodyLines: list<string>}>}> $sectionsData
     *
     * @param-out null                                                                                                            $currentSectionTitle
     */
    private function flushSection(?string &$currentSectionTitle, array &$introLines, array &$items, array &$sectionsData): void {
        if (null === $currentSectionTitle) {
            return;
        }

        $sectionsData[] = [
            'title'      => $currentSectionTitle,
            'introLines' => $introLines,
            'items'      => $items,
        ];
        $currentSectionTitle = null;
        $introLines          = [];
        $items               = [];
    }

    /**
     * @param list<array{title: string, introLines: list<string>, items: list<array{question: string, bodyLines: list<string>}>}> $sectionsData
     * @param list<string>                                                                                                        $footerLines
     */
    private function buildHelpCenter(string $title, array $sectionsData, array $footerLines, string $imagesUrl): HelpCenter {
        $sections  = [];
        $usedSlugs = [];
        $itemIndex = 0;

        foreach ($sectionsData as $sectionData) {
            $items = [];
            foreach ($sectionData['items'] as $itemData) {
                ++$itemIndex;
                $items[] = new HelpCenterItem(
                    'help-item-' . $itemIndex,
                    $itemData['question'],
                    $this->toHtml(implode("\n", $itemData['bodyLines']), $imagesUrl),
                );
            }

            $sections[] = new HelpCenterSection(
                $this->makeSlug($sectionData['title'], $usedSlugs),
                $sectionData['title'],
                $this->toHtml(implode("\n", $sectionData['introLines']), $imagesUrl),
                $items,
            );
        }

        return new HelpCenter(
            $title,
            $sections,
            $this->toHtml(implode("\n", $footerLines), $imagesUrl),
            true,
        );
    }

    private function unwrapQuestion(string $question): string {
        $question = trim($question);
        $question = preg_replace('/^\*\*/', '', $question) ?? $question;
        $question = preg_replace('/\*\*$/', '', $question) ?? $question;

        return trim($question);
    }

    /**
     * @param list<string> $bodyLines
     */
    private function isDocumentFooterStart(string $line, array $bodyLines): bool {
        if ('' === $line || str_starts_with($line, ' ') || str_starts_with($line, "\t") || str_starts_with($line, '#') || str_starts_with($line, '-')) {
            return false;
        }

        return array_any($bodyLines, fn (string $bodyLine): bool => '' !== trim($bodyLine));
    }

    /**
     * @param array<string, true> $usedSlugs
     */
    private function makeSlug(string $title, array &$usedSlugs): string {
        $slugSource = preg_replace('/[^\p{Latin}\p{N}\s]+/u', ' ', $title);
        if (!is_string($slugSource)) {
            $slugSource = $title;
        }

        $slugSource = trim((string) preg_replace('/\s+/u', ' ', $slugSource));
        if ('' === $slugSource) {
            $slugSource = $title;
        }

        $base = strtolower(StringUtils::slug($slugSource)->toString());
        if ('' === $base) {
            $base = 'section';
        }

        $slug = $base;
        $i    = 2;
        while (isset($usedSlugs[$slug])) {
            $slug = $base . '-' . $i;
            ++$i;
        }

        $usedSlugs[$slug] = true;

        return $slug;
    }

    private function toHtml(string $markdown, string $imagesUrl): string {
        $markdown = $this->unindent($markdown);
        $markdown = $this->rewriteImageUrls($markdown, $imagesUrl);
        $markdown = trim($markdown);
        if ('' === $markdown) {
            return '';
        }

        return $this->markdownConverter->convert($markdown)->getContent();
    }

    private function unindent(string $markdown): string {
        $lines    = preg_split('/\R/u', $markdown);
        $stripped = [];
        if (false === $lines) {
            return $markdown;
        }

        foreach ($lines as $line) {
            if (str_starts_with($line, "\t")) {
                $stripped[] = substr($line, 1);

                continue;
            }

            $stripped[] = (string) preg_replace('/^ {1,4}/', '', $line, 1);
        }

        return implode("\n", $stripped);
    }

    private function rewriteImageUrls(string $markdown, string $imagesUrl): string {
        $rewritten = preg_replace('/\]\((?:\.\.\/)*images\//', '](' . $imagesUrl . '/', $markdown);
        if (!is_string($rewritten)) {
            $rewritten = $markdown;
        }

        $rewritten = preg_replace('/(src=["\'])(?:\.\.\/)*images\//', '$1' . $imagesUrl . '/', $rewritten);

        return is_string($rewritten) ? $rewritten : $markdown;
    }
}
