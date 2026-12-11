<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Console;

use Gaapse\App\Settings\SettingsInterface;
use Gaapse\Utils\APIUtils;
use Monolog\Logger;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use SensitiveParameter;
use stdClass;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Update password command to propagate the password change to applications with their own user base.
 *
 * @package Gaapse\Console
 *
 * @author  Xavier MADIOT <x.madiot@girondenumerique.fr>
 */
final class UpdatePassword extends Command {
    public const string CHANGE_USER_START_SECTION = 'Change user ';

    protected Logger $logger;

    private ?SymfonyStyle $io = null;

    private readonly SettingsInterface $settings;

    /**
     * $errors.
     *
     * @var array<string, array<int, string>>
     */
    private array $errors = [];

    /**
     * $messages.
     *
     * @var array<string, array<int, array<string, string>>>
     */
    private array $messages = [];

    private readonly string $scriptDir;

    /** @var array<int, string> */
    private readonly array $synologyServers;

    /**
     * Constructor.
     *
     * @param ContainerInterface $container The container
     * @param string|null        $name      The script name
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    public function __construct(ContainerInterface $container, ?string $name = null) {
        parent::__construct($name);
        $this->settings        = $container->get(SettingsInterface::class);
        $this->logger          = $container->get(LoggerInterface::class);
        $this->scriptDir       = $this->settings->get('app.script_dir');
        $this->synologyServers = $this->settings->get('synology_servers');

        setlocale(LC_ALL, 'fr_FR.UTF-8');
    }

    /**
     * Configure command.
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    protected function configure(): void {
        parent::configure();
        $this->setName('UpdatePassword')
            ->setDescription('Update user password in applications or systems with their own user base')
            ->setHelp('Script command : UpdatePassword [-d --domain] [-l --login] [-p --password] [-v --verbose]')
            ->addOption('domain', 'd', InputOption::VALUE_REQUIRED, 'Domain name as xxxxxx.yy')
            ->addOption('login', 'l', InputOption::VALUE_REQUIRED, 'User login')
            ->addOption('password', 'p', InputOption::VALUE_REQUIRED, 'User new password')
        ;
    }

    /**
     * Update password execute command.
     *
     * @param InputInterface  $input  The input
     * @param OutputInterface $output The output
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     *
     * @return int The error code, 0 on success
     */
    protected function execute(InputInterface $input, OutputInterface $output): int {
        $this->io = new SymfonyStyle($input, $output);
        $this->io->title('Exécution du script update password');

        $domain   = $input->getOption('domain');
        $login    = $input->getOption('login');
        $password = $input->getOption('password');

        if (!$domain || !$login || !$password) {
            $this->io->error('Vous devez absolument spécifier chacune les options --domain (-d), --login (-l) et --password (-p).');
            $this->logger->error('UpdatePassword Command :  Vous devez absolument spécifier chacune les options --domain (-d), --login (-l) et --password (-p).');

            return Command::FAILURE;
        }

        $this->logger->info('START UpdatePassword Command for External Apps for user ' . $login . '@' . $domain);

        $numberOfSuccess  = 0;
        $numberOfAttempts = 0;
        // Only for girondenumerique.fr users.
        if (0 === strcmp((string) $domain, 'girondenumerique.fr')) {
            if ($this->isSynologyConfigured()) {
                ++$numberOfAttempts;
                if (Command::SUCCESS === $this->updatePasswordSynology($domain, $login, $password)) {
                    ++$numberOfSuccess;
                }
            } else {
                $this->skipUnconfiguredApplication('Synology', 'SYNOLOGY_SERVERS');
            }
        }

        if ($this->isParapheurConfigured()) {
            ++$numberOfAttempts;
            if (Command::SUCCESS === $this->updatePasswordParapheur($domain, $login, $password)) {
                ++$numberOfSuccess;
            }
        } else {
            $this->skipUnconfiguredApplication('Parapheur', 'PARAPHEUR_URL');
        }

        if ($this->isPastellConfigured()) {
            ++$numberOfAttempts;
            if (Command::SUCCESS === $this->updatePasswordPastell($domain, $login, $password)) {
                ++$numberOfSuccess;
            }
        } else {
            $this->skipUnconfiguredApplication('Pastell', 'PASTELL_API_URL');
        }

        foreach ($this->errors as $app => $errors) {
            foreach ($errors as $error) {
                $this->io->write(sprintf('UpdatePasswordError#%s|%s', $app, $error), true);
            }
        }

        foreach ($this->messages as $app => $messagesList) {
            foreach ($messagesList as $messageItem) {
                ['status' => $status, 'message' => $message] = $messageItem;
                $this->io->write(sprintf('UpdatePasswordMessage#%s|%s|%s', $app, $status, $message), true);
            }
        }

        $this->logger->info('END UpdatePassword Command for External Apps with ' . $numberOfSuccess . ' success');
        if (0 === $numberOfAttempts || $numberOfSuccess > 0) {
            return Command::SUCCESS;
        }

        return Command::FAILURE;
    }

    /**
     * Update user password in Parapheur application.
     *
     * @param string $domain   User domain
     * @param string $login    User login
     * @param string $password User new password
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     *
     * @return int The error code, 0 on success
     */
    private function updatePasswordParapheur(string $domain, string $login, #[SensitiveParameter] string $password): int {
        $this->logger->debug(__METHOD__);
        if (!$this->isParapheurConfigured()) {
            $this->skipUnconfiguredApplication('Parapheur', 'PARAPHEUR_URL');

            return Command::SUCCESS;
        }

        $this->io->section(self::CHANGE_USER_START_SECTION . $login . ' password in Parapheur');

        $parapheurUrl                   = $this->settings->get('parapheur.url');
        $parapheurAdminAuthentification = $this->settings->get('parapheur.admin_authentification');

        $getTicket = APIUtils::callUrl($parapheurUrl . '/alfresco/wcs/parapheur/api/login', null, 'POST', null, $parapheurAdminAuthentification, true);
        if (!$getTicket instanceof stdClass || empty($getTicket->data->ticket)) {
            // log that we cannot obtain a token with the parapheur admin credentials
            $this->errors['parapheur'][] = "Impossible d'obtenir un token avec le login / mot de passe sur l'api parapheur";

            return Command::FAILURE;
        }

        $ticket = $getTicket->data->ticket;

        $getUser = APIUtils::callUrl($parapheurUrl . '/alfresco/wcs/api/people?ticket=' . $ticket . '&filter=' . $login . '@' . $domain);
        if (!empty($getUser->people[0]->userName)) {
            // User found
            $changePassword = APIUtils::callUrl($parapheurUrl . '/alfresco/wcs/api/person/changepassword/' . $login . '@' . $domain . '?ticket=' . $ticket, null, 'POST', null, '{"newpw":"' . $password . '"}', true);
            if ($changePassword->success) {
                // password changed
                $this->messages['parapheur'][] = [
                    'status'  => 'success',
                    'message' => 'Mot de passe changé avec succès sur le parapheur',
                ];

                return Command::SUCCESS;
            }

            // password change failure
            $this->messages['parapheur'][] = [
                'status'  => 'error',
                'message' => 'Une erreur est survenue lors du changement de mot de passe sur le parapheur',
            ];
            $this->logger->error('[Parapheur] ChangePassword Error for user ' . $login . '@' . $domain);

            return Command::FAILURE;
        }

        // user not found
        return Command::FAILURE;
    }

    /**
     * Update user password in Pastell application.
     *
     * @param string $login    User login
     * @param string $password User new password
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     *
     * @return int The error code, 0 on success
     */
    private function updatePasswordPastell(string $domain, string $login, #[SensitiveParameter] string $password): int {
        $this->logger->debug(__METHOD__);
        if (!$this->isPastellConfigured()) {
            $this->skipUnconfiguredApplication('Pastell', 'PASTELL_API_URL');

            return Command::SUCCESS;
        }

        $this->io->section(self::CHANGE_USER_START_SECTION . $login . ' password in Pastell');

        $pastellApiUrl   = $this->settings->get('pastell.api_url');
        $pastellUsername = $this->settings->get('pastell.username');
        $pastellPassword = $this->settings->get('pastell.password');

        $getUserInfos = APIUtils::callUrl($pastellApiUrl . '/utilisateur?login=' . $login . '@' . $domain, $pastellUsername . ':' . $pastellPassword);

        if (!empty($getUserInfos->status) && 'error' === $getUserInfos->status) {
            $this->errors['pastell'][] = property_exists($getUserInfos, 'error-message') ? $getUserInfos->{'error-message'} : 'Impossible de récuperer les infos utilisateur sur pastell';
            $this->logger->error('[Pastell] Impossible de récuperer les infos utilisateur ' . $login . '@' . $domain);

            return Command::FAILURE;
        }

        if (is_array($getUserInfos)) {
            if ([] === $getUserInfos) {
                // user account does not exist
                return Command::FAILURE;
            }

            $id             = $getUserInfos[0]->id_u;
            $changePassword = APIUtils::callUrl($pastellApiUrl . '/utilisateur/' . $id, $pastellUsername . ':' . $pastellPassword, 'PATCH', null, 'password=' . $password);
            if (!empty($changePassword->result) && 'ok' === $changePassword->result) {
                $this->messages['pastell'][] = [
                    'status'  => 'success',
                    'message' => 'Mot de passe changé avec succès sur pastell',
                ];

                return Command::SUCCESS;
            }

            $this->messages['pastell'][] = [
                'status'  => 'error',
                'message' => 'Une erreur est survenue lors du changement de mot de passe sur pastell',
            ];
            $this->logger->error('[Pastell] ChangePassword Error for user ' . $login . '@' . $domain);
        }

        return Command::FAILURE;
    }

    /**
     * Update user password in Synology GN NAS server.
     *
     * @param string $domain   User domain
     * @param string $login    User login
     * @param string $password User new password
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     *
     * @return int The error code, 0 on success
     */
    private function updatePasswordSynology(string $domain, string $login, #[SensitiveParameter] string $password): int {
        $this->logger->debug(__METHOD__);
        if (!$this->isSynologyConfigured()) {
            $this->skipUnconfiguredApplication('Synology', 'SYNOLOGY_SERVERS');

            return Command::SUCCESS;
        }

        $this->io->section(self::CHANGE_USER_START_SECTION . $login . ' password in Synology GN NAS server');

        $result    = null;
        $nbServers = count($this->synologyServers);
        $errors    = 0;
        foreach ($this->synologyServers as $server) {
            exec($this->scriptDir . '/altchgpass_syno -d ' . $domain . ' -l ' . $login . ' -p "' . $password . '" -s ' . $server, $result);
            if (str_contains(end($result), 'ERR')) {
                $this->messages['synology'][] = [
                    'status'  => 'error',
                    'message' => 'Une erreur est survenue lors du changement de mot de passe sur le NAS ' . $server,
                ];
                ++$errors;
                $this->logger->error('[NAS] updatePasswordSynology Error on NAS ' . $server . ' for user ' . $login . '@' . $domain);
                // return Command::FAILURE;
            }
        }

        if ($nbServers && $errors) {
            return Command::INVALID;
        }

        return Command::SUCCESS;
    }

    /**
     * Check if Synology NAS servers are configured.
     */
    private function isSynologyConfigured(): bool {
        return [] !== $this->synologyServers;
    }

    /**
     * Check if Parapheur is configured.
     */
    private function isParapheurConfigured(): bool {
        return '' !== (string) $this->settings->get('parapheur.url');
    }

    /**
     * Check if Pastell is configured.
     */
    private function isPastellConfigured(): bool {
        return '' !== (string) $this->settings->get('pastell.api_url');
    }

    /**
     * Log and display that an unconfigured application is skipped.
     *
     * @param string $application Application display name
     * @param string $settingName Environment variable name used as skip signal
     */
    private function skipUnconfiguredApplication(string $application, string $settingName): void {
        $this->logger->info(sprintf('[%s] %s is not configured, skipping password update', $application, $settingName));
        $this->io?->note(sprintf("%s n'est pas configuré, mise à jour du mot de passe ignorée.", $application));
    }
}
