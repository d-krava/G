<?php

declare(strict_types=1);

use Fig\Http\Message\StatusCodeInterface;
use Gaapse\Controller\Api\v1\UserAPIController;
use Gaapse\Dto\UserApiRequest;
use Gaapse\Entity\Exception\GaapseException;
use Gaapse\Entity\Exception\UserAlreadyExistsException;
use Gaapse\Lib\OrganizationDAO;
use Gaapse\Lib\UserDAO;
use Gaapse\Service\UserApiService;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamInterface;
use Slim\Psr7\Response;

/**
 * @return array{0: UserAPIController, 1: UserApiService&MockObject}
 */
function makeUserApiControllerHarness(): array {
    $userApiService  = test()->createMock(UserApiService::class);
    $userDao         = test()->createMock(UserDAO::class);
    $organizationDao = test()->createMock(OrganizationDAO::class);
    $controller      = new UserAPIController($userApiService, $userDao, $organizationDao);

    return [$controller, $userApiService];
}

function makeJsonApiRequest(string $jsonBody): ServerRequestInterface {
    $stream = test()->createMock(StreamInterface::class);
    $stream->method('getContents')->willReturn($jsonBody);

    $request = test()->createMock(ServerRequestInterface::class);
    $request->method('getBody')->willReturn($stream);
    $request->method('getAttribute')->willReturn(microtime(true) * 1000);

    return $request;
}

function sampleUserMutationPayload(): string {
    return json_encode([
        'user'     => [
            'login'            => 'alice',
            'organizationName' => 'example.fr',
            'password'         => 'Abcdefgh1',
            'firstname'        => 'Alice',
            'lastname'         => 'Dupont',
            'email'            => 'alice@example.fr',
            'rank'             => 'AGENT',
            'accountType'      => 'AGENT',
        ],
        'executor' => 'admin@example.fr',
    ], JSON_THROW_ON_ERROR);
}

describe('UserAPIController', function (): void {
    test('addUser returns JSON 200 on success', function (): void {
        [$controller, $userApiService] = makeUserApiControllerHarness();
        $userApiService->expects(test()->once())
            ->method('addUser')
            ->with(test()->isInstanceOf(UserApiRequest::class))
            ->willReturn("L'utilisateur Alice Dupont a bien été créé.")
        ;

        $response = $controller->addUser(makeJsonApiRequest(sampleUserMutationPayload()), new Response());
        $payload  = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);

        expect($response->getStatusCode())->toBe(StatusCodeInterface::STATUS_OK)
            ->and($response->getHeaderLine('Content-Type'))->toBe('application/json')
            ->and($payload['success'])->toBeTrue()
            ->and($payload['message'])->toContain('créé')
        ;
    });

    test('updateUser returns JSON 200 on success', function (): void {
        [$controller, $userApiService] = makeUserApiControllerHarness();
        $userApiService->expects(test()->once())
            ->method('updateUser')
            ->willReturn("Les informations de l'utilisateur ont bien été modifiées.")
        ;

        $response = $controller->updateUser(makeJsonApiRequest(sampleUserMutationPayload()), new Response());
        $payload  = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);

        expect($response->getStatusCode())->toBe(StatusCodeInterface::STATUS_OK)
            ->and($payload['success'])->toBeTrue()
        ;
    });

    test('updatePassword returns JSON 200 on success', function (): void {
        [$controller, $userApiService] = makeUserApiControllerHarness();
        $userApiService->expects(test()->once())
            ->method('updatePassword')
            ->willReturn("Le mot de passe de l'utilisateur a bien été modifié.")
        ;

        $response = $controller->updatePassword(makeJsonApiRequest(sampleUserMutationPayload()), new Response());
        $payload  = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);

        expect($response->getStatusCode())->toBe(StatusCodeInterface::STATUS_OK)
            ->and($payload['success'])->toBeTrue()
        ;
    });

    test('addUser rejects bad JSON with 400', function (): void {
        [$controller, $userApiService] = makeUserApiControllerHarness();
        $userApiService->expects(test()->never())->method('addUser');

        expect(fn (): ResponseInterface => $controller->addUser(makeJsonApiRequest('{bad'), new Response()))
            ->toThrow(GaapseException::class)
        ;
    });

    test('addUser returns JSON 409 when user already exists', function (): void {
        [$controller, $userApiService] = makeUserApiControllerHarness();
        $userApiService->expects(test()->once())
            ->method('addUser')
            ->willThrowException(new UserAlreadyExistsException('alice', 'exemple.fr', 'Alice', 'Dupont'))
        ;

        $response = $controller->addUser(makeJsonApiRequest(sampleUserMutationPayload()), new Response());
        $payload  = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);

        expect($response->getStatusCode())->toBe(StatusCodeInterface::STATUS_CONFLICT)
            ->and($payload['success'])->toBeFalse()
            ->and($payload['code'])->toBe(StatusCodeInterface::STATUS_CONFLICT)
            ->and($payload['message'])->toContain('existe déjà')
            ->and($payload['results'])->toBe([
                'login'            => 'alice',
                'organizationName' => 'exemple.fr',
            ])
        ;
    });
});
