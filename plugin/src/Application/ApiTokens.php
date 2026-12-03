<?php

/**
 * Joup License Issuer
 *
 * Issue scoped short-lived access tokens and verify longer-lived refresh credentials.
 *
 * File: ApiTokens.php
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */
declare(strict_types=1);

namespace JOUP\LicenseIssuer\Application;

use JOUP\LicenseIssuer\Infrastructure\Persistence\TokenClients\TokenClients;
use JOUP\LicenseIssuer\Infrastructure\Authentication\Wp\WpApiTokens;

/**
 * Access tokens are signed, not stored. Refresh credentials are stored only as hashes and never rewritten on renewal.
 */
class ApiTokens {
    public const ACCESS_SECONDS = 900;
    public const REFRESH_SECONDS = 7776000;
    private static ?self $current = null;

    /**
     * @param TokenClients $clients Individual client records.
     * @param string $secret Server-only HMAC key, independent of database token hashes.
     * @param \Closure|null $clock Integer UTC timestamp source for isolated expiry tests.
     */
    public function __construct(private readonly TokenClients $clients, private readonly string $secret, private readonly ?\Closure $clock = null) {
        if (strlen($secret) < 32) {
            throw new \InvalidArgumentException('API token signing requires a server secret of at least 32 bytes.');
        }
    }

    /**
     * @return self Platform-selected request-local token service.
     */
    public static function create(): self {
        return self::$current ??= match (defined('JOUP_LICENSE_ISSUER_PLATFORM') ? JOUP_LICENSE_ISSUER_PLATFORM : null) {
            'wp' => new WpApiTokens(),
            default => throw new \RuntimeException('Unsupported API token platform.'),
        };
    }

    /**
     * @param self $service Explicit service for a host integration or isolated test.
     * @return void Replace the request-local service without changing stored clients.
     */
    public static function configure(self $service): void {
        self::$current = $service;
    }

    /**
     * @param string $name Administrator label for one integration or installation.
     * @param list<string> $products Allowed product|edition identities selected by the administrator.
     * @return array<string,string|int> Credentials shown once; subsequent reads expose metadata only.
     */
    public function issue(string $name, array $products): array {
        $name = trim($name);
        if ($name === '' || strlen($name) > 100 || preg_match('//u', $name) !== 1 || $products === []) {
            throw new \InvalidArgumentException('Provide a Client Name and at least one allowed product edition.');
        }
        foreach ($products as $product) {
            if (!is_string($product) || !preg_match('/\A[a-z0-9][a-z0-9_-]{0,99}\|[a-z0-9][a-z0-9_-]{0,99}\z/', $product)) {
                throw new \InvalidArgumentException('Select valid product editions for the client.');
            }
        }
        $id = bin2hex(random_bytes(16));
        $refresh = bin2hex(random_bytes(32));
        $now = $this->now();
        $client = ['id' => $id, 'name' => $name, 'products' => array_values(array_unique($products)),
            'refresh_hash' => hash('sha256', $refresh), 'refresh_expires_at' => $now + self::REFRESH_SECONDS, 'created_at' => $now];
        $this->clients->add($client);
        return $this->access($client) + ['refresh_token' => $refresh];
    }

    /**
     * @param string $id Opaque client identity.
     * @param string $refresh Secret refresh credential; never logged or saved in plaintext by the server.
     * @return array<string,string|int> New access token and expiry; refresh identity remains unchanged.
     * @throws \InvalidArgumentException When revoked, expired or invalid.
     */
    public function refresh(string $id, string $refresh): array {
        $client = $this->isId($id) ? $this->clients->get($id) : null;
        if (!is_array($client) || !preg_match('/\A[a-f0-9]{64}\z/', $refresh)
                || !is_string($client['refresh_hash'] ?? null) || !hash_equals($client['refresh_hash'], hash('sha256', $refresh))
                || !is_int($client['refresh_expires_at'] ?? null) || $client['refresh_expires_at'] <= $this->now()) {
            throw new \InvalidArgumentException('API credentials are invalid, expired or revoked.');
        }
        return $this->access($client);
    }

    /**
     * @param string $token Bearer access token; no WordPress login is required.
     * @return array{id:string,products:list<string>}|null Verified client and current scope, or null.
     */
    public function authenticate(string $token): ?array {
        if (strlen($token) > 512) {
            return null;
        }
        $parts = explode('.', $token);
        if (count($parts) !== 5 || $parts[0] !== 'JAT1' || !$this->isId($parts[1])
                || !preg_match('/\A[0-9]{1,12}\z/', $parts[2]) || !preg_match('/\A[a-f0-9]{32}\z/', $parts[3])
                || !hash_equals(hash_hmac('sha256', implode('.', array_slice($parts, 0, 4)), $this->secret), $parts[4])
                || (int) $parts[2] <= $this->now()) {
            return null;
        }
        $client = $this->clients->get($parts[1]);
        if ($client === null || !is_array($client['products'] ?? null) || !is_int($client['refresh_expires_at'] ?? null)
                || $client['refresh_expires_at'] <= $this->now()) {
            return null;
        }
        return ['id' => $parts[1], 'products' => $client['products']];
    }

    /**
     * @param string $id Client identity selected by an administrator.
     * @return void Revoke both access and refresh by removing this identity.
     */
    public function revoke(string $id): void {
        if (!$this->isId($id)) {
            throw new \InvalidArgumentException('Select a valid API client.');
        }
        $this->clients->revoke($id);
    }

    /**
     * @return list<array<string,mixed>> Administrator metadata only, never credential hashes or token values.
     */
    public function listClients(): array {
        return array_map(static fn(array $client): array => array_intersect_key($client,
                array_flip(['id', 'name', 'products', 'created_at', 'refresh_expires_at'])), $this->clients->listClients());
    }

    /**
     * @param array<string,mixed> $client Stored identity with current scope and refresh deadline.
     * @return array<string,string|int> New access token; renewals need no database writes and can overlap safely.
     */
    private function access(array $client): array {
        $expiry = min($this->now() + self::ACCESS_SECONDS, $client['refresh_expires_at']);
        $message = 'JAT1.' . $client['id'] . '.' . $expiry . '.' . bin2hex(random_bytes(16));
        return ['client_id' => $client['id'], 'token_type' => 'Bearer',
            'access_token' => $message . '.' . hash_hmac('sha256', $message, $this->secret),
            'access_expires_at' => $expiry, 'refresh_expires_at' => $client['refresh_expires_at']];
    }

    /**
     * @param string $id Candidate identity.
     * @return bool Whether it is a canonical opaque identity before any storage access.
     */
    private function isId(string $id): bool {
        return preg_match('/\A[a-f0-9]{32}\z/', $id) === 1;
    }

    /**
     * @return int Current whole-second Unix timestamp.
     */
    private function now(): int {
        return $this->clock !== null ? ($this->clock)() : time();
    }
}
