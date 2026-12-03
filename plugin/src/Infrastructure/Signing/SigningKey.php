<?php

/**
 * Joup License Issuer
 *
 * Define signing and select the local PHP implementation near its contract.
 *
 * File: SigningKey.php
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */
declare(strict_types=1);

namespace JOUP\LicenseIssuer\Infrastructure\Signing;

use JOUP\LicenseIssuer\Infrastructure\Signing\Adapter\Php\PhpSigningKey;

/**
 * Sign payloads and expose private PEM only through an explicit administrator export.
 */
abstract class SigningKey {
    public const FILE_PREFIX = "<?php exit; ?>\n";

    /**
     * @return bool Whether PHP can sign and inspect RSA keys in this execution context.
     */
    public static function isAvailable(): bool {
        return extension_loaded('openssl') && function_exists('openssl_sign') && function_exists('openssl_pkey_get_private');
    }

    /**
     * @param string $path Trusted configured local private-key path.
     * @param string $publicKey Optional publisher-provided matching public PEM.
     * @return self Local signing implementation for WordPress or the publisher CLI.
     */
    public static function create(string $path, string $publicKey = ''): self {
        if (!self::isAvailable()) {
            throw new \RuntimeException('Joup LicenseManager requires the PHP OpenSSL extension. Ask your hosting provider to enable it.');
        }
        return match (defined('JOUP_LICENSE_ISSUER_PLATFORM') ? JOUP_LICENSE_ISSUER_PLATFORM : 'php') {
            'wp', 'php' => new PhpSigningKey($path, $publicKey),
            default => throw new \RuntimeException('Unsupported signing platform.'),
        };
    }

    /**
     * @param string $message Fixed-version encoded application claims to sign.
     * @return string Raw RSA/SHA-256 signature.
     * @throws \RuntimeException On an unavailable or invalid signing key.
     */
    abstract public function sign(string $message): string;

    /**
     * @return string Derived canonical public PEM; supplied public material must match the private key.
     * @throws \RuntimeException On an unavailable key or mismatched pair.
     */
    abstract public function publicKey(): string;    /**
     * @return string Canonical private PEM, only for an explicitly authorized administrator reveal.
     * @throws \RuntimeException On an unavailable or invalid key.
     */
    abstract public function exportPrivateKey(): string;

}
