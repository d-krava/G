<?php

declare(strict_types=1);

use Fig\Http\Message\StatusCodeInterface;
use Gaapse\Controller\Api\v1\OrganizationAPIController;
use Gaapse\Dto\OrganizationApiRequest;
use Gaapse\Dto\OrganizationCreateResult;
use Gaapse\Entity\Exception\GaapseException;
use Gaapse\Entity\Exception\OrganizationAlreadyExistsException;
use Gaapse\Lib\OrganizationDAO;
use Gaapse\Service\OrganizationService;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamInterface;
use Slim\Psr7\Response;

/**
 * @return array{0: OrganizationAPIController, 1: OrganizationService&MockObject}
 */
function makeOrganizationApiControllerHarness(): array {
    $organizationDao     = test()->createMock(OrganizationDAO::class);
    $organizationService = test()->createMock(OrganizationService::class);
    $controller          = new OrganizationAPIController($organizationDao, $organizationService);

    return [$controller, $organizationService];
}

function makeOrganizationJsonApiRequest(string $jsonBody): ServerRequestInterface {
    $stream = test()->createMock(StreamInterface::class);
    $stream->method('getContents')->willReturn($jsonBody);

    $request = test()->createMock(ServerRequestInterface::class);
    $request->method('getBody')->willReturn($stream);
    $request->method('getAttribute')->willReturn(microtime(true) * 1000);

    return $request;
}

function sampleOrganizationMutationPayload(): string {
    return json_encode([
        'organization' => [
            'name'  => 'exemple.fr',
            'siret' => '12345678901234',
        ],
        'executor'     => 'admingn@girondenumerique.fr',
    ], JSON_THROW_ON_ERROR);
}

describe('OrganizationAPIController', function (): void {
    test('addOrganization returns JSON 201 on success with Location header', function (): void {
        [$controller, $organizationService] = makeOrganizationApiControllerHarness();
        $organizationService->expects(test()->once())
            ->method('createFromApi')
            ->with(test()->isInstanceOf(OrganizationApiRequest::class))
            ->willReturn(new OrganizationCreateResult(
                'exemple.fr',
                '12345678901234',
                'La collectivité exemple.fr a bien été créée.',
                true
            ))
        ;

        $response = $controller->addOrganization(
            makeOrganizationJsonApiRequest(sampleOrganizationMutationPayload()),
            new Response()
        );
        $payload = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);

        expect($response->getStatusCode())->toBe(StatusCodeInterface::STATUS_CREATED)
            ->and($response->getHeaderLine('Content-Type'))->toBe('application/json')
            ->and($response->getHeaderLine('Location'))->toBe('/api/v1/collectivite/exemple.fr')
            ->and($payload['success'])->toBeTrue()
            ->and($payload['code'])->toBe(StatusCodeInterface::STATUS_CREATED)
            ->and($payload['message'])->toContain('créée')
            ->and($payload['results'])->toBe([
                'name'  => 'exemple.fr',
                'siret' => '12345678901234',
            ])
        ;
    });

    test('addOrganization returns JSON 409 when organization already exists', function (): void {
        [$controller, $organizationService] = makeOrganizationApiControllerHarness();
        $organizationService->expects(test()->once())
            ->method('createFromApi')
            ->willThrowException(new OrganizationAlreadyExistsException('exemple.fr', '98765432109876'))
        ;

        $response = $controller->addOrganization(
            makeOrganizationJsonApiRequest(sampleOrganizationMutationPayload()),
            new Response()
        );
        $payload = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);

        expect($response->getStatusCode())->toBe(StatusCodeInterface::STATUS_CONFLICT)
            ->and($payload['success'])->toBeFalse()
            ->and($payload['code'])->toBe(StatusCodeInterface::STATUS_CONFLICT)
            ->and($payload['message'])->toContain('existe déjà')
            ->and($payload['results'])->toBe([
                'name'  => 'exemple.fr',
                'siret' => '98765432109876',
            ])
        ;
    });

    test('addOrganization rejects bad JSON with 400', function (): void {
        [$controller, $organizationService] = makeOrganizationApiControllerHarness();
        $organizationService->expects(test()->never())->method('createFromApi');

        expect(fn (): ResponseInterface => $controller->addOrganization(
            makeOrganizationJsonApiRequest('{bad'),
            new Response()
        ))->toThrow(GaapseException::class);
    });

    test('addOrganization propagates 403 from service', function (): void {
        [$controller, $organizationService] = makeOrganizationApiControllerHarness();
        $organizationService->expects(test()->once())
            ->method('createFromApi')
            ->willThrowException(new GaapseException(
                "Vous n'êtes pas autorisé à accéder à cette ressource.",
                StatusCodeInterface::STATUS_FORBIDDEN
            ))
        ;

        expect(fn (): ResponseInterface => $controller->addOrganization(
            makeOrganizationJsonApiRequest(sampleOrganizationMutationPayload()),
            new Response()
        ))->toThrow(function (GaapseException $gaapseException): void {
            expect($gaapseException->getCode())->toBe(StatusCodeInterface::STATUS_FORBIDDEN);
        });
    });

    test('addOrganization propagates 400 invalid SIRET from service', function (): void {
        [$controller, $organizationService] = makeOrganizationApiControllerHarness();
        $organizationService->expects(test()->once())
            ->method('createFromApi')
            ->willThrowException(new GaapseException(
                'Le numéro SIRET doit contenir 14 chiffres.',
                StatusCodeInterface::STATUS_BAD_REQUEST
            ))
        ;

        expect(fn (): ResponseInterface => $controller->addOrganization(
            makeOrganizationJsonApiRequest(sampleOrganizationMutationPayload()),
            new Response()
        ))->toThrow(function (GaapseException $gaapseException): void {
            expect($gaapseException->getCode())->toBe(StatusCodeInterface::STATUS_BAD_REQUEST)
                ->and($gaapseException->getMessage())->toContain('SIRET')
            ;
        });
    });

    test('updateOrganizationSiret returns JSON 200 on success', function (): void {
        [$controller, $organizationService] = makeOrganizationApiControllerHarness();
        $organizationService->expects(test()->once())
            ->method('updateSiretFromApi')
            ->with(test()->callback(static fn (OrganizationApiRequest $request): bool => 'exemple.fr' === $request->name && '12345678901234' === $request->siret))
            ->willReturn(new OrganizationCreateResult(
                'exemple.fr',
                '12345678901234',
                'Le SIRET du domaine exemple.fr a bien été modifié.',
                true
            ))
        ;

        $payloadBody = json_encode([
            'organization' => ['siret' => '12345678901234'],
            'executor'     => 'admingn@girondenumerique.fr',
        ], JSON_THROW_ON_ERROR);

        $response = $controller->updateOrganizationSiret(
            makeOrganizationJsonApiRequest($payloadBody),
            new Response(),
            'exemple.fr'
        );
        $payload = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);

        expect($response->getStatusCode())->toBe(StatusCodeInterface::STATUS_OK)
            ->and($payload['success'])->toBeTrue()
            ->and($payload['results'])->toBe([
                'name'  => 'exemple.fr',
                'siret' => '12345678901234',
            ])
        ;
    });

    test('updateOrganizationSiret propagates 404 from service', function (): void {
        [$controller, $organizationService] = makeOrganizationApiControllerHarness();
        $organizationService->expects(test()->once())
            ->method('updateSiretFromApi')
            ->willThrowException(new GaapseException(
                'Collectivité (inconnu.fr) introuvable.',
                StatusCodeInterface::STATUS_NOT_FOUND
            ))
        ;

        expect(fn (): ResponseInterface => $controller->updateOrganizationSiret(
            makeOrganizationJsonApiRequest(json_encode([
                'organization' => ['siret' => '12345678901234'],
                'executor'     => 'admingn@girondenumerique.fr',
            ], JSON_THROW_ON_ERROR)),
            new Response(),
            'inconnu.fr'
        ))->toThrow(function (GaapseException $gaapseException): void {
            expect($gaapseException->getCode())->toBe(StatusCodeInterface::STATUS_NOT_FOUND);
        });
    });
});
