<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Service;

use Fig\Http\Message\StatusCodeInterface;
use Gaapse\Dto\OrganizationApiRequest;
use Gaapse\Dto\OrganizationCreateResult;
use Gaapse\Entity\Enum\Action;
use Gaapse\Entity\Enum\Rank;
use Gaapse\Entity\Exception\GaapseException;
use Gaapse\Entity\Exception\OrganizationAlreadyExistsException;
use Gaapse\Entity\Executor;
use Gaapse\Entity\Log;
use Gaapse\Entity\Organization;
use Gaapse\Entity\User;
use Gaapse\Lib\LogDAO;
use Gaapse\Lib\OrganizationDAO;
use Gaapse\Lib\UserDAO;

/**
 * Shared organization create / SIRET update for API and admin UI.
 *
 * @package Gaapse\Service
 *
 * @author  William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
readonly class OrganizationService {
    private const string DOMAIN_NAME_PATTERN = '/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/';

    private const string SIRET_PATTERN = '/^[0-9]{14}$/';

    public function __construct(
        private OrganizationDAO $organizationDao,
        private UserDAO $userDao,
        private LogDAO $logDao,
    ) {
    }

    /**
     * Create an organization from an API request (ADMINGN executor required).
     *
     * @throws GaapseException
     * @throws OrganizationAlreadyExistsException
     */
    public function createFromApi(OrganizationApiRequest $request): OrganizationCreateResult {
        $executorUser = $this->resolveAdmingnExecutor($request);

        return $this->create($request->name, $request->siret, $executorUser);
    }

    /**
     * Create an organization with a mandatory SIRET.
     *
     * @throws GaapseException
     * @throws OrganizationAlreadyExistsException
     */
    public function create(string $name, string $siret, User $executor): OrganizationCreateResult {
        $normalizedName  = $this->normalizeAndValidateName($name);
        $normalizedSiret = $this->normalizeAndValidateSiret($siret);

        $existing = $this->organizationDao->getOrganizationByName($normalizedName);
        if ($existing instanceof Organization) {
            throw new OrganizationAlreadyExistsException($normalizedName, $existing->getSiret());
        }

        $organizationSynced = $this->organizationDao->addOrganization($normalizedName);
        $siretSynced        = $this->organizationDao->updateOrganizationSiret($normalizedName, $normalizedSiret);
        $fullySynced        = $organizationSynced && $siretSynced;

        $logMessage = 'Le domaine ' . $normalizedName . ' a été créée par '
            . $executor->getFirstname() . ' ' . $executor->getLastname();
        $this->logDao->addLog(new Log(
            Action::ADDORGANIZATION,
            $logMessage,
            Executor::createFromUser($executor),
            $normalizedName,
            null
        ));

        $message = $fullySynced
            ? sprintf('La collectivité %s a bien été créée.', $normalizedName)
            : sprintf(
                "La collectivité %s a bien été créée, mais l'opération est partielle sur certains serveurs LDAP. Une incohérence temporaire est possible.",
                $normalizedName
            );

        return new OrganizationCreateResult(
            name: $normalizedName,
            siret: $normalizedSiret,
            message: $message,
            fullySynced: $fullySynced,
        );
    }

    /**
     * Update organization SIRET from an API request (ADMINGN executor required).
     *
     * @throws GaapseException
     */
    public function updateSiretFromApi(OrganizationApiRequest $request): OrganizationCreateResult {
        $executorUser = $this->resolveAdmingnExecutor($request);

        return $this->updateSiret($request->name, $request->siret, $executorUser);
    }

    /**
     * Update organization SIRET.
     *
     * @throws GaapseException
     */
    public function updateSiret(string $name, string $siret, User $executor): OrganizationCreateResult {
        $normalizedName  = $this->normalizeAndValidateName($name);
        $normalizedSiret = $this->normalizeAndValidateSiret($siret);

        $existing = $this->organizationDao->getOrganizationByName($normalizedName);
        if (!$existing instanceof Organization) {
            throw new GaapseException(sprintf('Collectivité (%s) introuvable.', $normalizedName), StatusCodeInterface::STATUS_NOT_FOUND);
        }

        $fullySynced = $this->organizationDao->updateOrganizationSiret($normalizedName, $normalizedSiret);

        $logMessage = 'Le SIRET du domaine ' . $normalizedName . ' a été modifié par '
            . $executor->getFirstname() . ' ' . $executor->getLastname();
        $this->logDao->addLog(new Log(
            Action::EDITORGANIZATIONSIRET,
            $logMessage,
            Executor::createFromUser($executor),
            $normalizedName,
            null
        ));

        $message = $fullySynced
            ? sprintf('Le SIRET du domaine %s a bien été modifié.', $normalizedName)
            : sprintf(
                "Le SIRET du domaine %s a été modifié, mais l'opération est partielle sur certains serveurs LDAP. Une incohérence temporaire est possible.",
                $normalizedName
            );

        return new OrganizationCreateResult(
            name: $normalizedName,
            siret: $normalizedSiret,
            message: $message,
            fullySynced: $fullySynced,
        );
    }

    /**
     * @return non-empty-string
     *
     * @throws GaapseException
     */
    public function normalizeAndValidateName(string $name): string {
        $normalized = strtolower(trim($name));
        if ('' === $normalized) {
            throw new GaapseException("Le nom du domaine n'a pas été renseigné.", StatusCodeInterface::STATUS_BAD_REQUEST);
        }

        if (1 !== preg_match(self::DOMAIN_NAME_PATTERN, $normalized)) {
            throw new GaapseException('Le nom du domaine est invalide. Utilisez uniquement des minuscules, chiffres, points et tirets.', StatusCodeInterface::STATUS_BAD_REQUEST);
        }

        return $normalized;
    }

    /**
     * @return non-empty-string
     *
     * @throws GaapseException
     */
    public function normalizeAndValidateSiret(string $siret): string {
        $normalized = preg_replace('/\s+/', '', $siret) ?? '';
        if (1 !== preg_match(self::SIRET_PATTERN, $normalized)) {
            throw new GaapseException('Le numéro SIRET doit contenir 14 chiffres.', StatusCodeInterface::STATUS_BAD_REQUEST);
        }

        return $normalized;
    }

    /**
     * @throws GaapseException
     */
    private function resolveAdmingnExecutor(OrganizationApiRequest $request): User {
        $executorUser = $this->userDao->getUser($request->executorOrganizationName, $request->executorLogin);

        if (!$executorUser instanceof User) {
            throw new GaapseException("L'exécutant " . $request->executorLogin . '@' . $request->executorOrganizationName . " n'existe pas.", StatusCodeInterface::STATUS_NOT_FOUND);
        }

        if (Rank::ADMINGN !== $executorUser->getRank()) {
            throw new GaapseException("Vous n'êtes pas autorisé à accéder à cette ressource.", StatusCodeInterface::STATUS_FORBIDDEN);
        }

        return $executorUser;
    }
}
