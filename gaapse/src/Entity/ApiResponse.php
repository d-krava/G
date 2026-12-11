<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2025 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Entity;

use JsonSerializable;
use OpenApi\Attributes as OA;
use Stringable;

/**
 * Class ApiResponse.
 *
 * @package Gaapse\Entity
 *
 * @author  Xavier MADIOT <x.madiot@girondenumerique.fr>
 */
#[OA\Schema(title: 'Réponse API', description: "Spécifications du modèle de réponse de l'API Gaapse.", required: ['code', 'message', 'success'])]
class ApiResponse implements Stringable, JsonSerializable {
    /**
     * ApiResponse execution time.
     */
    #[OA\Property(property: 'time', title: "Temps d'exécution", description: "Temps d'exécution de la requête en millisecondes", type: 'integer', format: 'int32', example: 42)]
    private int $time;

    /**
     * Fields construtor.
     *
     * @param int                      $code    ApiResponse code (HTTP status code)
     * @param string                   $message User ApiResponse message
     * @param bool                     $success (optional) ApiResponse success flag, true by default
     * @param string|array<mixed>|null $results (optional) ApiResponse results content as stringified JSON array, null by default
     */
    public function __construct(
        #[OA\Property(property: 'code', title: 'Code', description: 'Code statut HTTP', type: 'integer', format: 'int32', example: 200)]
        private int $code,
        #[OA\Property(property: 'message', title: 'Message', description: 'Message litéral de la réponse', type: 'string', example: 'Opération réussie.')]
        private string $message,
        #[OA\Property(property: 'success', title: 'Succès', description: 'Indicateur de succès de la réponse', type: 'boolean', example: true)]
        private ?bool $success = true,
        #[OA\Property(property: 'results', title: 'Résultats', description: "Résultat de la réponse (objet, tableau, chaîne ou null selon l'endpoint)", example: ['name' => 'exemple.fr', 'siret' => '12345678901234'], nullable: true)]
        private string|array|null $results = null
    ) {
    }

    /**
     * Get the ApiResponse code.
     */
    public function getCode(): int {
        return $this->code;
    }

    /**
     * Set the ApiResponse code.
     *
     * @param int $code ApiResponse code
     */
    public function setCode(int $code): self {
        $this->code = $code;

        return $this;
    }

    /**
     * Get the ApiResponse message.
     */
    public function getMessage(): string {
        return $this->message;
    }

    /**
     * Set the ApiResponse message.
     *
     * @param string $message ApiResponse message
     */
    public function setMessage(string $message): self {
        $this->message = $message;

        return $this;
    }

    /**
     * Get the ApiResponse success flag.
     */
    public function getSuccess(): bool {
        return $this->success;
    }

    /**
     * Set the ApiResponse success flag.
     *
     * @param bool $success ApiResponse success flag
     */
    public function setSuccess(bool $success): self {
        $this->success = $success;

        return $this;
    }

    /**
     * Get the ApiResponse results as JSON array.
     *
     * @return string|array<mixed>|null ApiResponse results content as stringified JSON array
     */
    public function getResults(): string|array|null {
        return $this->results;
    }

    /**
     * Set the ApiResponse results as JSON array.
     *
     * @param string|array<mixed>|null $results ApiResponse JSON array
     */
    public function setResults(string|array|null $results): self {
        $this->results = $results;

        return $this;
    }

    /**
     * Get the ApiReponse execution time.
     */
    public function getTime(): int {
        return $this->time;
    }

    /**
     * Set the ApiReponse execution time.
     */
    public function setTime(int $time): self {
        $this->time = $time;

        return $this;
    }

    /**
     * Override to string function.
     */
    public function __toString(): string {
        return $this->code . ' - ' . $this->message;
    }

    /**
     * JSON serialization.
     *
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array {
        return get_object_vars($this);
    }
}
