<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Entity;

use DateTimeImmutable;
use DateTimeZone;
use Gaapse\Entity\Enum\AccountType;
use OpenApi\Attributes as OA;
use Override;
use SensitiveParameter;

/**
 * Class User, extends Person.
 *
 * @package Gaapse\Entity
 *
 * @author  Alexis ZUCHER <a.zucher@girondenumerique.fr>
 */
#[OA\Schema(title: 'Modèle utilisateur', description: 'Spécification du modèle de données relatif aux utilisateurs.', required: ['login', 'password', 'organizationName'], xml: new OA\Xml(name: 'User'))]
class User extends Person {
    /**
     * Prefix used to mark deactivated users.
     */
    public const string DEACTIVATED_PREFIX = 'Desactive_';

    /**
     * User password.
     */
    #[OA\Property(property: 'password', title: 'Password', description: "Mot de passe de l'utilisateur", type: 'string')]
    private ?string $password = null;

    /**
     * User applicationsArray.
     *
     * @var list<Application>|null
     */
    private ?array $applicationsArray = null;

    /**
     * User description.
     */
    private ?string $description = null;

    /**
     * User account type.
     */
    #[OA\Property(property: 'accountType', ref: AccountType::class, title: 'AccountType', description: "Type de compte de l'utilisateur")]
    private ?AccountType $accountType = null;

    /**
     * User date of last connection.
     */
    private ?DateTimeImmutable $lastConnection = null;

    /**
     * User modification logs.
     *
     * @var list<Log>|null
     */
    private ?array $logs = null;

    /**
     * User activity.
     */
    private ?Activity $activity = null;

    /**
     * User mailbox status.
     */
    private ?bool $mailboxStatus = null;

    /**
     * User mobile phone.
     */
    private ?string $mobilePhone = null;

    /**
     * User telephone number.
     */
    private ?string $telephoneNumber = null;

    /**
     * User image signature.
     */
    private ?string $imageSignature = null;

    /**
     * OIDC idToken.
     */
    private ?string $idToken = null;

    /**
     * OIDC accessToken.
     */
    private ?string $accessToken = null;

    /**
     * OIDC refreshToken.
     */
    private ?string $refreshToken = null;

    /**
     * Fields construtor.
     *
     * @param string $firstname User firstname
     * @param string $lastname  User lastname
     * @param string $login     User login
     * @param string $email     User email
     */
    public function __construct(?string $firstname, ?string $lastname, ?string $login, ?string $email = null) {
        $this->firstname = ucfirst($firstname ?? '');
        $this->lastname  = mb_strtoupper($lastname ?? '', 'UTF-8');
        $this->login     = strtolower($login ?? '');
        $this->email     = strtolower($email ?? '');
    }

    /**
     * Get user password.
     */
    public function getPassword(): ?string {
        return $this->password;
    }

    /**
     * Set user password.
     *
     * @param string $password User password
     */
    public function setPassword(#[SensitiveParameter] string $password): self {
        $this->password = $password;

        return $this;
    }

    /**
     * Get user name.
     */
    #[Override]
    public function getName(): string {
        return $this->firstname . ' ' . $this->lastname;
    }

    /**
     * Get user applicationsArray.
     *
     * @return list<Application>|null
     */
    public function getApplicationsArray(): ?array {
        return $this->applicationsArray;
    }

    /**
     * Set user applicationsArray.
     *
     * @param list<Application> $applicationsArray User applicationsArray
     */
    public function setApplicationsArray(array $applicationsArray): self {
        $this->applicationsArray = $applicationsArray;

        return $this;
    }

    /**
     * Get user description.
     */
    public function getDescription(): ?string {
        return $this->description;
    }

    /**
     * Set user description.
     *
     * @param string $description User description
     */
    public function setDescription(string $description): self {
        $this->description = $description;
        if ('-' !== $this->description) {
            // TODO !
            // $applications      = [];
            // $applicationsArray = explode('|', $this->description);
            // foreach ($applicationsArray as $application) {
            //     $applications[] = Application::{$application};
            // }

            // $this->applicationsArray = $applications;
        }

        return $this;
    }

    /**
     * Get user account type.
     */
    public function getAccountType(): ?AccountType {
        return $this->accountType;
    }

    /**
     * Set user account type.
     *
     * @param AccountType $accountType User account type
     */
    public function setAccountType(AccountType $accountType): self {
        $this->accountType = $accountType;

        return $this;
    }

    /**
     * Get user date of last connection.
     */
    public function getLastConnection(): ?DateTimeImmutable {
        return $this->lastConnection;
    }

    /**
     * Set user date of last connection.
     *
     * @param DateTimeImmutable $lastConnection date of last connection
     */
    public function setLastConnection(DateTimeImmutable $lastConnection): self {
        $this->lastConnection = $lastConnection;

        return $this;
    }

    /**
     * Get user modification logs.
     *
     * @return list<Log>|null
     */
    public function getLogs(): ?array {
        return $this->logs;
    }

    /**
     * Set user modification logs.
     *
     * @param list<Log> $logs User modification logs
     */
    public function setLogs(array $logs): self {
        $this->logs = $logs;

        return $this;
    }

    /**
     * Get user activity.
     */
    public function getActivity(): ?Activity {
        return $this->activity;
    }

    /**
     * Set user activity.
     *
     * @param Activity $activity User activity
     */
    public function setActivity(?Activity $activity): self {
        $this->activity = $activity;

        return $this;
    }

    /**
     * Get user mailbox status.
     */
    public function getMailboxStatus(): ?bool {
        return $this->mailboxStatus;
    }

    /**
     * Set user mailbox status.
     *
     * @param bool $mailboxStatus mailbox status
     */
    public function setMailboxStatus(bool $mailboxStatus): self {
        $this->mailboxStatus = $mailboxStatus;

        return $this;
    }

    /**
     * Get user mobile phone.
     */
    public function getMobilePhone(): ?string {
        return $this->mobilePhone;
    }

    /**
     * Set user mobile phone.
     *
     * @param string $mobilePhone mobile phone
     */
    public function setMobilePhone(string $mobilePhone): self {
        $this->mobilePhone = $mobilePhone;

        return $this;
    }

    /**
     * Get user telephone number.
     */
    public function getTelephoneNumber(): ?string {
        return $this->telephoneNumber;
    }

    /**
     * Set user telephone number.
     *
     * @param string $telephoneNumber telephone number
     */
    public function setTelephoneNumber(string $telephoneNumber): self {
        $this->telephoneNumber = $telephoneNumber;

        return $this;
    }

    /**
     * Get user jpeg signature.
     */
    public function getImageSignature(): ?string {
        return $this->imageSignature;
    }

    /**
     * Set user image signature.
     *
     * @param string $imagedata image signature
     */
    public function setImageSignature(string $imagedata): self {
        $this->imageSignature = $imagedata;

        return $this;
    }

    /**
     * Get OIDC IdToken.
     */
    public function getIdToken(): ?string {
        return $this->idToken;
    }

    /**
     * Set OIDC IdToken.
     *
     * @param string $idToken OIDC IdToken
     */
    public function setIdToken(#[SensitiveParameter] string $idToken): self {
        $this->idToken = $idToken;

        return $this;
    }

    /**
     * Get OIDC accessToken.
     */
    public function getAccessToken(): ?string {
        return $this->accessToken;
    }

    /**
     * Set OIDC accessToken.
     *
     * @param string $accessToken OIDC accessToken
     */
    public function setAccessToken(#[SensitiveParameter] string $accessToken): self {
        $this->accessToken = $accessToken;

        return $this;
    }

    /**
     * Get OIDC refreshToken.
     */
    public function getRefreshToken(): ?string {
        return $this->refreshToken;
    }

    /**
     * Set OIDC refreshToken.
     *
     * @param string $refreshToken OIDC refreshToken
     */
    public function setRefreshToken(#[SensitiveParameter] string $refreshToken): self {
        $this->refreshToken = $refreshToken;

        return $this;
    }

    /**
     * Check if user is deactivated.
     */
    public function isDeactivated(): bool {
        return str_starts_with($this->firstname, self::DEACTIVATED_PREFIX);
    }

    /**
     * To string.
     */
    #[Override]
    public function __toString(): string {
        return $this->firstname . ' ' . $this->lastname . ' (' . $this->login . ')';
    }

    /**
     * JSON serialization.
     *
     * @return array<string, mixed>
     */
    #[Override]
    public function jsonSerialize(): array {
        $all = get_object_vars($this);
        // we do not want to serialize imageSignature !!
        unset($all['imageSignature']);

        if ($all['password'] ?? null) {
            $all['password'] = '********';
        }

        // We only want the key of the enum
        if (($all['accountType'] ?? null) instanceof AccountType) {
            $all['accountType'] = $all['accountType']->name;
        }

        $all['isDeactivated'] = $this->isDeactivated();

        // Last connection: expose as Ymd-Hi string for API/frontend compatibility
        $all['lastConnection'] = $this->lastConnection?->setTimezone(new DateTimeZone('UTC'))->format(DateTimeImmutable::ATOM);

        // we do not want to serialize id / access and refresh tokens !!
        unset($all['idToken'], $all['accessToken'], $all['refreshToken']);

        return $all;
    }
}
