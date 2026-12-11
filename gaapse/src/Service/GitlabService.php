<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2024 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Service;

use DateTimeImmutable;
use Exception;
use Gaapse\App\Settings\SettingsInterface;
use Gaapse\Utils\APIUtils;
use League\CommonMark\GithubFlavoredMarkdownConverter;
use Psr\Log\LoggerInterface;

/**
 * Interactions with the GitLab REST API (releases, issue reporting).
 *
 * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
 */
final readonly class GitlabService {
    public function __construct(
        private SettingsInterface $settings,
        private LoggerInterface $logger,
    ) {
    }

    public function isConfigured(): bool {
        $apiUrl    = trim((string) ($this->settings->get('gitlab.api_url') ?? ''));
        $projectId = trim((string) ($this->settings->get('gitlab.project_id') ?? ''));
        $token     = trim((string) ($this->settings->get('gitlab.token') ?? ''));

        return !in_array('', [$apiUrl, $projectId, $token], true);
    }

    /**
     * Retrieve releases from the GitLab API.
     *
     * @return list<array{name: string, tag_name: string, description_html: string, released_at: string}>
     */
    public function getReleases(): array {
        return $this->getReleasesResult()->releases;
    }

    public function getReleasesResult(): GitlabReleasesResult {
        $endpoint = $this->getEndpointUrl('releases');
        if ('' === $endpoint) {
            return new GitlabReleasesResult([], "Adresse de l'API GitLab incomplète.");
        }

        $headers = $this->getHeaders();
        $results = APIUtils::callUrl($endpoint, null, 'GET', $headers);
        if ([] !== $headers && $this->isUnauthorized($results)) {
            $this->logger->warning('GitLab rejected the access token, retrying the releases endpoint without it.');
            $results = APIUtils::callUrl($endpoint, null, 'GET', []);
        }

        return $this->interpretReleasesResponse($results);
    }

    public function interpretReleasesResponse(mixed $results): GitlabReleasesResult {
        if (!is_array($results)) {
            $message = "Le journal des modifications n'a pas pu être chargé depuis GitLab.";
            if (is_object($results) && is_string($results->message ?? null) && '' !== trim($results->message)) {
                $message = trim($results->message);
            } elseif (is_string($results) && '' !== trim($results)) {
                $message = trim($results);
            }

            $this->logger->warning('GitLab releases request did not return a list.', [
                'message' => $message,
            ]);

            return new GitlabReleasesResult([], $message);
        }

        $releases = [];
        foreach ($results as $item) {
            if (!is_object($item)) {
                continue;
            }

            $releasedAt = $item->released_at ?? $item->created_at ?? null;
            $releasedOn = null;
            if (is_string($releasedAt)) {
                try {
                    $releasedOn = new DateTimeImmutable($releasedAt);
                } catch (Exception) {
                    $releasedOn = null;
                }
            }

            $descriptionMarkdown = is_string($item->description ?? null) ? $item->description : '';
            $releases[]          = [
                'name'             => is_string($item->name ?? null) ? $item->name : '',
                'tag_name'         => is_string($item->tag_name ?? null) ? $item->tag_name : '',
                'description_html' => $this->renderReleaseDescription($descriptionMarkdown),
                'released_at'      => $releasedOn?->format('Y-m-d') ?? (is_string($releasedAt) ? $releasedAt : ''),
            ];
        }

        usort(
            $releases,
            static fn (array $a, array $b): int => strcmp($b['released_at'], $a['released_at'])
        );

        return new GitlabReleasesResult($releases);
    }

    /**
     * Create an issue on the configured GitLab project.
     */
    public function createIssue(string $title, string $description): bool {
        if (!$this->isConfigured()) {
            return false;
        }

        $endpoint = $this->getEndpointUrl('issues');
        if ('' === $endpoint) {
            return false;
        }

        $serviceProvider = (string) ($this->settings->get('gitlab.service_provider') ?? 'gaapse');
        $payload         = [
            'title'       => $title,
            'description' => $description,
            'labels'      => 'bug,500-error,auto-reported,' . $serviceProvider,
        ];

        $result = APIUtils::callUrl(
            $endpoint,
            null,
            'POST',
            $this->getHeaders(),
            json_encode($payload, JSON_UNESCAPED_UNICODE),
            true
        );

        if (is_object($result) && !empty($result->iid)) {
            return true;
        }

        $this->logger->warning('GitLab issue creation failed.', [
            'title' => $title,
        ]);

        return false;
    }

    /**
     * Render a GitLab release note (GitHub Flavored Markdown) to HTML.
     *
     * Raw HTML is stripped and unsafe links are dropped. Release notes come from the GitLab API.
     */
    public function renderReleaseDescription(string $markdown): string {
        if ('' === trim($markdown)) {
            return '';
        }

        $converter = new GithubFlavoredMarkdownConverter([
            'html_input'         => 'strip',
            'allow_unsafe_links' => false,
        ]);

        return $converter->convert($markdown)->getContent();
    }

    private function getEndpointUrl(string $endpoint): string {
        $apiUrl    = rtrim((string) ($this->settings->get('gitlab.api_url') ?? ''), '/') . '/';
        $projectId = trim((string) ($this->settings->get('gitlab.project_id') ?? ''));

        if ('' === trim($apiUrl, '/') || '' === $projectId) {
            return '';
        }

        return $apiUrl . 'projects/' . rawurlencode($projectId) . '/' . $endpoint;
    }

    private function isUnauthorized(mixed $results): bool {
        if (!is_object($results)) {
            return false;
        }

        $message = $results->message ?? null;

        return is_string($message) && str_contains($message, '401');
    }

    /**
     * @return list<string>
     */
    private function getHeaders(): array {
        $headers = [];
        $token   = trim((string) ($this->settings->get('gitlab.token') ?? ''));
        if ('' !== $token) {
            $headers[] = 'PRIVATE-TOKEN: ' . $token;
        }

        return $headers;
    }
}
