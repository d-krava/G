<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Controller\Action;

use Exception;
use finfo;
use Gaapse\Entity\Application;
use Gaapse\Entity\Enum\AccountType;
use Gaapse\Entity\Enum\Action;
use Gaapse\Entity\Enum\Rank;
use Gaapse\Entity\Exception\GaapseException;
use Gaapse\Entity\OrganizationsAssociation;
use Gaapse\Entity\User;
use Gaapse\Lib\ApplicationDAO;
use Gaapse\Lib\OrganizationDAO;
use Gaapse\Lib\OrganizationsAssociationDAO;
use Gaapse\Lib\UserDAO;
use Gaapse\Utils\ArrayUtils;
use Gaapse\Utils\StringUtils;
use League\Csv\Info;
use League\Csv\Reader;
use League\Csv\Statement;
use Odan\Session\SessionInterface;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Ramsey\Uuid\UuidInterface;
use SensitiveParameter;
use Slim\Psr7\UploadedFile;

/**
 * UserActionController.
 *
 * @package Gaapse\Controller\Action
 *
 * @author  Alexis ZUCHER <a.zucher@girondenumerique.fr>
 */
final class UserActionController extends ActionController {
    private const int MAX_UPLOAD_SIZE_IN_BYTES = 512000; // 500KB

    private readonly UserDAO $userDao;

    private readonly ApplicationDAO $applicationDao;

    private readonly OrganizationDAO $organizationDao;

    private readonly OrganizationsAssociationDAO $organizationsAssociationDao;

    public function __construct(ContainerInterface $container) {
        parent::__construct($container);
        $this->userDao                     = $container->get(UserDAO::class);
        $this->applicationDao              = $container->get(ApplicationDAO::class);
        $this->organizationDao             = $container->get(OrganizationDAO::class);
        $this->organizationsAssociationDao = $container->get(OrganizationsAssociationDAO::class);
    }

    /**
     * Add user.
     *
     * @param ServerRequestInterface $request  The request
     * @param ResponseInterface      $response The response
     *
     * @return ResponseInterface The response
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     */
    public function add(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        $params = $request->getParsedBody();
        if ($this->checkParams($request, $params)) {
            $url              = ArrayUtils::get($params, 'current-url');
            $organizationName = ArrayUtils::get($params, 'organization-name');
            $login            = trim(strtolower((string) ArrayUtils::get($params, 'user-login')));
            $password         = ArrayUtils::get($params, 'user-password');
            $firstname        = ucfirst(strtolower((string) ArrayUtils::get($params, 'user-firstname')));
            $lastname         = mb_strtoupper((string) ArrayUtils::get($params, 'user-lastname'), 'UTF-8');
            $email            = strtolower((string) ArrayUtils::get($params, 'user-email'));
            $applicationArray = ArrayUtils::get($params, 'user-application');
            $level            = ArrayUtils::get($params, 'user-level');
            $mailbox          = 0 === strcmp(strtolower((string) ArrayUtils::get($params, 'user-mailbox')), 'on');
            $accountTypeKey   = ArrayUtils::get($params, 'user-account-type');

            $telephoneNumber = ArrayUtils::get($params, 'phone-number');
            $mobile          = ArrayUtils::get($params, 'tel-mobile');

            if (!$this->userDao->checkPasswordStrengthLength($password)) {
                $this->flash->add('warning', $this->getPasswordStrengthErrorMessage());

                return $response->withHeader('Location', $url)->withStatus(302);
            }

            $user = new User($firstname, $lastname, $login, $email);
            $user->setPassword($password);
            $rank = Rank::from($level);
            $user->setRank($rank);
            $user->setMailboxStatus($mailbox);
            $user->setTelephoneNumber($telephoneNumber);
            $user->setMobilePhone($mobile);
            $user->setOrganizationName($organizationName);

            if (AccountType::tryFromName($accountTypeKey) instanceof AccountType) {
                $user->setAccountType(AccountType::fromName($accountTypeKey));
            }

            // Check every privilege of applications for this user
            $this->setUserApplicationPrivilege($user, $applicationArray);

            try {
                if ($this->userDao->addUser($organizationName, $user)) {
                    $this->organizationDao->deleteOrganizationsCache();

                    $concernedUser = $this->userDao->getUser($organizationName, $user->getLogin());
                    $logMessage    = "L'utilisateur " . $user->getFirstname() . ' ' . $user->getLastname() . " de l'organisation " . $organizationName . ' a été ajouté par ' . $this->user->getFirstname() . ' ' . $this->user->getLastname();
                    $this->registerLog(Action::ADDUSER, $logMessage, $this->user, $organizationName, $concernedUser);

                    try {
                        $this->syncOrganizationsAssociationAdministrators(
                            $organizationName,
                            $login,
                            $rank,
                            ArrayUtils::get($params, 'user-organizations-associations')
                        );
                    } catch (Exception $syncException) {
                        $this->flash->add('warning', "Les regroupements de collectivit&eacute;s n'ont pas pu &ecirc;tre mis &agrave; jour : " . $syncException->getMessage());
                    }

                    $this->flash->add('success', "L'utilisateur " . $user->getName() . ' a bien &eacute;t&eacute; ajout&eacute; au domaine ' . $organizationName);
                } else {
                    $this->flash->add('error', "Une erreur est survenue lors de la cr&eacute;ation de l'utilisateur " . $user->getName() . ".<br />Veuillez r&eacute;essayer, si le probl&egrave;me persiste, veuillez contacter l'administrateur de cette plateforme");
                }
            } catch (Exception $e) {
                // Exception comes from GEMEL API for mailbox activation or if user already exists on domain
                $this->flash->add('warning', "Une erreur est survenue lors de la cr&eacute;ation de l'utilisateur " . $user->getName() . '.<br />' . $e->getMessage());
            }

            return $response->withHeader('Location', $url)->withStatus(302);
        }

        return $response;
    }

    /**
     * Massive add user.
     *
     * @param ServerRequestInterface $request  The request
     * @param ResponseInterface      $response The response
     *
     * @return ResponseInterface The response
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     */
    public function massiveAdd(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        $params = $request->getParsedBody();
        if ($this->checkParams($request, $params)) {
            $numberOfAddedUsers = 0;
            $numberOfUsers      = 0;
            $url                = ArrayUtils::get($params, 'current-url');
            $organizationName   = ArrayUtils::get($params, 'organization-name');

            $uploadedFiles = $request->getUploadedFiles();
            $file          = $uploadedFiles['csv-file'];

            $mailboxesToActivate = [];

            if ($this->isUploadOK($file) && $this->isUtf8File($file)) {
                $reader = Reader::from($file->getStream()->detach());

                // Finding the csv delimiter
                $stats = Info::getDelimiterStats($reader, [';', ',']);
                arsort($stats); // set the delimiter with the max results in position 0
                $delimiter = array_keys($stats)[0];
                $reader->setDelimiter($delimiter);

                $records       = new Statement()->process($reader);
                $numberOfUsers = count($records);
                foreach ($records->getRecords() as $record) {
                    if (count($record) > 4) {
                        // TODO : update this if gemel is disabled
                        [
                            $login,
                            $lastname,
                            $firstname,
                            $email,
                            $password,
                            $accountTypeKey,
                            $createMailbox,
                        ]     = $record;
                        $user = new User($firstname, $lastname, trim((string) $login), $email);
                        $user->setPassword($password);
                        $user->setDescription('-');
                        $user->setRank(Rank::AGENT);

                        $this->userDao->setUserAccountType($user, $accountTypeKey);

                        // Finally, we aggregate mailboxes to activate only if addUser is OK and we do the bulk activation afterwards
                        $user->setMailboxStatus(false);

                        try {
                            if ($this->userDao->addUser($organizationName, $user)) {
                                $concernedUser = $this->userDao->getUser($organizationName, $user->getLogin());
                                $logMessage    = "L'utilisateur " . $user->getFirstname() . ' ' . $user->getLastname() . " de l'organisation " . $organizationName . ' a été ajouté par ' . $this->user->getFirstname() . ' ' . $this->user->getLastname();
                                $this->registerLog(Action::ADDMASSIVEUSER, $logMessage, $this->user, $organizationName, $concernedUser);
                                if (isset($createMailbox) && '1' === trim($createMailbox)) {
                                    $mailboxesToActivate[] = $user->getLogin();
                                }

                                ++$numberOfAddedUsers;
                            } else {
                                throw new GaapseException("Une erreur indéterminée est survenue lors de l'ajout d'un utilisateur dans le domaine " . $organizationName);
                            }
                        } catch (Exception $e) {
                            $this->flash->add('error', $e->getMessage() . ' (ligne  <code>' . implode($reader->getDelimiter(), $record) . '</code>)');
                        }
                    } else {
                        $this->flash->add('error', 'Il manque des colonnes pour la ligne ' . implode($reader->getDelimiter(), $record));
                    }
                }
            }

            if ([] !== $mailboxesToActivate) {
                try {
                    if (!$this->userDao->activateMailboxes($organizationName, $mailboxesToActivate)) {
                        $this->flash->add('error', "Une erreur est survenue lors de l'activation des boîtes mail.");
                    }
                } catch (GaapseException $e) {
                    $this->flash->add('error', "Une erreur est survenue lors de l'activation des boîtes mail. (" . $e->getMessage() . ')');
                }
            }

            if (0 === $numberOfAddedUsers) {
                $this->flash->add('error', "Une erreur est survenue lors de l'ajout en masse");
            } elseif ($numberOfAddedUsers !== $numberOfUsers) {
                $this->organizationDao->deleteOrganizationsCache();
                $this->flash->add('warning', "Certains utilisateurs n'ont pas pu &ecirc;tre cr&eacute;&eacute;s, " . $numberOfAddedUsers . ' utilisateurs ont &eacute;t&eacute; ajout&eacute;s sur un total de ' . $numberOfUsers);
            } elseif ($numberOfAddedUsers === $numberOfUsers) {
                $this->organizationDao->deleteOrganizationsCache();
                $this->flash->add('success', 'Tous les utilisateurs ont bien &eacute;t&eacute; cr&eacute;&eacute;s');
            }

            return $response->withHeader('Location', $url)->withStatus(302);
        }

        return $response;
    }

    /**
     * Update user.
     *
     * @param ServerRequestInterface $request  The request
     * @param ResponseInterface      $response The response
     *
     * @return ResponseInterface The response
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     */
    public function update(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        $params = $request->getParsedBody();
        if ($this->checkParams($request, $params)) {
            $url              = ArrayUtils::get($params, 'current-url');
            $organizationName = ArrayUtils::get($params, 'organization-name');
            $login            = strtolower((string) ArrayUtils::get($params, 'user-login'));
            $password         = ArrayUtils::get($params, 'user-password');
            $firstname        = ucfirst(strtolower((string) ArrayUtils::get($params, 'user-firstname')));
            $lastname         = mb_strtoupper((string) ArrayUtils::get($params, 'user-lastname'), 'UTF-8');
            $email            = strtolower((string) ArrayUtils::get($params, 'user-email'));
            $applicationArray = ArrayUtils::get($params, 'user-application');
            $level            = ArrayUtils::get($params, 'user-level');
            $mailbox          = ArrayUtils::get($params, 'user-mailbox');
            $accountTypeKey   = ArrayUtils::get($params, 'user-account-type');
            $telephoneNumber  = ArrayUtils::get($params, 'phone-number');
            $mobile           = ArrayUtils::get($params, 'tel-mobile');
            $deleteSignature  = ArrayUtils::get($params, 'signature-delete', false);

            $user = new User($firstname, $lastname, $login, $email);
            $user->setPassword($password);
            $user->setMobilePhone($mobile);
            $user->setTelephoneNumber($telephoneNumber);
            $rank = Rank::from($level);
            $user->setRank($rank);
            $user->setOrganizationName($organizationName);

            if (AccountType::tryFromName($accountTypeKey) instanceof AccountType) {
                $user->setAccountType(AccountType::fromName($accountTypeKey));
            }

            if (
                !empty($password)
                && !$this->checkAndUpdateUserPassword($user, $password, $organizationName)
            ) {
                return $response->withHeader('Location', $url)->withStatus(302);
            }

            // Check every privilege of applications for this user
            $this->setUserApplicationPrivilege($user, $applicationArray);

            // Check if activate mailbox is check
            if (isset($mailbox)) {
                $user->setMailboxStatus(true);
            } else {
                $user->setMailboxStatus(false);
            }

            try {
                $uploadedFiles = $request->getUploadedFiles();
                $file          = $uploadedFiles['signature-upload'];
                if ($this->isUploadOK($file)) {
                    $this->validateSignatureFile($file);
                    $imageData = file_get_contents($file->getStream()->getMetadata('uri'));
                    $user->setImageSignature($imageData);
                } elseif ($deleteSignature) {
                    $user->setImageSignature('signature-delete');
                }

                if ($this->userDao->updateUser($organizationName, $user)) {
                    $this->flash->add('success', "L'utilisateur a &eacute;t&eacute; modifi&eacute; avec succ&egrave;s");
                    $this->organizationDao->deleteOrganizationsCache();
                    try {
                        $this->syncOrganizationsAssociationAdministrators(
                            $organizationName,
                            $login,
                            $rank,
                            ArrayUtils::get($params, 'user-organizations-associations')
                        );
                    } catch (Exception $syncException) {
                        $this->flash->add('warning', "Les regroupements de collectivit&eacute;s n'ont pas pu &ecirc;tre mis &agrave; jour : " . $syncException->getMessage());
                    }
                } else {
                    $this->flash->add('warning', "L'utilisateur a &eacute;t&eacute; modifi&eacute;, cependant la modification n'a pas pu &ecirc;tre effectu&eacute;e sur l'ensemble des serveurs car il est probable qu'il n'y soit pas r&eacute;f&eacute;renc&eacute; sur tous");
                    $this->organizationDao->deleteOrganizationsCache();
                }

                $logMessage = "L'utilisateur " . $user->getFirstname() . ' ' . $user->getLastname() . " de l'organisation " . $organizationName . ' a été modifié par ' . $this->user->getFirstname() . ' ' . $this->user->getLastname();
                $this->registerLog(Action::UPDATEUSER, $logMessage, $this->user, $organizationName, $user);
            } catch (Exception $exception) {
                $this->flash->add('error', $exception->getMessage());
            }

            return $response->withHeader('Location', $url)->withStatus(302);
        }

        return $response;
    }

    /**
     * Massive update user.
     *
     * @param ServerRequestInterface $request  The request
     * @param ResponseInterface      $response The response
     *
     * @return ResponseInterface The response
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     */
    public function massiveUpdate(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        $params = $request->getParsedBody();
        if ($this->checkParams($request, $params)) {
            $numberOfUpdatedUsers = 0;
            $numberOfUsers        = 0;
            $url                  = ArrayUtils::get($params, 'current-url');
            $organizationName     = ArrayUtils::get($params, 'organization-name');

            $uploadedFiles = $request->getUploadedFiles();
            $file          = $uploadedFiles['csv-file'];
            if ($this->isUploadOK($file)) {
                $csv           = file($file->getStream()->getMetadata('uri'));
                $numberOfUsers = count($csv);
                foreach ($csv as $csvLine) {
                    $elements = explode(';', rtrim($csvLine));
                    if (2 === count($elements)) {
                        $user = $this->userDao->getUser($organizationName, trim($elements[0]));
                        if (!is_null($user)) {
                            $user->setDescription($elements[1]);
                            $concernedUser = $this->userDao->getUser($organizationName, $user->getLogin());

                            try {
                                $this->userDao->updateUser($organizationName, $user);
                                $logMessage = "L'utilisateur " . $user->getFirstname() . ' ' . $user->getLastname() . " de l'organisation " . $organizationName . ' a été modifié par ' . $this->user->getFirstname() . ' ' . $this->user->getLastname();
                                ++$numberOfUpdatedUsers;
                            } catch (Exception) {
                                $logMessage = "Une tentative de modification de l'utilisateur " . $user->getFirstname() . ' ' . $user->getLastname() . " de l'organisation " . $organizationName . ' par ' . $this->user->getFirstname() . ' ' . $this->user->getLastname() . ' a échouée';
                            }

                            $this->registerLog(Action::UPDATEMASSIVEUSER, $logMessage, $this->user, $organizationName, $concernedUser);
                        }
                    }
                }
            }

            if (0 === $numberOfUpdatedUsers) {
                $this->flash->add('error', 'Une erreur est survenue lors de la modification en masse');
            } elseif ($numberOfUpdatedUsers !== $numberOfUsers) {
                $this->flash->add('warning', "Certains utilisateurs n'ont pas pu &ecirc;tre modifi&eacute;s, " . $numberOfUpdatedUsers . ' utilisateurs ont &eacute;t&eacute; modifi&eacute;s sur un total de ' . $numberOfUsers);
            } elseif ($numberOfUpdatedUsers === $numberOfUsers) {
                $this->flash->add('success', 'Tous les utilisateurs ont bien &eacute;t&eacute; modifi&eacute;s');
            }

            return $response->withHeader('Location', $url)->withStatus(302);
        }

        return $response;
    }

    /**
     * Selected delete.
     *
     * @param ServerRequestInterface $request  The request
     * @param ResponseInterface      $response The response
     *
     * @return ResponseInterface The response
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     */
    public function selectedDelete(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        $params = $request->getParsedBody();
        if ($this->checkParams($request, $params)) {
            $numberOfDeletedUsers = 0;
            $url                  = ArrayUtils::get($params, 'current-url');
            $organizationName     = ArrayUtils::get($params, 'organization-name');
            $deleteConfirmation   = ArrayUtils::get($params, 'action-confirmation');
            $logins               = ArrayUtils::get($params, 'logins');

            $numberOfUsers = count($logins);

            $disableMailboxInstantly = false;
            $mailboxesToDisable      = [];

            if (empty($deleteConfirmation) || 0 !== strcmp(strtolower((string) $deleteConfirmation), 'oui')) {
                $this->flash->add('warning', 'Il semblerait que vous ayez mal saisi la confirmation de suppression, ou vous ne confirmez pas celle-ci');
            } else {
                foreach ($logins as $login) {
                    if (
                        !empty($login)
                        && !is_null($this->userDao->getUser($organizationName, $login))
                        && $this->userDao->deleteUser($organizationName, $login, $disableMailboxInstantly)
                    ) {
                        $mailboxesToDisable[] = $login;
                        $concernedUser        = new User(null, null, $login);
                        $logMessage           = "L'utilisateur " . $login . " de l'organisation " . $organizationName . ' a été supprimé par ' . $this->user->getFirstname() . ' ' . $this->user->getLastname();
                        $this->registerLog(Action::DELETEMASSIVEUSER, $logMessage, $this->user, $organizationName, $concernedUser);

                        ++$numberOfDeletedUsers;
                    }
                }

                if ([] !== $mailboxesToDisable) {
                    $this->userDao->deactivateMailboxes($organizationName, $mailboxesToDisable);
                }

                if (0 === $numberOfDeletedUsers) {
                    $this->flash->add('error', 'Une erreur est survenue lors de la suppression en masse');
                } elseif ($numberOfDeletedUsers !== $numberOfUsers) {
                    $this->organizationDao->deleteOrganizationsCache();
                    $this->flash->add('warning', "Certains utilisateurs n'ont pas pu &ecirc;tre supprim&eacute;s, " . $numberOfDeletedUsers . ' utilisateurs ont &eacute;t&eacute; supprim&eacute;s sur un total de ' . $numberOfUsers);
                } elseif ($numberOfDeletedUsers === $numberOfUsers) {
                    $this->organizationDao->deleteOrganizationsCache();
                    $this->flash->add('success', 'Tous les utilisateurs ont bien &eacute;t&eacute; supprim&eacute;s');
                }
            }

            return $response->withHeader('Location', $url)->withStatus(302);
        }

        return $response;
    }

    /**
     * Selected deactivate.
     *
     * @param ServerRequestInterface $request  The request
     * @param ResponseInterface      $response The response
     *
     * @return ResponseInterface The response
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     */
    public function selectedDeactivate(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        $params = $request->getParsedBody();
        if ($this->checkParams($request, $params)) {
            $numberOfDeactivatedUsers = 0;
            $url                      = ArrayUtils::get($params, 'current-url');
            $organizationName         = ArrayUtils::get($params, 'organization-name');

            $disableMailbox         = ArrayUtils::exists($params, 'disable-selectedusers-mailbox');
            $deactivateConfirmation = ArrayUtils::get($params, 'action-confirmation');
            $logins                 = ArrayUtils::get($params, 'logins');

            $mailboxesToDisable = [];
            $numberOfUsers      = count($logins);

            if (empty($deactivateConfirmation) || 0 !== strcmp(strtolower((string) $deactivateConfirmation), 'oui')) {
                $this->flash->add('warning', 'Il semblerait que vous ayez mal saisi la confirmation de suppression, ou vous ne confirmez pas celle-ci');
            } else {
                foreach ($logins as $login) {
                    if (
                        !empty($login)
                        && !is_null($this->userDao->getUser($organizationName, $login))
                        && $this->userDao->deactivateUser($organizationName, $login, false)
                    ) {
                        $concernedUser = new User(null, null, $login);
                        $logMessage    = "L'utilisateur " . $login . " de l'organisation " . $organizationName . ' a été supprimé par ' . $this->user->getFirstname() . ' ' . $this->user->getLastname();
                        $this->registerLog(Action::DEACTIVATEMASSIVEUSER, $logMessage, $this->user, $organizationName, $concernedUser);
                        $mailboxesToDisable[] = $login;
                        ++$numberOfDeactivatedUsers;
                    }
                }

                if ($disableMailbox && [] !== $mailboxesToDisable) {
                    $this->userDao->deactivateMailboxes($organizationName, $mailboxesToDisable);
                }

                if (0 === $numberOfDeactivatedUsers) {
                    $this->flash->add('error', 'Une erreur est survenue lors de la d&eacute;sactivation en masse');
                } elseif ($numberOfDeactivatedUsers !== $numberOfUsers) {
                    $this->organizationDao->deleteOrganizationsCache();
                    $this->flash->add('warning', "Certains utilisateurs n'ont pas pu &ecirc;tre d&eacute;sactiv&eacute;s, " . $numberOfDeactivatedUsers . ' utilisateurs ont &eacute;t&eacute; d&eacute;sactiv&eacute;s sur un total de ' . $numberOfUsers);
                } elseif ($numberOfDeactivatedUsers === $numberOfUsers) {
                    $this->organizationDao->deleteOrganizationsCache();
                    $this->flash->add('success', 'Tous les utilisateurs ont bien &eacute;t&eacute; d&eacute;sactiv&eacute;s');
                }
            }

            return $response->withHeader('Location', $url)->withStatus(302);
        }

        return $response;
    }

    /**
     * Account update.
     *
     * @param ServerRequestInterface $request  The request
     * @param ResponseInterface      $response The response
     *
     * @return ResponseInterface The response
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     */
    public function accountUpdate(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        $params = $request->getParsedBody();
        if ($this->checkParams($request, $params)) {
            $url              = ArrayUtils::get($params, 'current-url');
            $organizationName = ArrayUtils::get($params, 'organization-name');
            $password         = ArrayUtils::get($params, 'user-password');
            $password2        = ArrayUtils::get($params, 'user-password2');
            $firstname        = ucfirst(strtolower((string) ArrayUtils::get($params, 'user-firstname')));
            $lastname         = mb_strtoupper((string) ArrayUtils::get($params, 'user-lastname'), 'UTF-8');
            $email            = strtolower((string) ArrayUtils::get($params, 'user-email'));
            $mobile           = ArrayUtils::get($params, 'tel-mobile');
            $telephoneNumber  = ArrayUtils::get($params, 'phone-number');
            $deleteSignature  = ArrayUtils::get($params, 'signature-delete', false);

            $user = $this->user;
            $user->setFirstname($firstname);
            $user->setLastname($lastname);
            $user->setEmail($email);
            $user->setPassword($password);
            $user->setMobilePhone($mobile);
            $user->setTelephoneNumber($telephoneNumber);

            if (
                !empty($password2)
                && !$this->checkAndUpdateUserPassword($user, $password2, $organizationName)
            ) {
                return $response->withHeader('Location', $url)->withStatus(302);
            }

            try {
                $uploadedFiles = $request->getUploadedFiles();
                $file          = $uploadedFiles['signature-upload'];
                if ($this->isUploadOK($file)) {
                    $this->validateSignatureFile($file);
                    $imageData = file_get_contents($file->getStream()->getMetadata('uri'));
                    $user->setImageSignature($imageData);
                } elseif ($deleteSignature) {
                    $user->setImageSignature('signature-delete');
                }

                if ($this->userDao->updateUser($organizationName, $user)) {
                    $this->container->get(SessionInterface::class)->set('user', \serialize($user));
                    $this->flash->add('success', 'Vos informations ont &eacute;t&eacute; modifi&eacute;es avec succ&egrave;s');
                } else {
                    $this->flash->add('warning', "Vos informations ont &eacute;t&eacute; modifi&eacute;es, cependant la modification n'a pas pu &ecirc;tre effectu&eacute;e sur l'ensemble des serveurs car il est probable que vous n'y soyez pas r&eacute;f&eacute;renc&eacute; sur tous. Si vous rencontrez des difficult&eacute;es, n'h&eacute;sitez pas &agrave; contacter un administrateur Gironde Num&eacute;rique");
                }

                $logMessage = "L'utilisateur " . $user->getFirstname() . ' ' . $user->getLastname() . " de l'organisation " . $organizationName . ' a été modifié par ' . $this->user->getFirstname() . ' ' . $this->user->getLastname();
                $this->registerLog(Action::UPDATEUSER, $logMessage, $this->user, $organizationName, $user);
            } catch (Exception $exception) {
                $this->flash->add('error', $exception->getMessage());
            }

            return $response->withHeader('Location', $url)->withStatus(302);
        }

        return $response;
    }

    /**
     * Load users.
     *
     * @param ServerRequestInterface $request  The request
     * @param ResponseInterface      $response The response
     *
     * @return ResponseInterface The response
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     */
    public function load(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        $params = $request->getParsedBody();
        if ($this->checkParams($request, $params)) {
            $organizationName = ArrayUtils::get($params, 'organization-name');
            $users            = $this->userDao->getUsersByOrganization($organizationName);
            $data             = ['total' => count($users), 'totalNotFiltered' => count($users), 'rows' => $users];
            $response->getBody()->write(json_encode($data));

            return $response->withHeader('Content-Type', 'application/json');
        }

        return $response;
    }

    /**
     * Return UUIDs of organizations associations for which the given user is an authorized administrator.
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function loadOrganizationsAssociationsMembership(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        $params = $request->getParsedBody();
        if (!$this->checkParams($request, $params)) {
            return $response;
        }

        if (Rank::ADMINGN !== $this->user->getRank()) {
            $response->getBody()->write(json_encode(['uuids' => []]));

            return $response->withHeader('Content-Type', 'application/json')->withStatus(403);
        }

        $organizationName = (string) ArrayUtils::get($params, 'organization-name');
        $login            = strtolower(trim((string) ArrayUtils::get($params, 'user-login')));
        $fullyQualified   = $login . '@' . $organizationName;

        $uuids = [];
        foreach ($this->organizationsAssociationDao->getOrganizationsAssociationsByAuthorizedAdmin($fullyQualified) as $association) {
            $uuid = $association->getUuid();
            if ($uuid instanceof UuidInterface) {
                $uuids[] = $uuid->toString();
            }
        }

        $response->getBody()->write(json_encode(['uuids' => $uuids]));

        return $response->withHeader('Content-Type', 'application/json');
    }

    /**
     * Load signature infos.
     *
     * @param ServerRequestInterface $request  The request
     * @param ResponseInterface      $response The response
     *
     * @return ResponseInterface The response
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function loadSignatureInfos(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        $params = $request->getParsedBody();
        if ($this->checkParams($request, $params)) {
            $organizationName = ArrayUtils::get($params, 'organization-name');
            $login            = ArrayUtils::get($params, 'login');

            $user = $this->userDao->getUser($organizationName, $login);

            $data = $this->userDao->getUserSignatureInfos($user);
            $response->getBody()->write(json_encode($data));

            return $response->withHeader('Content-Type', 'application/json');
        }

        return $response;
    }

    /**
     * Deactivate user.
     *
     * @param ServerRequestInterface $request  The request
     * @param ResponseInterface      $response The response
     *
     * @return ResponseInterface The response
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     */
    public function deactivate(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        $params = $request->getParsedBody();
        if ($this->checkParams($request, $params)) {
            $url              = ArrayUtils::get($params, 'current-url');
            $organizationName = ArrayUtils::get($params, 'organization-name');
            $disableMailbox   = ArrayUtils::exists($params, 'disable-user-mailbox');
            $login            = ArrayUtils::get($params, 'user-login');
            $date             = ArrayUtils::get($params, 'date');   // date is in y-m-d format, this is what we want

            try {
                if (isset($date) && '' !== $date) {
                    $result = $this->userDao->deactivateUser($organizationName, $login, $disableMailbox, $date);
                } else {
                    $result = $this->userDao->deactivateUser($organizationName, $login, $disableMailbox);
                }

                if ($result) {
                    $this->organizationDao->deleteOrganizationsCache();
                    $this->flash->add('success', "L'utilisateur a &eacute;t&eacute; d&eacute;sactiv&eacute; ou sa d&eacute;sactivation a bien &eacute;t&eacute; programm&eacute;e");
                    $concernedUser = new User(null, null, $login);
                    $logMessage    = "L'utilisateur " . $login . " de l'organisation " . $organizationName . ' a été desactivé par ' . $this->user->getFirstname() . ' ' . $this->user->getLastname();
                    $this->registerLog(Action::DEACTIVATEUSER, $logMessage, $this->user, $organizationName, $concernedUser);
                } else {
                    $this->flash->add('error', "L'utilisateur n'a pas pu &ecirc;tre d&eacute;sactiv&eacute;");
                }
            } catch (Exception $exception) {
                $this->flash->add('error', $exception->getMessage());
            }

            return $response->withHeader('Location', $url)->withStatus(302);
        }

        return $response;
    }

    /**
     * Reactivate user.
     *
     * @param ServerRequestInterface $request  The request
     * @param ResponseInterface      $response The response
     *
     * @return ResponseInterface The response
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     */
    public function reactivate(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        $params = $request->getParsedBody();
        if ($this->checkParams($request, $params)) {
            $url               = ArrayUtils::get($params, 'current-url');
            $organizationName  = ArrayUtils::get($params, 'organization-name');
            $login             = ArrayUtils::get($params, 'user-login');
            $password          = ArrayUtils::get($params, 'user-password');
            $reactivateMailbox = 0 === strcmp(strtolower((string) ArrayUtils::get($params, 'user-mailbox')), 'on');

            try {
                if ($this->userDao->reactivateUser($organizationName, $login, $password, $reactivateMailbox)) {
                    $this->organizationDao->deleteOrganizationsCache();
                    $this->flash->add('success', "L'utilisateur a bien &eacute;t&eacute; r&eacute;activ&eacute;");
                    $concernedUser = new User(null, null, $login);
                    $logMessage    = "L'utilisateur " . $login . " de l'organisation " . $organizationName . ' a été réactivé par ' . $this->user->getFirstname() . ' ' . $this->user->getLastname();
                    $this->registerLog(Action::REACTIVATEUSER, $logMessage, $this->user, $organizationName, $concernedUser);
                } else {
                    $this->flash->add('error', "L'utilisateur n'a pas pu &ecirc;tre r&eacute;activ&eacute;");
                }
            } catch (Exception $exception) {
                $this->flash->add('error', $exception->getMessage());
            }

            return $response->withHeader('Location', $url)->withStatus(302);
        }

        return $response;
    }

    /**
     * Delete user.
     *
     * @param ServerRequestInterface $request  The request
     * @param ResponseInterface      $response The response
     *
     * @return ResponseInterface The response
     *
     * @author Alexis ZUCHER <a.zucher@girondenumerique.fr>
     */
    public function delete(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        $params = $request->getParsedBody();
        if ($this->checkParams($request, $params)) {
            $url              = ArrayUtils::get($params, 'current-url');
            $organizationName = ArrayUtils::get($params, 'organization-name');
            $login            = ArrayUtils::get($params, 'user-login');

            $disableMailboxInstantly = true;

            try {
                $result = $this->userDao->deleteUser($organizationName, $login, $disableMailboxInstantly);
                if ($result) {
                    $this->organizationDao->deleteOrganizationsCache();

                    $concernedUser = new User(null, null, $login);
                    $logMessage    = "L'utilisateur " . $login . " de l'organisation " . $organizationName . ' a été supprimé par ' . $this->user->getFirstname() . ' ' . $this->user->getLastname();
                    $this->registerLog(Action::DELETEUSER, $logMessage, $this->user, $organizationName, $concernedUser);

                    // TODO revoir la sortie de $this->userDao->deleteUser
                    if (0 === strcmp((string) $result, 'warning')) {
                        $this->flash->add('warning', "L'utilisateur n'a pas pu être supprim&eacute; sur certains serveurs");
                    } else {
                        $this->flash->add('success', "L'utilisateur a &eacute;t&eacute; supprim&eacute; avec succ&egrave;s");
                    }
                } else {
                    $this->flash->add('error', "L'utilisateur n'a pas pu &ecirc;tre supprim&eacute;");
                }
            } catch (Exception $exception) {
                $this->flash->add('error', $exception->getMessage());
            }

            return $response->withHeader('Location', $url)->withStatus(302);
        }

        return $response;
    }

    /**
     * Check if a file has been uploaded without error through a HTML form.
     *
     * @param object $file Uploaded file through a HTML form
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    private function isUploadOK(object $file): bool {
        return $file->getSize() > 0 && UPLOAD_ERR_OK === $file->getError();
    }

    /**
     * Check if a file content is in UTF-8 encoding.
     *
     * @param object $file Uploaded file through a HTML form
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    private function isUtf8File(object $file): bool {
        $fileContent = file_get_contents($file->getStream()->getMetadata('uri'));
        if (!StringUtils::isUtf8($fileContent)) {
            $this->flash->add('error', 'Veuillez uploader un fichier avec un encodage UTF-8.');

            return false;
        }

        return true;
    }

    /**
     * Check if uploaded image signature has valid mime type and its filesize not over 500ko.
     *
     * @throws GaapseException if conditions on mimetype and filesize are not met
     */
    private function validateSignatureFile(UploadedFile $file): void {
        $fileData  = file_get_contents($file->getStream()->getMetadata('uri'));
        $finfo     = new finfo(FILEINFO_MIME_TYPE);
        $mime_type = $finfo->buffer($fileData);

        if (!in_array($mime_type, ['image/jpeg', 'image/png'], true)) {
            throw new GaapseException('Le fichier signature doit être au format jpeg ou png.');
        }

        if ($file->getSize() > self::MAX_UPLOAD_SIZE_IN_BYTES) {
            throw new GaapseException('Le fichier ne doit pas dépasser 500ko.');
        }
    }

    /**
     * Check and update user password for user update operation (code externalization to reduce complexity).
     *
     * @param User   $user             Concerned user
     * @param string $password2        Password confirmation
     * @param string $organizationName User organization
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    private function checkAndUpdateUserPassword(User $user, #[SensitiveParameter] string $password2, string $organizationName): bool {
        if (0 !== strcmp((string) $user->getPassword(), $password2)) {
            $this->flash->add('warning', 'La confirmation du mot de passe ne correspond pas');

            return false;
        }

        if ('' !== $password2 && '0' !== $password2 && !$this->userDao->checkPasswordStrengthLength($password2)) {
            $this->flash->add('warning', $this->getPasswordStrengthErrorMessage());

            return false;
        }

        if ($this->settings->get('env.production') && ('' !== $password2 && '0' !== $password2)) {
            $resultMessages = $this->userDao->updatePasswordInExternalApplications($organizationName, $user->getLogin(), $password2);
            foreach ($resultMessages as $messages) {
                foreach ($messages as $messageItem) {
                    ['status' => $status, 'message' => $message] = $messageItem;
                    $this->flash->add($status, $message);
                }
            }

            $concernedUser = $this->userDao->getUser($organizationName, $user->getLogin());
            $logMessage    = "Le mot de passe de l'utilisateur " . $user->getFirstname() . ' ' . $user->getLastname() . " de l'organisation " . $organizationName . ' a été modifié par ' . $this->user->getFirstname() . ' ' . $this->user->getLastname();
            $this->registerLog(Action::UPDATEPASSWORD, $logMessage, $this->user, $organizationName, $concernedUser);
        }

        return true;
    }

    private function getPasswordStrengthErrorMessage(): string {
        return sprintf(
            "Le mot de passe saisi n'est pas assez robuste (%d caract&egrave;res minimum, avec au moins 3 types parmi : majuscules, minuscules et chiffres)",
            $this->settings->get('password_policy.min_length')
        );
    }

    /**
     * Sync application privileges from the edit form checkboxes (desired state).
     *
     * @param User                      $user             Concerned user as reference
     * @param array<string, mixed>|null $applicationCodes Checked application codes from the form
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    private function setUserApplicationPrivilege(User &$user, ?array $applicationCodes): void {
        $desiredCodes = array_values(array_unique(array_filter(
            array_map(static fn (mixed $code): string => (string) $code, $applicationCodes ?? []),
            static fn (string $code): bool => '' !== $code
        )));

        $hasPartialReplicationIssue = false;
        $applicationsAlreadyGranted = $this->applicationDao->getApplicationsForUser($user->getFullyQualifiedLogin());
        $grantedCodes               = array_map(
            static fn (Application $application): string => $application->getCode(),
            $applicationsAlreadyGranted
        );

        $applicationsToGrant  = array_values(array_diff($desiredCodes, $grantedCodes));
        $applicationsToRevoke = array_values(array_diff($grantedCodes, $desiredCodes));

        foreach ($applicationsToGrant as $applicationCodeToGrant) {
            $isSynced = $this->applicationDao->addUserToApplication($applicationCodeToGrant, $user->getFullyQualifiedLogin());
            if (!$isSynced) {
                $hasPartialReplicationIssue = true;
            }
        }

        foreach ($applicationsToRevoke as $applicationCodeToRevoke) {
            $isSynced = $this->applicationDao->removeUserFromApplication($applicationCodeToRevoke, $user->getFullyQualifiedLogin());
            if (!$isSynced) {
                $hasPartialReplicationIssue = true;
            }
        }

        $user->setDescription([] === $desiredCodes ? '-' : implode('|', $desiredCodes));

        if ($hasPartialReplicationIssue) {
            $this->flash->add('warning', 'Certaines modifications des groupes applicatifs ont &eacute;t&eacute; appliqu&eacute;es partiellement sur les serveurs LDAP. Une incoh&eacute;rence temporaire est possible.');
        }
    }

    /**
     * @return list<string>
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    private function normalizeOrganizationsAssociationsUuids(mixed $raw): array {
        if (null === $raw || '' === $raw) {
            return [];
        }

        if (is_string($raw)) {
            return [$raw];
        }

        if (!is_array($raw)) {
            return [];
        }

        return array_values(array_filter(array_map(static fn (mixed $v): string => strtolower(trim((string) $v)), $raw)));
    }

    /**
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    private function removeFullyQualifiedLoginFromAllOrganizationsAssociations(string $fullyQualifiedLogin): void {
        foreach ($this->organizationsAssociationDao->getOrganizationsAssociationsByAuthorizedAdmin($fullyQualifiedLogin) as $association) {
            $admins = array_values(array_filter(
                $association->getAuthorizedAdministrators(),
                static fn (string $l): bool => 0 !== strcasecmp($l, $fullyQualifiedLogin)
            ));
            $association->setAuthorizedAdministrators($admins);
            $this->organizationsAssociationDao->updateOrganizationsAssociation($association);
        }
    }

    /**
     * Sync Redis authorized administrators for organizations associations when an ADMINGN saves a domain user.
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    private function syncOrganizationsAssociationAdministrators(
        string $organizationName,
        string $shortLogin,
        Rank $rank,
        mixed $requestedAssociationsRaw,
    ): void {
        if (Rank::ADMINGN !== $this->user->getRank()) {
            return;
        }

        $fullyQualified = strtolower($shortLogin) . '@' . $organizationName;

        if (Rank::ADMIN !== $rank) {
            $this->removeFullyQualifiedLoginFromAllOrganizationsAssociations($fullyQualified);

            return;
        }

        $requestedUuids = [];
        foreach ($this->normalizeOrganizationsAssociationsUuids($requestedAssociationsRaw) as $uuid) {
            if ($this->organizationsAssociationDao->getOrganizationsAssociationByUuid($uuid) instanceof OrganizationsAssociation) {
                $requestedUuids[] = $uuid;
            }
        }

        $requestedUuids = array_values(array_unique($requestedUuids));

        $currentUuids = [];
        foreach ($this->organizationsAssociationDao->getOrganizationsAssociationsByAuthorizedAdmin($fullyQualified) as $association) {
            $uuid = $association->getUuid();
            if ($uuid instanceof UuidInterface) {
                $currentUuids[] = $uuid->toString();
            }
        }

        $currentUuids = array_values(array_unique($currentUuids));

        $toRemove = array_diff($currentUuids, $requestedUuids);
        $toAdd    = array_diff($requestedUuids, $currentUuids);

        foreach ($toRemove as $uuid) {
            $association = $this->organizationsAssociationDao->getOrganizationsAssociationByUuid($uuid);
            if (!$association instanceof OrganizationsAssociation) {
                continue;
            }

            $admins = array_values(array_filter(
                $association->getAuthorizedAdministrators(),
                static fn (string $l): bool => 0 !== strcasecmp($l, $fullyQualified)
            ));
            $association->setAuthorizedAdministrators($admins);
            $this->organizationsAssociationDao->updateOrganizationsAssociation($association);
        }

        foreach ($toAdd as $uuid) {
            $association = $this->organizationsAssociationDao->getOrganizationsAssociationByUuid($uuid);
            if (!$association instanceof OrganizationsAssociation) {
                continue;
            }

            $admins       = $association->getAuthorizedAdministrators();
            $alreadyThere = array_any($admins, fn (string $adminLogin): bool => 0 === strcasecmp($adminLogin, $fullyQualified));

            if (!$alreadyThere) {
                $admins[] = $fullyQualified;
                $association->setAuthorizedAdministrators($admins);
                $this->organizationsAssociationDao->updateOrganizationsAssociation($association);
            }
        }
    }
}
