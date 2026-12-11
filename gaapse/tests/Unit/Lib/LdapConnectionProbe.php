<?php

declare(strict_types=1);

namespace Tests\Unit\Lib;

use Gaapse\Dto\LdapReplicationResult;
use Gaapse\Lib\LdapConnection;
use SensitiveParameter;

/**
 * Exposes protected LDAP helpers and skips the real bind.
 */
final class LdapConnectionProbe extends LdapConnection {
    public function openLdap(string $server, string $login, #[SensitiveParameter] string $password): bool {
        return false;
    }

    public function exposedLdapUri(string $server): string {
        return $this->buildLdapUri($server);
    }

    public function writeToAll(callable $writeOperation): LdapReplicationResult {
        return $this->writeToAllLdapServers($writeOperation);
    }

    public function summarize(string $operation, LdapReplicationResult $results): bool {
        return $this->summarizeReplicationResult($operation, $results);
    }

    /**
     * @return array<int|string, mixed>
     */
    public function searchWithoutConnection(string $base, string $filter): array {
        return $this->search($base, $filter);
    }
}
