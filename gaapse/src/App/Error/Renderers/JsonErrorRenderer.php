<?php

declare(strict_types=1);

namespace Gaapse\App\Error\Renderers;

use Fig\Http\Message\StatusCodeInterface;
use Gaapse\App\Helper;
use Gaapse\Entity\ApiResponse;
use Override;
use Psr\Log\LoggerInterface;
use Slim\Error\Renderers\JsonErrorRenderer as SlimJsonErrorRenderer;
use Throwable;

/**
 * JsonErrorRenderer to render JSON errors.
 *
 * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
class JsonErrorRenderer extends SlimJsonErrorRenderer {
    public function __construct(protected LoggerInterface $logger) {
    }

    #[Override]
    public function __invoke(Throwable $exception, bool $displayErrorDetails): string {
        $this->logRequestUri();

        if (!Helper::isApiRequest()) {
            return parent::__invoke($exception, $displayErrorDetails);
        }

        $code = $exception->getCode();
        if ($code < StatusCodeInterface::STATUS_CONTINUE || $code > 599) {
            $code = StatusCodeInterface::STATUS_INTERNAL_SERVER_ERROR;
        }

        $apiResponse = new ApiResponse($code, $exception->getMessage(), false);
        $apiResponse->setTime(intval(round(microtime(true) * 1000 - ($_SERVER['REQUEST_TIME_FLOAT'] * 1000), 0)));

        return (string) json_encode($apiResponse, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private function logRequestUri(): void {
        $currentRequest = Helper::getCurrentRequest();
        $this->logger->error('The previous error was triggered on the following Uri: {route}', [
            'route' => $currentRequest->getUri()->getPath(),
        ]);
    }
}
