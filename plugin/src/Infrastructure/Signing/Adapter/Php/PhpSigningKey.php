<?php

/**
 * Joup License Issuer
 *
 * Validate RSA key pairs and keep private material inside local signing calls.
 *
 * File: PhpSigningKey.php
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */
declare(strict_types=1);

namespace JOUP\LicenseIssuer\Infrastructure\Signing\Adapter\Php;

use JOUP\LicenseIssuer\Infrastructure\Signing\SigningKey;

/**
 * Private PEM leaves this adapter only through explicit export for an authorized reveal; never log key contents.
 */
class PhpSigningKey extends SigningKey {

    /**
     * @param string $path Publisher-configured local private file.
     * @param string $privatePem In-memory example key, or blank to read the configured local file.
     * @param string $publicPem Optional supplied public key to check against the private key.
     */
    public function __construct(private readonly string $path, private readonly string $publicPem = '', private readonly string $privatePem = '') {
    }

    /** @inheritDoc */
    public function sign(string $message): string {
        $key = $this->load();
        if (!openssl_sign($message, $signature, $key, OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('The license could not be signed.');
        }
        return $signature;
    }

    /** @inheritDoc */
    public function publicKey(): string {
        return openssl_pkey_get_details($this->load())['key'];
    }

    /** @inheritDoc */
    public function exportPrivateKey(): string {
        if (!openssl_pkey_export($this->load(), $pem)) { throw new \RuntimeException('Could not read the private key.'); }
        return $pem;
    }

    /**
     * @return \OpenSSLAsymmetricKey Verified private RSA key, retained only in the current operation.
     * @throws \RuntimeException When keys are unavailable, weak, invalid or mismatched.
     */
    private function load(): \OpenSSLAsymmetricKey {
        if (!function_exists('openssl_sign')) {
            throw new \RuntimeException('PHP OpenSSL support is required to issue licenses.');
        }
        $pem = $this->privatePem;
        if ($pem === '') {
            if ($this->path === '' || strlen($this->path) > 4096 || str_contains($this->path, "\0")
                    || !preg_match('~^(?:/|[A-Za-z]:[\\\\/]|\\\\\\\\)~', $this->path) || !is_file($this->path) || !is_readable($this->path)) {
                throw new \RuntimeException('Private Key File must point to a readable local PEM file.');
            }
            $pem = file_get_contents($this->path, false, null, 0, 16385);
            if (is_string($pem)) {
                // Read the guard as text; never include or execute a key file.
                $prefix = str_starts_with($pem, self::FILE_PREFIX) ? self::FILE_PREFIX : "<?php exit; ?>\r\n";
                if (str_starts_with($pem, $prefix)) {
                    $pem = substr($pem, strlen($prefix));
                } elseif (strtolower(pathinfo($this->path, PATHINFO_EXTENSION)) === 'php' || str_contains($pem, '<?')) {
                    throw new \RuntimeException('PHP key files must start with the exact <?php exit; ?> guard on its own line.');
                }
            }
        }
        if ($pem === false || strlen($pem) > 16384 || ($key = openssl_pkey_get_private($pem)) === false) {
            throw new \RuntimeException('The signing key does not contain a usable private key.');
        }
        $details = openssl_pkey_get_details($key);
        if ($details === false || $details['type'] !== OPENSSL_KEYTYPE_RSA || $details['bits'] < 2048) {
            throw new \RuntimeException('Private Key File must contain an RSA key of at least 2048 bits.');
        }
        if ($this->publicPem !== '') {
            $public = openssl_pkey_get_public($this->publicPem);
            $provided = $public === false ? false : openssl_pkey_get_details($public);
            if ($provided === false || $provided['key'] !== $details['key']) {
                throw new \RuntimeException('Public Key does not match Private Key File.');
            }
        }
        return $key;
    }
}
