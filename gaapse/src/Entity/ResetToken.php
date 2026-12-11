<?php

declare(strict_types=1);

namespace Gaapse\Entity;

use InvalidArgumentException;

/**
 * Objet représentant un token de réinitialisation de mot de passe.
 *
 * @author William BLANC DIT JOLICOEUR <w.blanc-dit-jolicoeur@girondenumerique.fr>
 */
final class ResetToken {
    /**
     * Short login (ex: login).
     */
    private string $shortLogin;

    /**
     * Organization name (ex: domain.tld).
     */
    private string $organizationName;

    /**
     * Constructor.
     *
     * @param string $fullyQualifiedLogin Fully qualified login (ex: login@domain.tld)
     * @param string $token               Secure token
     * @param int    $createdAt           Creation timestamp
     * @param string $channel             Selected channel (email|sms)
     * @param string $target              Target (email or phone number)
     */
    public function __construct(private readonly string $fullyQualifiedLogin, private readonly string $token, private readonly int $createdAt, private readonly string $channel, private readonly string $target) {
        [$this->shortLogin, $this->organizationName] = explode('@', $this->fullyQualifiedLogin) + [null, null];
        if (!$this->shortLogin || !$this->organizationName) {
            throw new InvalidArgumentException('Invalid fully qualified login format.');
        }
    }

    /**
     * Get fully qualified login.
     */
    public function getFullyQualifiedLogin(): string {
        return $this->fullyQualifiedLogin;
    }

    /**
     * Get secure token.
     */
    public function getToken(): string {
        return $this->token;
    }

    /**
     * Get creation timestamp.
     */
    public function getCreatedAt(): int {
        return $this->createdAt;
    }

    /**
     * Get selected channel.
     */
    public function getChannel(): string {
        return $this->channel;
    }

    /**
     * Get target (email or phone number).
     */
    public function getTarget(): string {
        return $this->target;
    }

    /**
     * Get short login (ex: login).
     */
    public function getShortLogin(): string {
        return $this->shortLogin;
    }

    /**
     * Get organization name (ex: domain.tld).
     */
    public function getOrganizationName(): string {
        return $this->organizationName;
    }

    /**
     * Convert the reset token to an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array {
        return [
            'fullyQualifiedLogin' => $this->fullyQualifiedLogin,
            'token'               => $this->token,
            'createdAt'           => $this->createdAt,
            'channel'             => $this->channel,
            'target'              => $this->target,
        ];
    }

    /**
     * Create a reset token from an array.
     *
     * @param array<string, mixed> $data The array to create the reset token from
     */
    public static function fromArray(array $data): static {
        return new self(
            $data['fullyQualifiedLogin'],
            $data['token'],
            $data['createdAt'],
            $data['channel'],
            $data['target'] ?? null
        );
    }
}
