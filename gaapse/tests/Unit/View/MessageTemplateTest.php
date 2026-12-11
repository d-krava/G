<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

use Slim\Views\Twig;
use Twig\Loader\FilesystemLoader;

/**
 * Render message.html.twig with a flash array shaped like Flash::all().
 *
 * @param array<string, list<string>> $flash
 */
function renderMessageTemplate(array $flash): string {
    $twig = new Twig(new FilesystemLoader(dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'templates'));

    return $twig->fetch('message.html.twig', ['flash' => $flash]);
}

describe('message.html.twig', function (): void {
    test('renders flash messages without fr-collapse', function (): void {
        $html = renderMessageTemplate([
            'success' => ['Vos informations ont été modifiées'],
            'error'   => ['<ul><li>fichier.pdf</li></ul>'],
            'warning' => ['Attention particulière'],
            'info'    => ['Message informatif'],
        ]);

        expect($html)->toContain('id="message-area"')
            ->and($html)->toContain('class="gn-flash-message"')
            ->and($html)->toContain('id="fr-alert-success-0"')
            ->and($html)->toContain('id="fr-alert-error-0"')
            ->and($html)->toContain('id="fr-alert-warning-0"')
            ->and($html)->toContain('id="fr-alert-info-0"')
            ->and($html)->toContain('fr-alert--success')
            ->and($html)->toContain('fr-alert--error')
            ->and($html)->toContain('fr-alert--warning')
            ->and($html)->toContain('fr-alert--info')
            ->and($html)->toContain('Information : Vos informations ont été modifiées')
            ->and($html)->toContain('Information : Message informatif')
            ->and($html)->toContain('Attention : Attention particulière')
            ->and($html)->toContain('Erreur : <ul><li>fichier.pdf</li></ul>')
            ->and($html)->not->toContain('&lt;ul&gt;')
            ->and($html)->not->toContain('fr-collapse')
            ->and($html)->not->toContain('aria-expanded')
            ->and($html)->not->toContain('aria-controls')
            ->and($html)->not->toContain('<button hidden')
            ->and($html)->toContain('type="button"')
            ->and($html)->toContain('title="Masquer le message"')
        ;
    });

    test('renders an empty message area when flash has no messages', function (): void {
        $html = renderMessageTemplate([]);

        expect($html)->toContain('id="message-area"')
            ->and($html)->not->toContain('gn-flash-message')
            ->and($html)->not->toContain('fr-alert')
        ;
    });
});
