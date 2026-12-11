<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

use Slim\Views\Twig;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;

/**
 * Render changelog.html.twig with a stub layout.
 *
 * @param list<array{tag_name: string, released_at: string, description_html: string}> $releases
 */
function renderChangelogTemplate(array $releases): string {
    $templates = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'templates';
    $loader    = new ChainLoader([
        new ArrayLoader([
            'base.html.twig' => "{% block style %}{% endblock %}{% block content %}{% endblock %}\n",
        ]),
        new FilesystemLoader($templates),
    ]);

    return new Twig($loader)->fetch('changelog.html.twig', [
        'gnSettings'           => ['env' => ['development' => true]],
        'assets_cache_busting' => '',
        'releases'             => $releases,
    ]);
}

describe('changelog.html.twig', function (): void {
    test('prints the release HTML produced by GitlabService', function (): void {
        $html = renderChangelogTemplate([
            [
                'tag_name'         => 'v1.0.1',
                'released_at'      => '2026-09-15',
                'description_html' => "<h1>v1.0.1 - Centre d'aide</h1><table><thead><tr><th>Variable</th></tr></thead></table>",
            ],
        ]);

        expect($html)->toContain("<h1>v1.0.1 - Centre d'aide</h1>")
            ->and($html)->toContain('<table>')
            ->and($html)->toContain('<th>Variable</th>')
            ->and($html)->not->toContain('&lt;h1&gt;')
            ->and($html)->not->toContain('&lt;table&gt;')
        ;
    });
});
