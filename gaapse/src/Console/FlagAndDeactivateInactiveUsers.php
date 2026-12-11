<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Console;

use DateTimeImmutable;
use Gaapse\App\Settings\SettingsInterface;
use Gaapse\Entity\Activity;
use Gaapse\Entity\Enum\ActivityStatus;
use Gaapse\Entity\User;
use Gaapse\Lib\OrganizationDAO;
use Gaapse\Lib\UserDAO;
use Gaapse\Service\MulticanalService;
use Gaapse\Service\UserActivityService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Flag and deactivate inactive users command to flag inactive users then deactivate them after send them a warning message.
 *
 * @package Gaapse\Console
 *
 * @author  Xavier MADIOT <x.madiot@girondenumerique.fr>
 */
#[AsCommand(
    name: 'FlagAndDeactivateInactiveUser',
    description: 'Flag and deactivate users who have been inactive for a long time. Sends a warning and then deactivate the account if no return',
    help: 'Script command : FlagAndDeactivateInactiveUser [-d|--domain DOMAIN] [-f|--flagOnly 0|1]',
)]
final class FlagAndDeactivateInactiveUsers extends Command {
    private const string MONTH = ' mois';

    private const string INACTIVITY_WARNING_EMAIL_MESSAGE_OBJECT = 'Avertissement d’inactivité de votre compte utilisateur';

    private const string INACTIVITY_WARNING_EMAIL_MESSAGE_TEMPLATE = <<<'EOT'
        <p>Bonjour,<br /><br />
        Nous constatons que votre compte utilisateur {user} n’a fait l’objet d’aucune connexion depuis {inactivityTime} mois.<br /><br />
        Conformément à notre politique de gestion des accès, nous vous informons que votre compte sera <b>désactivé automatiquement dans un délai de {noticePeriod} jours</b> à compter de l’envoi du présent message, sauf connexion de votre part d’ici là.<br /><br />
        Nous vous invitons donc à vous connecter à une application de la plateforme de service de {serviceProvider} dans les plus brefs délais afin de conserver l’accès à vos services.<br /><br />
        En cas d’absence prolongée (maladie, congé longue durée, disponibilité, mutation, ou toute autre situation particulière), votre compte pourra être <b>réactivé sur demande auprès d’un administrateur</b>.<br /><br />
        Cordialement,<br />
        L’équipe {serviceProvider}</p>
        EOT;

    private readonly int $noticePeriod;

    private readonly int $inactivityShortTime;

    private readonly int $inactivityLongTime;

    private readonly string $emailAddress;

    public function __construct(
        private readonly OrganizationDAO $organizationDao,
        private readonly UserDAO $userDao,
        private readonly SettingsInterface $settings,
        private readonly UserActivityService $userActivityService,
    ) {
        parent::__construct();
        setlocale(LC_ALL, 'fr_FR.UTF-8');
        $this->noticePeriod        = $this->settings->get('inactivity.notice_period');
        $this->inactivityShortTime = $this->settings->get('inactivity.short_time');
        $this->inactivityLongTime  = $this->settings->get('inactivity.long_time');
        $this->emailAddress        = $this->settings->get('inactivity.email_address');
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option(description: 'Domain name as xxxxxx.yy', shortcut: 'd')]
        ?string $domain = null,
        #[Option(description: 'To only flag user 1, else 0', shortcut: 'f')]
        string $flagOnlyOption = '0',
    ): int {
        $io->title('Exécution du script flag and deactivate inactive user');

        $flagOnly = '1' === $flagOnlyOption;
        if (null !== $domain && '' !== $domain) {
            $this->processUserActivityForOrganization($io, $domain, $flagOnly);
        } else {
            $organizations = $this->organizationDao->getOrganizations();
            if (!empty($organizations['rows'])) {
                foreach ($organizations['rows'] as $organization) {
                    $this->processUserActivityForOrganization($io, $organization->getName(), $flagOnly);
                }
            } else {
                $io->warning('Aucun domaine retourné depuis le serveur Open LDAP');
            }
        }

        return Command::SUCCESS;
    }

    /**
     * Evaluate and save user activity status for a specific organization.
     *
     * @param SymfonyStyle $io               Output style
     * @param string       $organizationName Organization (domain) name
     * @param bool         $flagOnly         Flag only, true to flag and deactivate, false by default
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    private function processUserActivityForOrganization(SymfonyStyle $io, string $organizationName, bool $flagOnly = false): void {
        $io->section('Désactivation des utilisateurs inactifs du domaine ' . $organizationName);

        $users = $this->userDao->getUsersByOrganization($organizationName);
        if ([] !== $users) {
            $adminOrganizations = $this->settings->get('rank.admin_organizations');
            foreach ($users as $user) {
                // Skip admin organizations
                if (count($adminOrganizations) > 0 && in_array($user->getOrganizationName(), $adminOrganizations)) {
                    continue;
                }

                // Skip users who have never connected
                if (true === $user->isDeactivated()) {
                    continue;
                }

                $status = $this->getActivityStatus($user, $io);
                $user->setActivity(new Activity($status));

                $this->noticeAndDeactivateUser($user, $status, $flagOnly, $io);
            }
        } else {
            $io->warning('Aucun utilisateur enregistré sur le domaine ' . $organizationName);
        }
    }

    /**
     * Notice and deactivate user if the user has been inactive for a long time.
     *
     * @param User           $user     The user to notice and deactivate
     * @param ActivityStatus $status   The activity status of the user
     * @param bool           $flagOnly Flag only, true to flag and deactivate
     * @param SymfonyStyle   $io       The output style
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    private function noticeAndDeactivateUser(User $user, ActivityStatus $status, bool $flagOnly, SymfonyStyle $io): void {
        // If the user has been flagged, check if the notice period has been reached
        if ($user->getActivity() instanceof Activity && $user->getActivity()->getWarningDate() instanceof DateTimeImmutable) {
            $now         = new DateTimeImmutable();
            $warningDate = $user->getActivity()->getWarningDate();
            $interval    = $warningDate->diff($now)->days;
            if ($interval <= $this->noticePeriod && $warningDate < $now) {
                $io->note("L'utilisateur " . $user->getLogin() . ' est en période de préavis avant désactivation (avertissement envoyé le ' . $warningDate->format('Y-m-d') . ')');
            } else {
                $this->userDao->deactivateUser($user->getOrganizationName(), $user->getLogin(), true);
            }
        }
        // If the user has not been flagged, flag and send an inactivity warning email
        else {
            $this->userDao->saveActivity($user, $flagOnly);
            if (ActivityStatus::LONG_INACTIVITY === $status) {
                $this->sendInactivityWarningEmail($user);
            }
        }
    }

    /**
     * Get activity status for a user.
     *
     * @param User         $user The user to get the activity status for
     * @param SymfonyStyle $io   The output style
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     *
     * @return ActivityStatus The activity status
     */
    private function getActivityStatus(User $user, SymfonyStyle $io): ActivityStatus {
        $status = $this->userActivityService->resolveStatus(
            $user->getLastConnection(),
            $this->inactivityShortTime,
            $this->inactivityLongTime,
        );
        $user->setActivity(new Activity($status));

        $userMessage   = "L'utilisateur " . $user->getFirstname() . ' ' . $user->getLastname() . ' (' . $user->getLogin() . ') ';
        $statusMessage = match ($status) {
            ActivityStatus::NEVER_CONNECTED  => $userMessage . "ne s'est jamais connecté.",
            ActivityStatus::LONG_INACTIVITY  => $userMessage . "ne s'est pas connecté depuis " . $this->inactivityLongTime . self::MONTH,
            ActivityStatus::SHORT_INACTIVITY => $userMessage . "ne s'est pas connecté depuis " . $this->inactivityShortTime . self::MONTH,
            default                          => $userMessage . "s'est connecté depuis moins de " . $this->inactivityLongTime . self::MONTH,
        };
        match ($status) {
            ActivityStatus::ACTIVE           => $io->info($statusMessage),
            ActivityStatus::NEVER_CONNECTED  => $io->caution($statusMessage),
            ActivityStatus::SHORT_INACTIVITY => $io->warning($statusMessage),
            ActivityStatus::LONG_INACTIVITY  => $io->error($statusMessage),
        };

        return $status;
    }

    /**
     * Send an inactivity warning email to the user.
     *
     * @param User $user The user to send the email to
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     *
     * @return bool True if the email was sent successfully, false otherwise
     */
    private function sendInactivityWarningEmail(User $user): bool {
        $message = str_replace('{user}', $user->__toString(), self::INACTIVITY_WARNING_EMAIL_MESSAGE_TEMPLATE);
        $message = str_replace('{inactivityTime}', (string) $this->inactivityLongTime, $message);
        $message = str_replace('{noticePeriod}', (string) $this->noticePeriod, $message);
        $message = str_replace('{serviceProvider}', OPENAPI_PROVIDER, $message);

        return MulticanalService::sendEmail(
            OPENAPI_PROVIDER . ' - ' . self::INACTIVITY_WARNING_EMAIL_MESSAGE_OBJECT,
            $message,
            [$user->getEmail()],
            $this->emailAddress
        );
    }
}
