<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

use Gaapse\App\Settings\Settings;
use Gaapse\Service\GitlabService;
use Monolog\Handler\NullHandler;
use Monolog\Logger;

/**
 * @param array<string, mixed> $gitlab
 */
function makeGitlabService(array $gitlab): GitlabService {
    return new GitlabService(
        new Settings(['gitlab' => $gitlab]),
        new Logger('test', [new NullHandler()]),
    );
}

describe('GitlabService', function (): void {
    test('isConfigured is false when the token is empty', function (): void {
        $service = makeGitlabService([
            'api_url'    => 'https://gitlab.example/api/v4/',
            'project_id' => '44',
            'token'      => '',
        ]);

        expect($service->isConfigured())->toBeFalse()
            ->and($service->createIssue('titre', 'description'))->toBeFalse()
        ;
    });

    test('reports an incomplete GitLab address without calling the API', function (): void {
        $result = makeGitlabService([
            'api_url'    => '',
            'project_id' => '',
            'token'      => '',
        ])->getReleasesResult();

        expect($result->hasFailed())->toBeTrue()
            ->and($result->releases)->toBeEmpty()
            ->and($result->error)->toBe("Adresse de l'API GitLab incomplète.")
        ;
    });

    test('turns a GitLab error object into a failed releases result', function (): void {
        $result = makeGitlabService([])->interpretReleasesResponse((object) ['message' => '401 Unauthorized']);

        expect($result->hasFailed())->toBeTrue()
            ->and($result->releases)->toBeEmpty()
            ->and($result->error)->toBe('401 Unauthorized')
        ;
    });

    test('isConfigured is true when api url, project id and token are set', function (): void {
        $service = makeGitlabService([
            'api_url'    => 'https://gitlab.example/api/v4/',
            'project_id' => '44',
            'token'      => 'secret',
        ]);

        expect($service->isConfigured())->toBeTrue();
    });

    test('renders a release heading and a GitHub Flavored Markdown table', function (): void {
        $html = makeGitlabService([])->renderReleaseDescription(<<<'MD'
            # v1.0.1 - Centre d'aide

            | Variable | Phase |
            | --- | --- |
            | HELP_CENTERS_ENABLED | Build |
            MD);

        expect($html)->toContain("<h1>v1.0.1 - Centre d'aide</h1>")
            ->and($html)->toContain('<table>')
            ->and($html)->toContain('<th>Variable</th>')
            ->and($html)->toContain('<td>HELP_CENTERS_ENABLED</td>')
            ->and($html)->not->toContain('| Variable |')
        ;
    });

    test('strips raw HTML and unsafe links from release notes', function (): void {
        $html = makeGitlabService([])->renderReleaseDescription("<script>alert(1)</script>\n\n[clique](javascript:alert(1))\n");

        expect($html)->not->toContain('<script>')
            ->and($html)->not->toContain('javascript:')
            ->and($html)->toContain('clique')
        ;
    });

    test('returns an empty string for a blank release note', function (): void {
        expect(makeGitlabService([])->renderReleaseDescription("  \n"))->toBeEmpty();
    });
});
