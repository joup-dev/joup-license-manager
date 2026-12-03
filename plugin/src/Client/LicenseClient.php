<?php

/**
 * Joup License Issuer
 *
 * Request licenses with automatic access-token renewal and caller-owned persistence.
 *
 * File: LicenseClient.php
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */
declare(strict_types=1);

namespace JOUP\LicenseIssuer\Client;

use JOUP\LicenseIssuer\Client\Adapter\Wp\WpLicenseClient;

/**
 * Refresh on demand, preserve the long-lived credential and retry one unauthorized request only.
 */
class LicenseClient {
    private array $credentials;

    /**
     * @param string $serverUrl HTTPS issuer site URL, without /wp-json.
     * @param array<string,mixed> $credentials Saved client_id, access/refresh tokens and expiry timestamps.
     * @param \Closure $save Save complete credentials before making another API request; throw if persistence fails.
     * @param \Closure $post HTTPS JSON transport: (url, body, headers) -> [status:int, body:array]. Never follow redirects with credentials.
     * @param \Closure|null $clock Optional whole-second clock for tests.
     */
    public function __construct(private readonly string $serverUrl, array $credentials, private readonly \Closure $save,
            private readonly \Closure $post, private readonly ?\Closure $clock = null) {
        $parts = parse_url($serverUrl);
        if ($parts === false || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])
                || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            throw new \InvalidArgumentException('Provide an HTTPS issuer site URL without credentials, query or fragment.');
        }
        $this->credentials = $credentials;
    }

    /**
     * @param string $serverUrl HTTPS issuer site URL.
     * @param string $optionName Calling plugin's private credential option name.
     * @return self Platform-selected client; no WordPress login is sent to the issuer.
     */
    public static function create(string $serverUrl, string $optionName): self {
        return match (defined('JOUP_LICENSE_CLIENT_PLATFORM') ? JOUP_LICENSE_CLIENT_PLATFORM : 'wp') {
            'wp' => new WpLicenseClient($serverUrl, $optionName),
            default => throw new \RuntimeException('Unsupported license client platform.'),
        };
    }

    /**
     * @param array<string,mixed> $credentials Administrator-issued credential JSON, stored only in private client configuration.
     * @return void Validate and save a replacement connection without requesting a license.
     */
    public function setCredentials(array $credentials): void {
        $this->validate($credentials);
        ($this->save)($credentials);
        $this->credentials = $credentials;
    }

    /**
     * Call only after the requesting system has handled payment.
     * @param array<string,string> $claims Product, edition and optional customer and installed version.
     * @return array<string,mixed> Signed license and public claims, not an access token.
     */
    public function requestLicense(array $claims): array {
        $this->validate($this->credentials);
        if ($this->credentials['refresh_expires_at'] <= $this->now()) {
            throw new \RuntimeException('API refresh credentials have expired. Connect with new administrator-issued credentials.');
        }
        if (($this->credentials['access_expires_at'] ?? 0) <= $this->now() + 30 || !is_string($this->credentials['access_token'] ?? null)) {
            $this->refresh();
        }
        $response = $this->call('/requests', $claims, ['Authorization' => 'Bearer ' . $this->credentials['access_token']]);
        if ($response['status'] === 401) {
            $this->refresh();
            $response = $this->call('/requests', $claims, ['Authorization' => 'Bearer ' . $this->credentials['access_token']]);
        }
        if ($response['status'] !== 201 || !is_string($response['body']['license'] ?? null)) {
            throw new \RuntimeException('License request failed with HTTP ' . $response['status'] . '.');
        }
        return $response['body'];
    }

    /**
     * @return void Obtain a new access token, preserving the refresh secret when the server omits it.
     */
    private function refresh(): void {
        $response = $this->call('/token', ['client_id' => $this->credentials['client_id'], 'refresh_token' => $this->credentials['refresh_token']], []);
        if ($response['status'] !== 200 || ($response['body']['client_id'] ?? null) !== $this->credentials['client_id']
                || !is_string($response['body']['access_token'] ?? null) || $response['body']['access_token'] === ''
                || !is_int($response['body']['access_expires_at'] ?? null) || $response['body']['access_expires_at'] <= $this->now()) {
            throw new \RuntimeException('API token renewal failed. Credentials may be expired or revoked.');
        }
        $credentials = $response['body'] + $this->credentials;
        $this->setCredentials($credentials);
    }

    /**
     * @param string $route Fixed issuer route suffix.
     * @param array<string,mixed> $body JSON request body.
     * @param array<string,string> $headers Optional Bearer authorization.
     * @return array{status:int,body:array} Validated transport response.
     */
    private function call(string $route, array $body, array $headers): array {
        $response = ($this->post)(rtrim($this->serverUrl, '/') . '/wp-json/joup-license-issuer/v1' . $route, $body, $headers);
        if (!is_array($response) || !is_int($response['status'] ?? null) || !is_array($response['body'] ?? null)) {
            throw new \RuntimeException('The issuer returned an invalid API response.');
        }
        return $response;
    }

    /**
     * @param array<string,mixed> $credentials Credentials used by this client, never WordPress credentials.
     * @return void Reject unusable or malformed refresh configuration before sending it.
     */
    private function validate(array $credentials): void {
        if (!is_string($credentials['client_id'] ?? null) || !preg_match('/\A[a-f0-9]{32}\z/', $credentials['client_id'])
                || !is_string($credentials['refresh_token'] ?? null) || !preg_match('/\A[a-f0-9]{64}\z/', $credentials['refresh_token'])
                || !is_int($credentials['refresh_expires_at'] ?? null)) {
            throw new \InvalidArgumentException('Configure the complete administrator-issued API credentials.');
        }
    }

    /**
     * @return int Current whole-second Unix timestamp.
     */
    private function now(): int {
        return $this->clock !== null ? ($this->clock)() : time();
    }
}
