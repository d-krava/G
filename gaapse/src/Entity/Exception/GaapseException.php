<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Entity\Exception;

use Exception;
use Fig\Http\Message\StatusCodeInterface;
use Stringable;
use Throwable;

/**
 * Class GAAPSE Exception to avoid throwing generic exceptionException.
 *
 * @package Gaapse\Entity\Exception
 *
 * @author  Xavier MADIOT <x.madiot@girondenumerique.fr>
 */
class GaapseException extends Exception implements Stringable {
    public function __construct(string $message, ?int $code = StatusCodeInterface::STATUS_INTERNAL_SERVER_ERROR, ?Throwable $previous = null) {
        parent::__construct($message, $code ?? StatusCodeInterface::STATUS_INTERNAL_SERVER_ERROR, $previous);
    }

    public function __toString(): string {
        return self::class . sprintf(': [%s]: %s%s', $this->code, $this->message, PHP_EOL);
    }
}
