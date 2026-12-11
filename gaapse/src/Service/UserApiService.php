<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Service;

use Fig\Http\Message\StatusCodeInterface;
use Gaapse\App\Settings\SettingsInterface;
use Gaapse\Dto\UserApiRequest;
use Gaapse\Entity\Enum\AccountType;
use Gaapse\Entity\Enum\Action;
use Gaapse\Entity\Enum\Rank;
use Gaapse\Entity\Exception\GaapseException;
use Gaapse\Entity\Exception\UserAlreadyExistsException;
use Gaapse\Entity\Executor;
use Gaapse\Entity\Log;
use Gaapse\Entity\User;
use Gaapse\Lib\LogDAO;
use Gaapse\Lib\OrganizationDAO;
use Gaapse\Lib\UserDAO;
use SensitiveParameter;

/**
 * Service for utilisateur API mutations (create, update, password change).
 *
 * @package Gaapse\Service
 *
 * @author  William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
readonly class UserApiService {
    private const string INTERNAL_ERROR_MESSAGE = "Une erreur interne s'est produite lors du traitement de votre requête.";

    private const string MISSING_FIELD_ERROR_MESSAGE = 'Les champs obligatoires ne sont pas renseignés.';

    public function __construct(
        private UserDAO $userDao,
        private OrganizationDAO $organizationDao,
        private LogDAO $logDao,
        private DomainAuthorizationPolicy $domainAuthorizationPolicy,
        private SettingsInterface $settings,
    ) {
    }

    /**
     * Create a user in OpenLDAP.
     *
     * @throws GaapseException
     */
    public function addUser(UserApiRequest $request): string {
        if (null === $request->password || '' === $request->password) {
            throw new GaapseException(self::MISSING_FIELD_ERROR_MESSAGE, StatusCodeInterface::STATUS_BAD_REQUEST);
        }

        $executorUser = $this->resolveAuthorizedExecutor($request);
        $this->assertOrganizationExists($request->organizationName);
        $this->assertPasswordStrength($request->password, "Le mot de passe de l'utilisateur n'est pas assez robuste.");

        $existingUser = $this->userDao->getUser($request->organizationName, $request->login);
        if ($existingUser instanceof User) {
            throw new UserAlreadyExistsException($existingUser->getLogin(), $request->organizationName, $existingUser->getFirstname(), $existingUser->getLastname());
        }

        $rank = $this->resolveRankForCreate($request, $executorUser);

        $user = new User($request->firstname, $request->lastname, $request->login, $request->email);
        $user->setPassword($request->password);
        $user->setRank($rank);
        $user->setDescription('-');
        $user->setOrganizationName($request->organizationName);
        $this->applyAccountType($user, $request->accountTypeKey);

        if (!$this->userDao->addUser($request->organizationName, $user)) {
            throw new GaapseException(self::INTERNAL_ERROR_MESSAGE);
        }

        $this->organizationDao->deleteOrganizationsCache();

        $concernedUser = $this->userDao->getUser($request->organizationName, $user->getLogin());
        $logMessage    = "L'utilisateur " . $user->getFirstname() . ' ' . $user->getLastname()
            . " de l'organisation " . $request->organizationName
            . ' a été ajouté via API par '
            . $executorUser->getFirstname() . ' ' . $executorUser->getLastname();

        $this->registerLog(Action::ADDUSERAPI, $logMessage, $executorUser, $request->organizationName, $concernedUser);

        return "L'utilisateur " . $user->getFirstname() . ' ' . $user->getLastname() . ' a bien été créé.';
    }

    /**
     * Update user information, optionally including password.
     *
     * @throws GaapseException
     */
    public function updateUser(UserApiRequest $request): string {
        $executorUser = $this->resolveAuthorizedExecutor($request);
        $this->assertOrganizationExists($request->organizationName);

        if (null !== $request->password) {
            $this->assertPasswordStrength($request->password, "Le nouveau mot de passe de l'utilisateur n'est pas assez robuste.");
        }

        $user = $this->userDao->getUser($request->organizationName, $request->login);

        if (!$user instanceof User) {
            throw new GaapseException("L'utilisateur " . $request->login . " n'existe pas dans l'organisation " . $request->organizationName . '.', StatusCodeInterface::STATUS_NOT_FOUND);
        }

        $this->feedUserObject($user, $request, $executorUser);

        if (!$this->userDao->updateUser($request->organizationName, $user)) {
            throw new GaapseException(self::INTERNAL_ERROR_MESSAGE);
        }

        $this->organizationDao->deleteOrganizationsCache();
        $this->syncPasswordToExternalApplicationsIfNeeded($request->organizationName, $request->login, $request->password);

        $concernedUser = $this->userDao->getUser($request->organizationName, $user->getLogin());
        $logMessage    = "L'utilisateur " . $user->getFirstname() . ' ' . $user->getLastname()
            . " de l'organisation " . $request->organizationName . ' a été modifié via API par '
            . $executorUser->getFirstname() . ' ' . $executorUser->getLastname();

        $this->registerLog(Action::UPDATEUSERAPI, $logMessage, $executorUser, $request->organizationName, $concernedUser);

        return "Les informations de l'utilisateur ont bien été modifiées.";
    }

    /**
     * Update user password only.
     *
     * @throws GaapseException
     */
    public function updatePassword(UserApiRequest $request): string {
        if (null === $request->password || '' === $request->password) {
            throw new GaapseException(self::MISSING_FIELD_ERROR_MESSAGE, StatusCodeInterface::STATUS_BAD_REQUEST);
        }

        $executorUser = $this->resolveAuthorizedExecutor($request);
        $this->assertOrganizationExists($request->organizationName);
        $this->assertPasswordStrength($request->password, "Le nouveau mot de passe de l'utilisateur n'est pas assez robuste.");

        $user = $this->userDao->getUser($request->organizationName, $request->login);

        if (!$user instanceof User) {
            throw new GaapseException("L'utilisateur " . $request->login . " n'existe pas dans l'organisation " . $request->organizationName . '.', StatusCodeInterface::STATUS_NOT_FOUND);
        }

        $user->setPassword($request->password);

        if (!$this->userDao->updateUser($request->organizationName, $user)) {
            throw new GaapseException(self::INTERNAL_ERROR_MESSAGE);
        }

        $this->syncPasswordToExternalApplicationsIfNeeded($request->organizationName, $request->login, $request->password);

        $concernedUser = $this->userDao->getUser($request->organizationName, $user->getLogin());
        $logMessage    = "Le mot de passe de l'utilisateur " . $user->getFirstname() . ' ' . $user->getLastname()
            . " de l'organisation " . $request->organizationName
            . ' a été modifié par via API par '
            . $executorUser->getFirstname() . ' ' . $executorUser->getLastname();

        $this->registerLog(Action::UPDATEPASSWORDAPI, $logMessage, $executorUser, $request->organizationName, $concernedUser);

        return "Le mot de passe de l'utilisateur a bien été modifié.";
    }

    /**
     * @throws GaapseException
     */
    private function resolveAuthorizedExecutor(UserApiRequest $request): User {
        $executorUser = $this->userDao->getUser($request->executorOrganizationName, $request->executorLogin);

        if (!$executorUser instanceof User) {
            throw new GaapseException("L'exécutant " . $request->executorLogin . '@' . $request->executorOrganizationName . " n'existe pas.", StatusCodeInterface::STATUS_NOT_FOUND);
        }

        if (!$this->domainAuthorizationPolicy->canAdministerOrganization($executorUser, $request->organizationName)) {
            throw new GaapseException("Vous n'êtes pas autorisé à accéder à cette ressource.", StatusCodeInterface::STATUS_FORBIDDEN);
        }

        return $executorUser;
    }

    /**
     * @throws GaapseException
     */
    private function assertOrganizationExists(string $organizationName): void {
        $organizationNames = $this->organizationDao->getNameOfOrganizations();
        if (!in_array($organizationName, $organizationNames, true)) {
            throw new GaapseException("L'organisation " . $organizationName . " n'existe pas.", StatusCodeInterface::STATUS_NOT_FOUND);
        }
    }

    /**
     * @throws GaapseException
     */
    private function resolveRankForCreate(UserApiRequest $request, User $executorUser): Rank {
        if (null === $request->rankName) {
            return Rank::AGENT;
        }

        $rank = $this->parseRankName($request->rankName);
        $this->assertCanAssignRank($rank, $executorUser);

        return $rank;
    }

    /**
     * @throws GaapseException
     */
    private function feedUserObject(User $user, UserApiRequest $request, User $executorUser): void {
        if (null !== $request->password) {
            $user->setPassword($request->password);
        }

        if (null !== $request->firstname) {
            $user->setFirstname($request->firstname);
        }

        if (null !== $request->lastname) {
            $user->setLastname($request->lastname);
        }

        if (null !== $request->email) {
            $user->setEmail($request->email);
        }

        if (null !== $request->rankName) {
            $rank = $this->parseRankName($request->rankName);
            $this->assertCanAssignRank($rank, $executorUser);
            $user->setRank($rank);
        }

        if (null !== $request->accountTypeKey) {
            $this->applyAccountType($user, $request->accountTypeKey);
        }
    }

    /**
     * @throws GaapseException
     */
    private function parseRankName(string $rankName): Rank {
        $rank = Rank::tryFromName($rankName);
        if (!$rank instanceof Rank) {
            throw new GaapseException('Le rôle fourni est invalide. Valeurs acceptées : ' . implode(', ', Rank::names()) . '.', StatusCodeInterface::STATUS_BAD_REQUEST);
        }

        return $rank;
    }

    /**
     * Apply account type when provided; reject unknown keys with HTTP 400.
     * When omitted (null), keeps UserDAO defaulting behaviour (AGENT / legacy Fonctionnel).
     *
     * @throws GaapseException
     */
    private function applyAccountType(User $user, ?string $accountTypeKey): void {
        if (null === $accountTypeKey) {
            $this->userDao->setUserAccountType($user, null);

            return;
        }

        if (!AccountType::tryFromName($accountTypeKey) instanceof AccountType) {
            throw new GaapseException('Le type de compte fourni est invalide. Valeurs acceptées : ' . implode(', ', AccountType::names()) . '.', StatusCodeInterface::STATUS_BAD_REQUEST);
        }

        $this->userDao->setUserAccountType($user, $accountTypeKey);
    }

    /**
     * @throws GaapseException
     */
    private function assertCanAssignRank(Rank $rank, User $executorUser): void {
        if (Rank::ADMINGN === $rank && Rank::ADMINGN !== $executorUser->getRank()) {
            throw new GaapseException("Vous n'êtes pas autorisé à attribuer le rôle Administrateur GN.", StatusCodeInterface::STATUS_FORBIDDEN);
        }
    }

    /**
     * @throws GaapseException
     */
    private function assertPasswordStrength(#[SensitiveParameter] string $password, string $message): void {
        if (!$this->userDao->checkPasswordStrengthLength($password)) {
            throw new GaapseException($message, StatusCodeInterface::STATUS_BAD_REQUEST);
        }
    }

    private function syncPasswordToExternalApplicationsIfNeeded(
        string $organizationName,
        string $login,
        #[SensitiveParameter]
        ?string $password,
    ): void {
        if (null === $password || '' === $password) {
            return;
        }

        if (!$this->settings->get('env.production')) {
            return;
        }

        $this->userDao->updatePasswordInExternalApplications($organizationName, $login, $password);
    }

    private function registerLog(Action $action, string $message, User $executorUser, string $domain, ?User $concernedUser): void {
        $executor = Executor::createFromUser($executorUser);
        $this->logDao->addLog(new Log($action, $message, $executor, $domain, $concernedUser));
    }
}
