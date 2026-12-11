<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Service;

use Exception;
use Gaapse\App\Helper;
use Gaapse\App\Logger\LoggerFactory;
use Gaapse\App\Settings\SettingsInterface;
use Gaapse\Entity\Exception\GaapseException;
use Gaapse\Entity\ResetToken;
use Gaapse\Entity\User;
use Gaapse\Lib\ResetTokenDAO;
use Gaapse\Lib\UserDAO;
use Gaapse\Utils\UrlMinifierUtils;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use SensitiveParameter;
use Slim\Interfaces\RouteParserInterface;

/**
 * Service for managing password reset operations.
 *
 * This service handles the complete password reset flow including:
 * - User discovery and channel detection (email/SMS)
 * - Token generation and validation
 * - Rate limiting
 * - Sending reset links via email or SMS
 * - Password validation and update
 *
 * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
class ResetPasswordService {
    private const string RESET_PASSWORD_EMAIL_OBJECT = 'Réinitialisation de mot de passe';

    private const string RESET_PASSWORD_EMAIL_MESSAGE_TEMPLATE = <<<'EOT'
        <p>Bonjour,<br /><br />
        Nous avons reçu une demande de réinitialisation du mot de passe pour votre compte.</p>
        <p>Si vous êtes à l'origine de cette demande, cliquez sur le lien ci-dessous
        <em>(valide pendant {validityDuration})</em> pour définir un nouveau mot de passe :</p>
        <p><a href="{resetLink}">{resetLink}</a></p>
        <p>Si vous n'avez pas demandé cette réinitialisation, vous pouvez ignorer ce message.
        Votre mot de passe restera inchangé.</p>
        <p><em>L'équipe Gironde Numérique</em></p>
        EOT;

    private const string RESET_PASSWORD_SMS_MESSAGE_TEMPLATE = <<<'EOT'
        Vous avez demandé la réinitialisation de votre mot de passe ?
        {resetLink}
        Gironde Numérique
        EOT;

    private const int ONE_HOUR_IN_SECONDS = 3600;

    private readonly int $maxRequestsPerHour;

    private readonly int $rateLimitTtl;

    private readonly int $tokenTtl;

    private readonly LoggerInterface $logger;

    public function __construct(
        private readonly ResetTokenDAO $tokenDAO,
        private readonly UserDAO $userDAO,
        private readonly SettingsInterface $settings,
        private readonly RouteParserInterface $routeParser,
        LoggerFactory $loggerFactory,
    ) {
        $this->logger             = $loggerFactory->createLogger('gaapse.reset_password');
        $this->maxRequestsPerHour = $this->settings->get('reset_password.max_requests_per_hour');
        $this->rateLimitTtl       = $this->settings->get('reset_password.rate_limit_ttl');
        $this->tokenTtl           = $this->settings->get('reset_password.token_ttl');
    }

    /**
     * Finds a user by their fully qualified login (login@domain.tld).
     *
     * @param string $fullyQualifiedLogin The fully qualified login in the format login@domain.tld
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return User|null The user if found, null otherwise
     */
    public function findUser(string $fullyQualifiedLogin): ?User {
        [$userLogin, $organizationName] = explode('@', $fullyQualifiedLogin);

        // Store current error level and suppress warnings for LDAP search,
        // because it can throw warnings if the user is not found
        $currentErrorLevel = error_reporting();
        error_reporting(E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR | E_USER_ERROR);

        try {
            $user = $this->userDAO->getUser($organizationName, $userLogin);
        } finally {
            // Restore original error level
            error_reporting($currentErrorLevel);
        }

        return $user;
    }

    /**
     * Discovers available communication channels for a user.
     *
     * This method checks which channels (email, SMS) are available for the user
     * based on their profile information and organization settings.
     *
     * @param User $user The user for whom to discover channels
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return array<string, string> Associative array with channel as key and target as value
     */
    public function discoverUserChannels(User $user): array {
        $channels = [];

        // Add email if available
        if (!in_array($user->getEmail(), ['', '0'], true)) {
            $channels['email'] = $user->getEmail();
        }

        // Add SMS if available
        if (!in_array($user->getMobilePhone(), [null, '', '0'], true)) {
            $channels['sms'] = $user->getMobilePhone();
        }

        return $channels;
    }

    /**
     * Checks rate limiting for a user.
     *
     * Verifies if the user has exceeded the maximum number of password reset requests
     * allowed per hour.
     *
     * @param string $fullyQualifiedLogin The fully qualified login of the user
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return bool True if the rate limit has been exceeded, false otherwise
     */
    public function checkRateLimit(string $fullyQualifiedLogin): bool {
        $count = $this->tokenDAO->getRequestCount($fullyQualifiedLogin);

        return $count >= $this->maxRequestsPerHour;
    }

    /**
     * Increments the password reset request counter for a user.
     *
     * This method increments the rate limit counter and sets/updates the TTL
     * for the rate limit tracking.
     *
     * @param string $fullyQualifiedLogin The fully qualified login of the user
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function incrementRateLimit(string $fullyQualifiedLogin): void {
        $this->tokenDAO->incrementRequestCount($fullyQualifiedLogin, $this->rateLimitTtl);
    }

    /**
     * Generates a password reset token and stores it.
     *
     * Creates a new reset token for the specified user and channel, stores it
     * with the configured TTL, and returns the token object.
     *
     * @param string $fullyQualifiedLogin The fully qualified login of the user
     * @param string $channel             The communication channel (email or sms)
     * @param string $target              The target address (email address or phone number)
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return ResetToken The generated reset token
     */
    public function generateAndStoreToken(
        string $fullyQualifiedLogin,
        string $channel,
        string $target,
    ): ResetToken {
        $token     = $this->generateToken();
        $createdAt = time();

        $resetToken = new ResetToken($fullyQualifiedLogin, $token, $createdAt, $channel, $target);
        $this->tokenDAO->setToken($resetToken, $this->tokenTtl);

        return $resetToken;
    }

    /**
     * Retrieves a password reset token.
     *
     * @param string $token The token string to retrieve
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return ResetToken|null The reset token if found and valid, null otherwise
     */
    public function getToken(#[SensitiveParameter] string $token): ?ResetToken {
        return $this->tokenDAO->getToken($token);
    }

    /**
     * Deletes a password reset token.
     *
     * Removes the token from storage, typically called after a successful
     * password reset to prevent token reuse.
     *
     * @param string $token The token string to delete
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function deleteToken(#[SensitiveParameter] string $token): void {
        $this->tokenDAO->deleteToken($token);
    }

    /**
     * Generates a secure token for password reset.
     *
     * Creates a cryptographically secure random token using 32 random bytes
     * converted to hexadecimal format (64 characters).
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return string A secure hexadecimal token string
     */
    public function generateToken(): string {
        return bin2hex(random_bytes(32));
    }

    /**
     * Generates a token, stores it, and sends it via the specified channel.
     *
     * This method performs the complete flow of generating a reset token,
     * storing it, incrementing rate limits, and sending the reset link
     * via the requested communication channel.
     *
     * @param User   $user    The user requesting the password reset
     * @param string $channel The communication channel to use (email or sms)
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return bool True if the token was successfully generated and sent, false otherwise
     */
    public function generateTokenAndSend(User $user, string $channel): bool {
        $fullyQualifiedLogin = $user->getFullyQualifiedLogin();

        // Discover available channels for the user
        $channels = $this->discoverUserChannels($user);

        // Check that the requested channel is available
        if (empty($channels[$channel])) {
            error_log('[RESET] Channel ' . $channel . ' not available for ' . $fullyQualifiedLogin);

            return false;
        }

        $target = $channels[$channel];

        // Generate and store the token
        error_log('[RESET] Generating token for ' . $fullyQualifiedLogin . ' via ' . $channel . ' at ' . date('c'));
        $resetToken = $this->generateAndStoreToken(
            $fullyQualifiedLogin,
            $channel,
            $target
        );

        // Increment the rate limit only when we're actually going to send the token
        $this->incrementRateLimit($fullyQualifiedLogin);

        // Send the reset link via the specified channel
        return $this->sendResetLink($resetToken);
    }

    /**
     * Validates a token and retrieves the associated user.
     *
     * Verifies that the token exists and is valid, then retrieves and returns
     * both the token object and the associated user.
     *
     * @param string $token The token string to validate
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return array{token: ResetToken, user: User}|null An array containing the token and user if valid, null otherwise
     */
    public function validateTokenAndGetUser(#[SensitiveParameter] string $token): ?array {
        $resetToken = $this->getToken($token);
        if (!$resetToken instanceof ResetToken) {
            return null;
        }

        $user = $this->findUser($resetToken->getFullyQualifiedLogin());
        if (!$user instanceof User) {
            return null;
        }

        return [
            'token' => $resetToken,
            'user'  => $user,
        ];
    }

    /**
     * Validates password reset data.
     *
     * Performs comprehensive validation of the password reset request including:
     * - Token validity and expiration
     * - Password confirmation match
     * - Password strength requirements
     *
     * @param string|null $token           The reset token
     * @param string      $password        The new password
     * @param string      $passwordConfirm The password confirmation
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return array{valid: bool, error?: string, tokenData?: array{token: ResetToken, user: User}} Validation result with optional error message and token data
     */
    public function validateResetData(#[SensitiveParameter] ?string $token, #[SensitiveParameter] string $password, #[SensitiveParameter] string $passwordConfirm): array {
        if (!$token) {
            return [
                'valid' => false,
                'error' => 'Lien de réinitialisation invalide ou expiré.',
            ];
        }

        // Validate the token and retrieve the user
        $tokenData = $this->validateTokenAndGetUser($token);
        if (!$tokenData) {
            return [
                'valid' => false,
                'error' => 'Lien de réinitialisation invalide ou expiré.',
            ];
        }

        // Validate password identity and its confirmation
        if ($password !== $passwordConfirm) {
            return [
                'valid'     => false,
                'error'     => 'Les mots de passe ne correspondent pas.',
                'tokenData' => $tokenData,
            ];
        }

        // Validate password strength
        if (!$this->userDAO->checkPasswordStrengthLength($password)) {
            return [
                'valid'     => false,
                'error'     => sprintf(
                    "Le mot de passe saisi n'est pas assez robuste (%d caract&egrave;res minimum, avec au moins 3 types parmi : majuscules, minuscules et chiffres)",
                    $this->settings->get('password_policy.min_length')
                ),
                'tokenData' => $tokenData,
            ];
        }

        return [
            'valid'     => true,
            'tokenData' => $tokenData,
        ];
    }

    /**
     * Processes the password reset.
     *
     * Updates the user's password, deletes the used token, and logs the action.
     * This method performs the final step of the password reset flow.
     *
     * @param array{token: ResetToken, user: User} $tokenData The validated token data containing token and user
     * @param string                               $password  The new password to set
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return array{success: bool, logMessage?: string, error?: string} Result of the password reset operation
     */
    public function processPasswordReset(array $tokenData, #[SensitiveParameter] string $password): array {
        $resetToken = $tokenData['token'];
        $user       = $tokenData['user'];

        // Update the user's password
        $user->setPassword($password);

        try {
            $updateSuccess = $this->userDAO->updateUser($resetToken->getOrganizationName(), $user);

            if (!$updateSuccess) {
                return [
                    'success' => false,
                    'error'   => 'La mise à jour du mot de passe a partiellement échoué. Veuillez réessayer.',
                ];
            }
        } catch (GaapseException $gaapseException) {
            error_log('[RESET] Error updating password for ' . $user->getFullyQualifiedLogin() . ': ' . $gaapseException->getMessage());

            return [
                'success' => false,
                'error'   => 'Une erreur est survenue lors de la mise à jour du mot de passe. Veuillez réessayer.',
            ];
        }

        // Log the reset action
        $organizationName = $user->getOrganizationName();
        $logMessage       = 'Réinitialisation de mot de passe effectuée pour ' . $user->getFirstname() . ' ' . $user->getLastname() . " dans l'organisation " . $organizationName;

        // Delete the token
        $this->deleteToken($resetToken->getToken());

        return [
            'success'    => true,
            'logMessage' => $logMessage,
        ];
    }

    /**
     * Log a message.
     *
     * @param string               $level   The level of the message
     * @param string               $message The message to log
     * @param array<string, mixed> $context The context of the message
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function log(string $level, string $message, array $context = []): void {
        $context = $this->processRequestForLogContext($context);

        $this->logger->log($level, $message . ' |', ['context' => $context]);
    }

    /**
     * Formats the token validity duration in a human-readable French format.
     *
     * Converts the token TTL (time to live) in seconds to a readable format
     * such as "30 minutes", "1 heure et 30 minutes", or "2 heures".
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return string Formatted duration (e.g., "30 minutes", "1 heure et 30 minutes", "2 heures")
     */
    public function getFormattedTokenValidity(): string {
        $ttlSeconds = $this->tokenTtl;

        if ($ttlSeconds < self::ONE_HOUR_IN_SECONDS) {
            // Less than an hour: display in minutes
            $minutes = round($ttlSeconds / 60);

            return $minutes . ' minute' . ($minutes > 1 ? 's' : '');
        }

        // One hour or more: display in hours and minutes
        $hours            = intval($ttlSeconds / 3600);
        $remainingSeconds = $ttlSeconds % 3600;
        $minutes          = intval(round($remainingSeconds / 60));

        if (0 === $minutes) {
            // Exactly whole hours
            return $hours . ' heure' . ($hours > 1 ? 's' : '');
        }

        // Heures et minutes
        return $hours . ' heure' . ($hours > 1 ? 's' : '') . ' et ' . $minutes . ' minute' . ($minutes > 1 ? 's' : '');
    }

    /**
     * Sends the reset link via the specified channel.
     *
     * Routes the reset link sending to the appropriate method based on
     * the channel type (email or SMS).
     *
     * @param ResetToken $resetToken The reset token containing channel and target information
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return bool True if the reset link was successfully sent, false otherwise
     */
    private function sendResetLink(ResetToken $resetToken): bool {
        // Retrieve the target and channel from the token
        $target = $resetToken->getTarget();

        $channel = $resetToken->getChannel();
        if (!in_array($channel, ['sms', 'email'], true)) {
            return false;
        }

        if ('' === $target || '0' === $target) {
            return false;
        }

        try {
            if ('sms' === $channel) {
                return $this->sendResetLinkBySMS($resetToken);
            }

            return $this->sendResetLinkByEmail($resetToken);
        } catch (Exception $exception) {
            error_log('[RESET] Error sending via ' . $channel . ' for ' . $resetToken->getFullyQualifiedLogin() . ': ' . $exception->getMessage());

            return false;
        }
    }

    /**
     * Sends the reset link via SMS.
     *
     * Generates the reset link, shortens it using URL minification,
     * and sends it via SMS to the user's mobile phone.
     *
     * @param ResetToken $resetToken The reset token containing SMS target information
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return bool True if the SMS was successfully sent, false otherwise
     */
    private function sendResetLinkBySMS(ResetToken $resetToken): bool {
        $resetLink     = $this->getResetLink($resetToken);
        $shortenedLink = UrlMinifierUtils::getReducedUrl($resetLink);
        $message       = str_replace('{resetLink}', $shortenedLink, self::RESET_PASSWORD_SMS_MESSAGE_TEMPLATE);

        return MulticanalService::sendSMS($message, $resetToken->getTarget());
    }

    /**
     * Sends the reset link via email.
     *
     * Generates the reset link, formats the email message with the link
     * and validity duration, and sends it to the user's email address.
     *
     * @param ResetToken $resetToken The reset token containing email target information
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return bool True if the email was successfully sent, false otherwise
     */
    private function sendResetLinkByEmail(ResetToken $resetToken): bool {
        $resetLink = $this->getResetLink($resetToken);
        $message   = str_replace('{resetLink}', $resetLink, self::RESET_PASSWORD_EMAIL_MESSAGE_TEMPLATE);
        $message   = str_replace('{validityDuration}', $this->getFormattedTokenValidity(), $message);

        return MulticanalService::sendEmail(
            self::RESET_PASSWORD_EMAIL_OBJECT,
            $message,
            [$resetToken->getTarget()],
            'noreply@girondenumerique.fr'
        );
    }

    /**
     * Generates the password reset link.
     *
     * This method takes a password reset token and generates a complete URL
     * for the password reset form page, forcing HTTPS and removing the default
     * port (80 or 443).
     *
     * @param ResetToken $resetToken The password reset token
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return string The complete URL for the password reset form page
     */
    private function getResetLink(ResetToken $resetToken): string {
        $uri = Helper::getCurrentRequest()->getUri();
        $uri = $uri->withPort(null); // Remove the default port (80 or 443)
        $uri = $uri->withScheme('https'); // Force HTTPS

        return $this->routeParser->fullUrlFor($uri, 'reset_password_form', ['token' => $resetToken->getToken()]);
    }

    /**
     * Processes request data for log context.
     *
     * Extracts URI path and client IP from the request. Client IP comes from
     * RKA\Middleware\IpAddress (`ip_address` attribute) when the middleware ran;
     * falls back to REMOTE_ADDR for CLI or tests without the middleware stack.
     *
     * @param array<string, mixed> $context The context array that may contain a 'request' key
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @return array<string, mixed> The processed context with request data formatted for logging
     */
    private function processRequestForLogContext(array $context): array {
        if (!isset($context['request']) || !$context['request'] instanceof ServerRequestInterface) {
            return $context;
        }

        $request = $context['request'];
        $ip      = $request->getAttribute('ip_address');

        if (!is_string($ip) || '' === $ip) {
            $ip = $request->getServerParams()['REMOTE_ADDR'] ?? null;
        }

        $context['request'] = [
            'uri' => $request->getUri()->getPath(),
            'ip'  => is_string($ip) ? $ip : null,
        ];

        return $context;
    }
}
