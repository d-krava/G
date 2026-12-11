<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Controller\Action;

use Exception;
use Gaapse\Entity\Enum\Rank;
use Gaapse\Entity\Exception\GaapseException;
use Gaapse\Entity\User;
use Gaapse\Lib\UserDAO;
use Gaapse\Service\UserService;
use Gaapse\Utils\ArrayUtils;
use Jumbojett\OpenIDConnectClient;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * AuthenticationController class to manage authentication and logout.
 *
 * @package Gaapse\Controller\Action
 *
 * @author  Alexis ZUCHER <a.zucher@girondenumerique.fr>
 */
final class AuthenticationActionController extends ActionController {
    private const int REFRESH_IN_SECONDS_BEFORE_EXPIRATION = 60;

    private readonly OpenIDConnectClient $oidc;

    private readonly UserDAO $userDao;

    private readonly UserService $userService;

    /**
     * Constructor.
     *
     * @param ContainerInterface $container The container
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function __construct(ContainerInterface $container) {
        parent::__construct($container);
        $this->userDao     = $container->get(UserDAO::class);
        $this->oidc        = $container->get(OpenIDConnectClient::class);
        $this->userService = $container->get(UserService::class);
    }

    /**
     * Perform legacy login with credentials and redirect accordingly.
     *
     * @param ServerRequestInterface $request  The request
     * @param ResponseInterface      $response The response
     *
     * @return ResponseInterface The response
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function login(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        $params = $request->getParsedBody();
        if ($this->checkParams($request, $params)) {
            $login        = strtolower((string) ArrayUtils::get($params, 'login'));
            $password     = ArrayUtils::get($params, 'password');
            $organization = $this->getDomain($login, ArrayUtils::get($params, 'organization'));
            $url          = ArrayUtils::get($params, 'current-url');

            if ('' !== $login && '0' !== $login && !empty($password)) {
                $user = $this->userDao->authenticateUser($organization, $login, $password);
                if (!is_null($user)) {
                    $this->session->regenerateId();
                    $this->session->set('user', \serialize($user));
                    $url = $this->getLoginRedirectionPath($user, $organization);
                } else {
                    $this->flash->add('error', 'Identifiant ou mot de passe erron&eacute;');
                }
            } else {
                $this->flash->add('warning', 'Veuillez saisir votre identifiant et votre mot de passe');
            }

            return $response->withHeader('Location', $url)->withStatus(302);
        }

        return $response;
    }

    /**
     * Handle OIDC login callback and redirect user.
     *
     * @param ServerRequestInterface $request  The request
     * @param ResponseInterface      $response The response
     *
     * @return ResponseInterface The response
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function openIdConnect(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        $this->doOIDCAuth();

        $url = $this->getLoginRedirectionPath($this->user, $this->user->getOrganizationName());

        return $response->withHeader('Location', $url)->withStatus(302);
    }

    /**
     * Check silent SSO status from iframe and reload parent frame if logged.
     *
     * @param ServerRequestInterface $request  The request
     * @param ResponseInterface      $response The response
     *
     * @return ResponseInterface The response
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function checkSso(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        try {
            $this->doOIDCAuth();
            // if we are here, user is SSO logged, and instanciated, we can reload "parent" frame
            $response->getBody()->write('<html><body><script>window.parent.location.reload();</script></body></html>');
        } catch (Exception $exception) {
            $this->logBackgroundSsoFailure('check', $exception);
        }

        return $response;
    }

    /**
     * Refresh SSO session in background and schedule next refresh.
     *
     * @param ServerRequestInterface $request  The request
     * @param ResponseInterface      $response The response
     *
     * @return ResponseInterface The response
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function refreshSso(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        $iframeContent = '';
        // Keep a retry delay even when token inspection fails before $refreshIn is computed.
        $refreshIn = self::REFRESH_IN_SECONDS_BEFORE_EXPIRATION;

        try {
            $tokenExpiration = $this->session->get('exp');

            $serverParams = $request->getServerParams();
            $expiresIn    = $tokenExpiration - $serverParams['REQUEST_TIME'];

            $refreshIn = max($expiresIn - 20, 5);

            if ($expiresIn < self::REFRESH_IN_SECONDS_BEFORE_EXPIRATION) {
                $this->doOIDCAuth();
                $refreshIn = 240;
            }

            if ($this->settings->get('env.debug')) {
                $iframeContent = "<script>console.log('Next Background SSO refresh in " . $refreshIn . " seconds');</script></body>";
            }

            $response->getBody()->write('<html><body>' . $iframeContent . '</body></html>');
        } catch (Exception $exception) {
            $this->logBackgroundSsoFailure('refresh', $exception);
        }

        $refreshHeaderValue = sprintf('%s;url=%s', $refreshIn, $request->getUri()->withQuery('')->__toString());

        return $response->withHeader('Refresh', $refreshHeaderValue);
    }

    /**
     * Destroy session and trigger OIDC sign-out when applicable.
     *
     * @param ServerRequestInterface $request  The request
     * @param ResponseInterface      $response The response
     *
     * @return ResponseInterface The response
     *
     * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     */
    public function logout(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        $this->session->destroy();
        $this->session->start();
        $this->session->regenerateId();

        $redirectAfterLogout = $request->getQueryParams()['redirectAfterLogout'] ?? '/';
        // we must check if user has idToken, because, he might be connected with legacy connection, without token, no need to sso signout
        if ($this->settings->get('oidc.connexion_enabled') && $this->user instanceof User && $this->user->getIdToken()) {
            $this->oidc->signOut($this->user->getIdToken(), $this->buildPostLogoutRedirectUri($request, $redirectAfterLogout));
        }

        return $response->withStatus(302)->withHeader('Location', $redirectAfterLogout);
    }

    /**
     * Keep the IdP error text in the log. It must not reach the iframe document:
     * the query parameter is reflected into the exception message.
     */
    private function logBackgroundSsoFailure(string $operation, Exception $exception): void {
        $this->logger->warning('OIDC background {operation} failed.', [
            'operation' => $operation,
            'exception' => $exception,
        ]);
    }

    /**
     * Build the OIDC post-logout redirect URI from the proxy-aware request URI.
     */
    private function buildPostLogoutRedirectUri(ServerRequestInterface $request, string $path): string {
        return $request->getUri()->withPath($path)->withPort(null)->__toString();
    }

    /**
     * Do Open Id Connect authentication.
     *
     * @author  William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
     *
     * @throws GaapseException
     */
    private function doOIDCAuth(): void {
        $this->oidc->authenticate();
        $userInfos = (array) $this->oidc->requestUserInfo();
        /* Array destructuring  [] is shortend for list() */
        /*
         * Ajout du phone_number vide par défaut dans la structure de donnée de $userInfos
         * car même si le scope "phone" est configuré par défaut dans le client openidc, si la valeur est nulle
         *  (jamais settée) dans le ldap, la clée 'phone_number' n'est pas remontée dans userInfos et ça créer un
         *  Warning: Undefined array key "phone_number".
         */
        [
            'given_name'        => $firstname,
            'family_name'       => $lastname,
            'email'             => $email,
            'clientRank'        => $rank,
            'clientAccess'      => $access,
            'clientIdentifier'  => $clientIdentifier,
            'clientAccountType' => $clientAccountType,
            'organization_name' => $organizationName,
            'phone_number'      => $mobile,
        ] = $userInfos + ['phone_number' => '', 'clientAccess' => '', 'organization_name' => ''];

        $data = $this->oidc->introspectToken($this->oidc->getAccessToken());
        if (isset($data->exp)) {
            $this->session->set('exp', $data->exp);
        }

        $idToken      = $this->oidc->getIdToken();
        $accessToken  = $this->oidc->getAccessToken();
        $refreshToken = $this->oidc->getRefreshToken();

        // Check if clientIdentifier is an email
        if (!filter_var($clientIdentifier, FILTER_VALIDATE_EMAIL)) {
            throw new GaapseException("L'identifiant de connexion n'est pas une adresse email valide : " . $clientIdentifier);
        }

        if (!empty($organizationName)) {
            $organization = $organizationName;
        } else {
            // Extract the domain from the clientIdentifier
            [$shortLogin, $organization] = explode('@', (string) $clientIdentifier);
            if ('' === $organization || '0' === $organization) {
                throw new GaapseException("Aucune organisation trouvée pour l'identifiant de connexion : " . $clientIdentifier);
            }
        }

        if (empty($email)) {
            $email = $clientIdentifier;
        }

        [$shortLogin] = explode('@', (string) $clientIdentifier);
        $user         = new User($firstname, $lastname, $shortLogin, $email);
        $user->setOrganizationName($organization);
        $user->setMobilePhone($mobile);
        $user->setIdToken($idToken);
        $user->setAccessToken($accessToken);
        $user->setRefreshToken($refreshToken);

        // Set user Level
        $this->userService->setUserRank($user, (string) $rank);

        $this->userDao->setUserAccountType($user, $clientAccountType);

        // Set User Application specific
        if (null !== $access) {
            $user->setDescription($access);
        } else {
            $user->setDescription('-');
        }

        $this->setUserSession($user);
    }

    /**
     * Get domain for authentication from login as email, girondenumerique.fr by default.
     *
     * @param string $login        Email login as reference
     * @param string $organization Organization domain from login HTML form
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    private function getDomain(string &$login, ?string $organization): string {
        if (str_contains($login, '@')) {
            $emailArray   = explode('@', $login);
            $login        = $emailArray[0];
            $organization = in_array($organization, [null, '', '0'], true) ? $emailArray[1] : $organization;
        } elseif (in_array($organization, [null, '', '0'], true)) {
            $organization = 'girondenumerique.fr';
        }

        return $organization;
    }

    /**
     * Get redirection path in login action from user rank and organization.
     *
     * @param User   $user         Authenticated user
     * @param string $organization Organization domain name
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    private function getLoginRedirectionPath(User $user, ?string $organization): ?string {
        $url = null;
        if (
            !in_array($organization, [null, '', '0'], true)
            && Rank::ADMIN === $user->getRank()
        ) {
            $url = '/administration/' . $organization;
        } elseif (Rank::ADMINGN === $user->getRank()) {
            $url = '/administration';
        } else {
            $url = '/compte';
        }

        $redirectAfterLogin = $this->session->get('redirectAfterLogin');
        if (!empty($redirectAfterLogin)) {
            $this->session->delete('redirectAfterLogin');
            $url = $redirectAfterLogin;
        }

        return $url;
    }

    /**
     * Set user in session, if user does not exist in application database, save its information with a auto-generated password salt.
     *
     * @param User $user Authenticated user
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    private function setUserSession(User $user): void {
        $this->session->regenerateId();
        $this->session->set('user', \serialize($user));

        $this->user = $user;
    }
}
