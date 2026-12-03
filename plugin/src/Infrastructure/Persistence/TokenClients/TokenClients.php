<?php

/**
 * Joup License Issuer
 *
 * Own individual API-client records without a new database table.
 *
 * File: TokenClients.php
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */
declare(strict_types=1);

namespace JOUP\LicenseIssuer\Infrastructure\Persistence\TokenClients;

use JOUP\LicenseIssuer\Infrastructure\Persistence\TokenClients\Wp\WpTokenClients;

/**
 * Separate per-client records make revocation independent of other clients and refresh operations.
 */
abstract class TokenClients {

    /**
     * @return self Platform-selected token storage.
     */
    public static function create(): self {
        return match (defined('JOUP_LICENSE_ISSUER_PLATFORM') ? JOUP_LICENSE_ISSUER_PLATFORM : null) {
            'wp' => new WpTokenClients(),
            default => throw new \RuntimeException('Unsupported API token storage platform.'),
        };
    }

    /**
     * @param array<string,mixed> $client New identity, scope and hashed refresh credential.
     * @return void Insert once; do not replace or revive an existing identity.
     */
    abstract public function add(array $client): void;

    /**
     * @param string $id Validated opaque client identity.
     * @return array<string,mixed>|null Stored identity or null after revocation.
     */
    abstract public function get(string $id): ?array;

    /**
     * @return list<array<string,mixed>> Current records for administrator management.
     */
    abstract public function listClients(): array;

    /**
     * @param string $id Validated opaque client identity.
     * @return void Delete this client's record; future access and refresh checks fail.
     */
    abstract public function revoke(string $id): void;
}
