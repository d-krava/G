<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Controller\Action;

use Fig\Http\Message\StatusCodeInterface;
use Gaapse\Entity\Application;
use Gaapse\Entity\Exception\GaapseException;
use Gaapse\Lib\ApplicationDAO;
use Gaapse\Service\ApplicationService;
use Gaapse\Utils\ArrayUtils;
use Gaapse\Utils\StringUtils;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * ApplicationActionController.
 *
 * @package Gaapse\Controller\Action
 *
 * @author  Xavier MADIOT <x.madiot@girondenumerique.fr>
 */
final class ApplicationActionController extends ActionController {
    private const string THE_APPLICATION = "L'application ";

    private const string ACTION_CONFIRMATION_YES = 'oui';

    public function __construct(ContainerInterface $container, private readonly ApplicationDAO $applicationDao, private readonly ApplicationService $applicationService) {
        parent::__construct($container);
    }

    /**
     * Add a new application group.
     *
     * @param ServerRequestInterface $request  The request
     * @param ResponseInterface      $response The response
     *
     * @return ResponseInterface The response
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    public function add(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        if ($this->checkParams($request, $request->getParsedBody())) {
            $url         = ArrayUtils::get($request->getParsedBody(), 'current-url');
            $application = $this->getApplicationFromRequest($request);
            try {
                if ($this->applicationDao->addApplication($application)) {
                    $this->flash->add('success', self::THE_APPLICATION . $application->getName() . ' a bien &eacute;t&eacute; ajout&eacute;e.');
                } else {
                    $this->flash->add('warning', self::THE_APPLICATION . $application->getName() . " a &eacute;t&eacute; ajout&eacute;e, mais l'op&eacute;ration est partielle sur certains serveurs LDAP. Une incoh&eacute;rence temporaire est possible.");
                }
            } catch (GaapseException $e) {
                if (StatusCodeInterface::STATUS_CONFLICT === $e->getCode()) {
                    $this->flash->add('warning', $e->getMessage());
                } else {
                    $this->flash->add('error', $e->getMessage());
                }
            }

            return $response->withHeader('Location', $url)->withStatus(302);
        }

        return $response;
    }

    /**
     * Edit application.
     *
     * @param ServerRequestInterface $request  The request
     * @param ResponseInterface      $response The response
     *
     * @return ResponseInterface The response
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    public function edit(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        if ($this->checkParams($request, $request->getParsedBody())) {
            $url         = ArrayUtils::get($request->getParsedBody(), 'current-url');
            $application = $this->getApplicationFromRequest($request);

            try {
                if ($this->applicationDao->updateApplication($application)) {
                    $this->flash->add('success', self::THE_APPLICATION . $application->getName() . ' a bien &eacute;t&eacute; mise à jour.');
                } else {
                    $this->flash->add('warning', self::THE_APPLICATION . $application->getName() . " a &eacute;t&eacute; mise à jour, mais l'op&eacute;ration est partielle sur certains serveurs LDAP. Une incoh&eacute;rence temporaire est possible.");
                }
            } catch (GaapseException $e) {
                $this->flash->add('error', $e->getMessage());
            }

            return $response->withHeader('Location', $url)->withStatus(302);
        }

        return $response;
    }

    /**
     * Delete application group.
     *
     * @param ServerRequestInterface $request  The request
     * @param ResponseInterface      $response The response
     *
     * @return ResponseInterface The response
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    public function delete(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        if ($this->checkParams($request, $request->getParsedBody())) {
            $url         = ArrayUtils::get($request->getParsedBody(), 'current-url');
            $application = $this->getApplicationFromRequest($request);
            try {
                if ($this->applicationDao->deleteApplication($application)) {
                    $this->flash->add('success', self::THE_APPLICATION . $application->getName() . ' a bien &eacute;t&eacute; supprim&eacute;e.');
                } else {
                    $this->flash->add('warning', self::THE_APPLICATION . $application->getName() . ' a &eacute;t&eacute; supprim&eacute;e partiellement sur certains serveurs LDAP. Une incoh&eacute;rence temporaire est possible.');
                }
            } catch (GaapseException $e) {
                $this->flash->add('error', $e->getMessage());
            }

            return $response->withHeader('Location', '' === $url ? '/configuration' : $url)->withStatus(302);
        }

        return $response;
    }

    /**
     * Load organizations associations.
     *
     * @param ServerRequestInterface $request  The request
     * @param ResponseInterface      $response The response
     *
     * @return ResponseInterface The response
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    public function load(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        $params = $request->getParsedBody();
        if ($this->checkParams($request, $params)) {
            $applications = $this->applicationDao->getApplications();
            $data         = [
                'totalApplications' => count($applications),
                'total'             => count($applications),
                'rows'              => $applications,
            ];
            $response->getBody()->write(json_encode($data));
        }

        return $response->withHeader('Content-Type', 'application/json');
    }

    /**
     * Load users by application.
     *
     * @param ServerRequestInterface $request  The request
     * @param ResponseInterface      $response The response
     *
     * @return ResponseInterface The response
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    public function loadUsersByApplication(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        $params = $request->getParsedBody();
        if ($this->checkParams($request, $params)) {
            $applicationCode = ArrayUtils::get($params, 'applicationCode');
            $users           = $this->applicationDao->getUsersByApplication($applicationCode);
            $data            = ['total' => count($users), 'totalNotFiltered' => count($users), 'rows' => $users];
            $response->getBody()->write(json_encode($data));
        }

        return $response->withHeader('Content-Type', 'application/json');
    }

    /**
     * Add users to an application (LDAP uniqueMember on the application group).
     *
     * @param ServerRequestInterface $request  The request
     * @param ResponseInterface      $response The response
     *
     * @return ResponseInterface The response
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    public function addUsersToApplication(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        $params = $request->getParsedBody();
        if ($this->checkParams($request, $params)) {
            $url             = (string) ArrayUtils::get($params, 'current-url');
            $applicationCode = (string) ArrayUtils::get($params, 'application-code');
            $userLogins      = (string) ArrayUtils::get($params, 'user-logins');

            try {
                $result = $this->applicationService->addUsersToApplication($applicationCode, $userLogins);
                $this->setFlashMessages($result->toFlashMessages());
            } catch (GaapseException $exception) {
                $this->flash->add('error', $exception->getMessage());
            }

            return $response->withHeader('Location', '' === $url ? '/configuration' : $url)->withStatus(302);
        }

        return $response;
    }

    /**
     * Remove a user from an application.
     *
     * @param ServerRequestInterface $request  The request
     * @param ResponseInterface      $response The response
     *
     * @return ResponseInterface The response
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    public function removeUserFromApplication(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        $params = $request->getParsedBody();
        if ($this->checkParams($request, $params)) {
            $url             = ArrayUtils::get($params, 'current-url');
            $applicationCode = (string) (ArrayUtils::get($params, 'application-code') ?? ArrayUtils::get($params, 'applicationCode'));
            $userReference   = (string) (ArrayUtils::get($params, 'user-login') ?? ArrayUtils::get($params, 'userId'));

            try {
                if ($this->applicationDao->removeUserFromApplication($applicationCode, $userReference)) {
                    $this->flash->add('success', "L'utilisateur a bien &eacute;t&eacute; retir&eacute; de l'application.");
                } else {
                    $this->flash->add('warning', "L'utilisateur a bien &eacute;t&eacute; retir&eacute; de l'application, mais l'op&eacute;ration est partielle sur certains serveurs LDAP. Une incoh&eacute;rence temporaire est possible.");
                }
            } catch (GaapseException $e) {
                if (StatusCodeInterface::STATUS_NOT_FOUND === $e->getCode()) {
                    $this->flash->add('warning', $e->getMessage());
                } else {
                    $this->flash->add('error', $e->getMessage() . self::PERSISTENT_PROBLEM);
                }
            }

            return $response->withHeader('Location', '' === (string) $url ? '/configuration' : (string) $url)->withStatus(302);
        }

        return $response;
    }

    /**
     * Remove selected users from an application.
     *
     * @param ServerRequestInterface $request  The request
     * @param ResponseInterface      $response The response
     *
     * @return ResponseInterface The response
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    public function removeSelectedUsersFromApplication(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        $params = $request->getParsedBody();
        if ($this->checkParams($request, $params)) {
            $numberOfFullyRemovedUsers     = 0;
            $numberOfPartiallyRemovedUsers = 0;
            $numberOfFailedRemovals        = 0;
            $url                           = ArrayUtils::get($params, 'current-url');
            $applicationCode               = (string) ArrayUtils::get($params, 'application-code');
            $removeConfirmation            = ArrayUtils::get($params, 'action-confirmation');
            $logins                        = ArrayUtils::get($params, 'logins');
            $numberOfUsers                 = is_array($logins) ? count($logins) : 0;

            if (empty($removeConfirmation) || 0 !== strcmp(strtolower((string) $removeConfirmation), self::ACTION_CONFIRMATION_YES)) {
                $this->flash->add('warning', 'Il semblerait que vous ayez mal saisi la confirmation de retrait, ou vous ne confirmez pas celui-ci.');
            } else {
                if (is_array($logins)) {
                    foreach ($logins as $login) {
                        if (!is_string($login)) {
                            continue;
                        }

                        if ('' === trim($login)) {
                            continue;
                        }

                        try {
                            if ($this->applicationDao->removeUserFromApplication($applicationCode, $login)) {
                                ++$numberOfFullyRemovedUsers;
                            } else {
                                ++$numberOfPartiallyRemovedUsers;
                            }
                        } catch (GaapseException) {
                            ++$numberOfFailedRemovals;
                        }
                    }
                }

                if (0 === $numberOfFullyRemovedUsers && 0 === $numberOfPartiallyRemovedUsers) {
                    $this->flash->add('error', "Une erreur est survenue lors du retrait en masse des utilisateurs de l'application.");
                } elseif (0 === $numberOfFailedRemovals && 0 === $numberOfPartiallyRemovedUsers) {
                    $this->flash->add('success', "Tous les utilisateurs ont bien &eacute;t&eacute; retir&eacute;s de l'application.");
                } else {
                    $this->flash->add(
                        'warning',
                        'Retrait en masse partiel : ' . $numberOfFullyRemovedUsers . ' retraits complets, '
                        . $numberOfPartiallyRemovedUsers . ' retraits partiels (r&eacute;plication incompl&egrave;te), '
                        . $numberOfFailedRemovals . ' &eacute;checs sur un total de ' . $numberOfUsers . '.'
                    );
                }
            }

            return $response->withHeader('Location', '' === (string) $url ? '/configuration' : (string) $url)->withStatus(302);
        }

        return $response;
    }

    /**
     * Build an Application from request body.
     *
     * @param ServerRequestInterface $request The request
     *
     * @return Application|null The application or null if the request is invalid
     */
    private function getApplicationFromRequest(ServerRequestInterface $request): ?Application {
        $params = $request->getParsedBody();
        if (ArrayUtils::arrayIsNotEmpty($params)) {
            $code        = ArrayUtils::get($params, 'application-code');
            $name        = ArrayUtils::get($params, 'application-name');
            $description = ArrayUtils::get($params, 'application-description');

            $application = new Application();
            // For a creation, code is generated from name using slugger, for an edition, code is kept as is.
            $application->setCode(empty($code) ? strtolower(StringUtils::slug($name)->toString()) : $code);
            $application->setName($name);
            $application->setDescription($description);

            return $application;
        }

        return null;
    }
}
