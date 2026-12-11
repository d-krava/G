<?php

declare(strict_types=1);

namespace Gaapse\App\Error\Renderers;

use Gaapse\App\Helper;
use Gaapse\App\Settings\SettingsInterface;
use Gaapse\Entity\Exception\GaapseException;
use Override;
use Psr\Log\LoggerInterface;
use Slim\Error\Renderers\HtmlErrorRenderer as SlimHtmlErrorRenderer;
use Slim\Views\Twig;
use Throwable;

/**
 * HtmlErrorRenderer to render HTML errors.
 *
 * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
class HtmlErrorRenderer extends SlimHtmlErrorRenderer {
    /** @var array<int, string> */
    protected array $errorMessages = [
        400 => 'La syntaxe de la requ&ecirc;te est mal formul&eacute;e ou est impossible &agrave; satisfaire.',
        401 => "Vous n'&ecirc;tes pas autoris&eacute; &agrave; acc&eacute;der &agrave; cette page.",
        403 => "Vous n'&ecirc;tes pas autoris&eacute; &agrave; effectuer cette op&eacute;ration.",
        404 => "La page demand&eacute;e n'a pas &eacute;t&eacute; trouv&eacute;e car elle a peut-&ecirc;tre &eacute;t&eacute; d&eacute;plac&eacute;e, ou elle n'existe plus.",
        405 => "La m&eacute;thode utilis&eacute;e pour cette requ&ecirc;te n'est pas support&eacute;e par la ressource cibl&eacute;e.",
        500 => "Erreur interne, le serveur a rencontr&eacute; une condition inattendue qui l'a emp&ecirc;ch&eacute; de satisfaire la demande.",
        504 => 'La passerelle met trop de temps &agrave; r&eacute;pondre.',
    ];

    public function __construct(protected Twig $twig, protected SettingsInterface $settings, protected LoggerInterface $logger) {
    }

    #[Override]
    public function __invoke(Throwable $exception, bool $displayErrorDetails): string {
        $this->logRequestUri();
        $code             = $exception->getCode();
        [$code, $message] = match (true) {
            isset($this->errorMessages[$code]) => [$code, $this->errorMessages[$code]],
            default                            => [500, "Erreur interne, le serveur a rencontr&eacute; une condition inattendue qui l'a emp&ecirc;ch&eacute; de satisfaire la demande."],
        };

        $stacktrace = $exception->getTraceAsString();

        if ($exception instanceof GaapseException || $displayErrorDetails) {
            $message .= '<br /><br /><i>' . $exception->getMessage() . '</i>';
        } elseif ($this->isApplicationSuppliedMessage($exception->getMessage())) {
            $message = htmlspecialchars($exception->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }

        return $this->twig->fetch('error.html.twig', [
            'currentUrl'            => Helper::getCurrentRequest()->getUri()->getPath(),
            'title'                 => 'Erreur ' . $code,
            'errorCode'             => $code,
            'errorMessage'          => $message,
            'errorExceptionMessage' => $exception->getMessage(),
            'errorStacktrace'       => $stacktrace,
            'gitlabEnabled'         => $this->isGitlabEnabled(),
        ]);
    }

    /**
     * Check if GitLab is enabled.
     *
     * @return bool true if GitLab is enabled, false otherwise
     */
    private function isGitlabEnabled(): bool {
        return !empty($this->settings->get('gitlab.api_url'))
            && !empty($this->settings->get('gitlab.project_id'))
            && !empty($this->settings->get('gitlab.token'));
    }

    /**
     * Slim's default English messages stay behind the generic French text.
     * A message written by the application replaces that text.
     */
    private function isApplicationSuppliedMessage(string $message): bool {
        $slimDefaults = [
            'Bad request.',
            'Unauthorized.',
            'Forbidden.',
            'Not found.',
            'Method not allowed.',
            'Not acceptable.',
            'Conflict.',
            'Gone.',
            'Internal server error.',
        ];

        return '' !== $message && !in_array($message, $slimDefaults, true);
    }

    private function logRequestUri(): void {
        $currentRequest = Helper::getCurrentRequest();
        $this->logger->error('The previous error was triggered on the following Uri: {route}', [
            'route' => $currentRequest->getUri()->getPath(),
        ]);
    }
}
