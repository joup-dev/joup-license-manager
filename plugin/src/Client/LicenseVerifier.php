<?php

/**
 * Joup License Issuer
 *
 * Verify product, edition, dates and versions offline using an embedded public key.
 *
 * File: LicenseVerifier.php
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */
declare(strict_types=1);

namespace JOUP\LicenseIssuer\Client;

/**
 * Portable customer library: copy this Client folder or autoload it without activating the issuer plugin.
 */
final class LicenseVerifier {

    /**
     * @param string $publicKey Trusted public PEM embedded by the plugin author, never from a license response.
     * @param string $product Expected product identifier.
     * @param string $edition Expected edition identifier.
     * @param string|null $version Installed software version; required when signed bounds exist.
     */
    public function __construct(private readonly string $publicKey, private readonly string $product,
            private readonly string $edition, private readonly ?string $version = null) {
    }

    /**
     * @param mixed $token Customer-provided signed token.
     * @param \DateTimeImmutable|null $now Current time, or an explicit clock for tests.
     * @return LicenseVerificationDto Offline signature and entitlement result.
     */
    public function verify(mixed $token, ?\DateTimeImmutable $now = null): LicenseVerificationDto {
        if (!is_string($token) || strlen($token) > 8192 || !function_exists('openssl_verify')) {
            return new LicenseVerificationDto('Invalid');
        }
        $parts = explode('.', preg_replace('/\s+/', '', $token));
        if (count($parts) !== 3 || $parts[0] !== 'JQ1') {
            return new LicenseVerificationDto('Invalid');
        }
        $json = $this->decode($parts[1]);
        $signature = $this->decode($parts[2]);
        if ($json === null || $signature === null || openssl_verify('JQ1.' . $parts[1], $signature, $this->publicKey, OPENSSL_ALGO_SHA256) !== 1) {
            return new LicenseVerificationDto('Invalid');
        }
        try {
            $data = json_decode($json, true, 8, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return new LicenseVerificationDto('Invalid');
        }
        $mode = is_array($data) ? ($data['mode'] ?? 'version_time_locked') : '';
        if (!is_array($data) || ($data['product'] ?? null) !== $this->product || ($data['edition'] ?? null) !== $this->edition
                || !is_string($data['customer'] ?? null) || strlen($data['customer']) > 255
                || !is_string($data['license_id'] ?? null) || $data['license_id'] === '' || strlen($data['license_id']) > 128
                || !in_array($mode, ['version_locked', 'time_locked', 'version_time_locked'], true)
                || ($mode === 'version_locked' ? ($data['expires'] ?? null) !== '' : !$this->isDate($data['expires'] ?? null)) || !$this->isDate($data['starts'] ?? '00010101')) {
            return new LicenseVerificationDto('Invalid');
        }
        $minimum = $data['version_min'] ?? '';
        $maximum = $data['version_max'] ?? '';
        foreach ([$minimum, $maximum] as $version) {
            if (!is_string($version) || ($version !== '' && !$this->isVersion($version))) {
                return new LicenseVerificationDto('Invalid');
            }
        }
        if (($mode === 'version_locked' && $minimum === '' && $maximum === '')
                || ($mode === 'time_locked' && ($minimum !== '' || $maximum !== ''))
                || !in_array($data['maximum_exclusive'] ?? '0', ['0', '1'], true)
                || ($data['expires'] !== '' && ($data['starts'] ?? '00010101') > $data['expires'])
                || ($minimum !== '' && $maximum !== '' && version_compare($minimum, $maximum, '>'))) {
            return new LicenseVerificationDto('Invalid');
        }
        $today = ($now ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('UTC'))->format('Ymd');
        if ($data['expires'] !== '' && $today > $data['expires']) {
            return new LicenseVerificationDto('Expired', $data);
        }
        if ($today < ($data['starts'] ?? '00010101')) {
            return new LicenseVerificationDto('Not Active', $data);
        }
        if (($minimum !== '' || $maximum !== '') && ($this->version === null || !$this->isVersion($this->version)
                || ($minimum !== '' && version_compare($this->version, $minimum, '<'))
                || ($maximum !== '' && version_compare($this->version, $maximum, ($data['maximum_exclusive'] ?? '0') === '1' ? '>=' : '>')))) {
            return new LicenseVerificationDto('Version Not Licensed', $data);
        }
        return new LicenseVerificationDto('Valid', $data);
    }

    /**
     * @param mixed $value Signed date to validate before lexical comparisons.
     * @return bool Whether the date is a real YYYYMMDD calendar date.
     */
    private function isDate(mixed $value): bool {
        if (!is_string($value) || !preg_match('/\A[0-9]{8}\z/', $value)) {
            return false;
        }
        return checkdate((int) substr($value, 4, 2), (int) substr($value, 6, 2), (int) substr($value, 0, 4));
    }

    /**
     * @param string $value Bounded PHP-comparable version, including prereleases.
     * @return bool Whether the value uses a supported numeric release format.
     */
    private function isVersion(string $value): bool {
        return strlen($value) <= 100 && preg_match('/\A[0-9]+(?:\.[0-9A-Za-z]+)*(?:[-+][0-9A-Za-z.-]+)?\z/', $value) === 1;
    }

    /**
     * @param string $value Unpadded base64url component.
     * @return string|null Strictly decoded bytes, or null for malformed/noncanonical encoding.
     */
    private function decode(string $value): ?string {
        if (!preg_match('/\A[A-Za-z0-9_-]+\z/', $value)) {
            return null;
        }
        $bytes = base64_decode(strtr($value, '-_', '+/'), true);
        return $bytes !== false && rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=') === $value ? $bytes : null;
    }
}
