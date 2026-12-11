<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Service;

/**
 * Aggregated result for bulk user membership operations on an application.
 *
 * @package Gaapse\Service
 */
final class ApplicationMembershipBulkResult {
    public const string REASON_WILDCARD_EMPTY_ORGANIZATION = 'Le domaine wildcard ne contient aucun utilisateur.';

    public const string REASON_WILDCARD_ALL_ALREADY_PRESENT = 'Tous les utilisateurs du domaine wildcard sont d&eacute;j&agrave; pr&eacute;sents dans le groupe.';

    public const string REASON_ALREADY_IN_GROUP = "L'utilisateur est d&eacute;j&agrave; pr&eacute;sent dans le groupe.";

    public const string REASON_PARTIAL_REPLICATION = "L'ajout est partiellement r&eacute;pliqu&eacute; sur les serveurs LDAP.";

    public const string REASON_UNKNOWN_ORGANIZATION = "Le domaine n'existe pas dans le r&eacute;f&eacute;rentiel Gaapse.";

    public const string REASON_UNKNOWN_USER_IN_DOMAIN = "L'utilisateur n'existe pas dans ce domaine.";

    private int $successCount = 0;

    private int $errorCount = 0;

    private int $skippedCount = 0;

    private bool $stopped = false;

    private string $stopReason = '';

    /** @var list<string> */
    private array $addedReferences = [];

    /** @var list<array{reference: string, reason: string}> */
    private array $skippedReferences = [];

    /** @var list<array{reference: string, reason: string}> */
    private array $errorReferences = [];

    public function addSuccess(?string $reference = null): void {
        ++$this->successCount;
        if (is_string($reference) && '' !== trim($reference)) {
            $this->addedReferences[] = trim($reference);
        }
    }

    public function addError(?string $reference = null, string $reason = ''): void {
        ++$this->errorCount;
        if (is_string($reference) && '' !== trim($reference)) {
            $this->errorReferences[] = [
                'reference' => trim($reference),
                'reason'    => '' === trim($reason) ? 'Erreur non d&eacute;taill&eacute;e.' : trim($reason),
            ];
        }
    }

    public function addSkipped(?string $reference = null, string $reason = ''): void {
        ++$this->skippedCount;
        if (is_string($reference) && '' !== trim($reference)) {
            $this->skippedReferences[] = [
                'reference' => trim($reference),
                'reason'    => '' === trim($reason) ? 'Ignor&eacute; sans d&eacute;tail.' : trim($reason),
            ];
        }
    }

    public function stop(string $reason): void {
        $this->stopped    = true;
        $this->stopReason = trim($reason);
    }

    public function isStopped(): bool {
        return $this->stopped;
    }

    public function getSuccessCount(): int {
        return $this->successCount;
    }

    public function getErrorCount(): int {
        return $this->errorCount;
    }

    public function getSkippedCount(): int {
        return $this->skippedCount;
    }

    public function getStopReason(): string {
        return $this->stopReason;
    }

    /**
     * @return list<string>
     */
    public function getAddedReferences(): array {
        return $this->addedReferences;
    }

    /**
     * @return list<array{reference: string, reason: string}>
     */
    public function getSkippedReferences(): array {
        return $this->skippedReferences;
    }

    /**
     * @return list<array{reference: string, reason: string}>
     */
    public function getErrorReferences(): array {
        return $this->errorReferences;
    }

    /**
     * @return list<array{success?: string, warning?: string, error?: string}>
     */
    public function toFlashMessages(): array {
        $summary = sprintf(
            'Ajout utilisateurs termin&eacute; : %d %s, %d %s, %d %s.',
            $this->getSuccessCount(),
            $this->pluralize($this->getSuccessCount(), 'ajout&eacute;', 'ajout&eacute;s'),
            $this->getSkippedCount(),
            $this->pluralize($this->getSkippedCount(), 'ignor&eacute;', 'ignor&eacute;s'),
            $this->getErrorCount(),
            $this->pluralize($this->getErrorCount(), 'erreur', 'erreurs')
        );

        $detailsHtml = '<details class="fr-mt-1w"><summary>Voir le d&eacute;tail</summary>'
            . $this->renderAddedSection()
            . $this->renderSkippedSection()
            . $this->renderErrorsSection()
            . '</details>';

        if ($this->isStopped()) {
            $detailsHtml .= '<p><strong>Traitement interrompu :</strong> ' . $this->getStopReason() . '</p>';
        }

        $status = ($this->getErrorCount() > 0 || $this->getSkippedCount() > 0 || $this->isStopped()) ? 'warning' : 'success';

        return [[$status => '<p>' . $summary . '</p>' . $detailsHtml]];
    }

    private function renderAddedSection(): string {
        if ([] === $this->addedReferences) {
            return '<p><strong>Ajout&eacute; (0)</strong> : aucun.</p>';
        }

        $items = array_map(
            static fn (string $reference): string => '<li><code>' . htmlspecialchars($reference, ENT_QUOTES) . '</code></li>',
            $this->addedReferences
        );

        return '<p><strong>' . $this->capitalize($this->pluralize(count($this->addedReferences), 'ajout&eacute;', 'ajout&eacute;s')) . ' (' . count($this->addedReferences) . ')</strong></p><ul>' . implode('', $items) . '</ul>';
    }

    private function renderSkippedSection(): string {
        if ([] === $this->skippedReferences) {
            return '<p><strong>Ignor&eacute; (0)</strong> : aucun.</p>';
        }

        $items = array_map(
            static fn (array $item): string => '<li><code>' . htmlspecialchars($item['reference'], ENT_QUOTES) . '</code> — ' . $item['reason'] . '</li>',
            $this->skippedReferences
        );

        return '<p><strong>' . $this->capitalize($this->pluralize(count($this->skippedReferences), 'ignor&eacute;', 'ignor&eacute;s')) . ' (' . count($this->skippedReferences) . ')</strong></p><ul>' . implode('', $items) . '</ul>';
    }

    private function renderErrorsSection(): string {
        if ([] === $this->errorReferences) {
            return '<p><strong>Erreur (0)</strong> : aucune.</p>';
        }

        $items = array_map(
            static fn (array $item): string => '<li><code>' . htmlspecialchars($item['reference'], ENT_QUOTES) . '</code> — ' . $item['reason'] . '</li>',
            $this->errorReferences
        );

        return '<p><strong>' . $this->capitalize($this->pluralize(count($this->errorReferences), 'erreur', 'erreurs')) . ' (' . count($this->errorReferences) . ')</strong></p><ul>' . implode('', $items) . '</ul>';
    }

    private function pluralize(int $count, string $singular, string $plural): string {
        if (0 === $count || 1 === $count) {
            return $singular;
        }

        return $plural;
    }

    private function capitalize(string $value): string {
        return ucfirst($value);
    }
}
