<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

use Gaapse\App\Error\CsrfFailureHandler;
use Gaapse\App\Error\Renderers\HtmlErrorRenderer;
use Gaapse\App\Helper;
use Gaapse\App\Settings\SettingsInterface;
use Gaapse\Entity\Exception\GaapseException;
use Psr\Log\LoggerInterface;
use Slim\Exception\HttpForbiddenException;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Views\Twig;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;

describe('CsrfFailureHandler', function (): void {
    test('rejects a failed CSRF check as a forbidden expired page', function (): void {
        $request = new ServerRequestFactory()->createServerRequest('POST', '/action/user/add');

        expect(fn (): never => (new CsrfFailureHandler())($request))
            ->toThrow(function (HttpForbiddenException $exception) use ($request): void {
                expect($exception->getCode())->toBe(403)
                    ->and($exception->getMessage())->toBe(CsrfFailureHandler::EXPIRED_PAGE_MESSAGE)
                    ->and($exception->getRequest())->toBe($request)
                ;
            })
        ;
    });
});

describe('HtmlErrorRenderer', function (): void {
    test('shows the expired-page sentence instead of the generic forbidden text', function (): void {
        $html = renderHtmlError(new HttpForbiddenException(
            new ServerRequestFactory()->createServerRequest('POST', '/action/user/add'),
            CsrfFailureHandler::EXPIRED_PAGE_MESSAGE,
        ));

        expect($html)->toContain(CsrfFailureHandler::EXPIRED_PAGE_MESSAGE)
            ->and($html)->toContain('Erreur')
            ->and($html)->toContain('403')
            ->and($html)->not->toContain("Vous n'&ecirc;tes pas autoris&eacute; &agrave; effectuer cette op&eacute;ration.")
        ;
    });

    test('keeps the generic French text for Slim default messages', function (): void {
        $html = renderHtmlError(new HttpForbiddenException(
            new ServerRequestFactory()->createServerRequest('POST', '/action/user/add'),
        ));

        expect($html)->toContain("Vous n'&ecirc;tes pas autoris&eacute; &agrave; effectuer cette op&eacute;ration.")
            ->and($html)->not->toContain('Forbidden.')
        ;
    });

    test('still appends a GaapseException message under the generic text', function (): void {
        $html = renderHtmlError(new GaapseException('Le login est invalide.', 400));

        expect($html)->toContain('La syntaxe de la requ&ecirc;te est mal formul&eacute;e')
            ->and($html)->toContain('Le login est invalide.')
        ;
    });
});

function renderHtmlError(Throwable $exception): string {
    Helper::setCurrentRequest(new ServerRequestFactory()->createServerRequest('GET', '/'));

    $templates = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'templates';
    $twig      = new Twig(new ChainLoader([
        new ArrayLoader([
            'base.html.twig' => "{% block style %}{% endblock %}{% block content %}{% endblock %}\n",
        ]),
        new FilesystemLoader($templates),
    ]));

    $settings = test()->createMock(SettingsInterface::class);
    $settings->method('get')->willReturn(null);
    $logger = test()->createMock(LoggerInterface::class);

    return new HtmlErrorRenderer($twig, $settings, $logger)($exception, false);
}
