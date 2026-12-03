<?php

/**
 * Validate named signing keys and select their existing signing implementation.
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 */
declare(strict_types=1);

namespace JOUP\LicenseIssuer\Application;

use JOUP\LicenseIssuer\Infrastructure\Persistence\KeyPairs\KeyPairs;
use JOUP\LicenseIssuer\Infrastructure\Persistence\Products\Products;
use JOUP\LicenseIssuer\Infrastructure\Storage\PrivateFolder;
use JOUP\LicenseIssuer\Infrastructure\Signing\SigningKey;
use JOUP\LicenseIssuer\Infrastructure\Signing\Adapter\Php\PhpSigningKey;

/** Manage immutable named pairs; replacing a key means creating another record. */
final class SigningKeys {
    /**
     * @param string $id Named key selected by the publisher product.
     * @return SigningKey File signer checked against the saved matching public key.
     */
    public static function signer(string $id): SigningKey {
        $key = KeyPairs::create()->get($id);
        if ($key === null) {
            throw new \InvalidArgumentException('Select an existing Signing Key.');
        }
        return SigningKey::create($key['private_key_path'], $key['public_key']);
    }

    /**
     * @param array<string,mixed> $input Administrator name and private PEM to import, blank to generate; optional existing file and expected public PEM.
     * @param string|null $id Fixed ID for installer seeds; manual records receive a random ID.
     * @return string Saved immutable key ID; private PEM is never returned.
     */
    public static function add(array $input, ?string $id = null): string {
        $fields = ['name', 'public_key', 'private_key', 'private_key_path'];
        if (array_diff(array_keys($input), $fields) !== []) {
            throw new \InvalidArgumentException('The signing key contains an unknown field.');
        }
        $key = ['id' => $id ?? bin2hex(random_bytes(16))];
        foreach ($fields as $field) {
            if (!is_string($input[$field] ?? '')) {
                throw new \InvalidArgumentException('Signing key fields must contain text.');
            }
            $key[$field] = trim($input[$field] ?? '');
        }
        if (!preg_match('/\A[a-z0-9_-]{1,64}\z/', $key['id']) || $key['name'] === '' || strlen($key['name']) > 255
                || preg_match('//u', $key['name']) !== 1 || str_contains($key['name'], "\0")
                || strlen($key['private_key']) > 16384 || strlen($key['public_key']) > 8192 || strlen($key['private_key_path']) > 4096) {
            throw new \InvalidArgumentException('Provide a valid key name and bounded PEM or file values.');
        }
        if (!SigningKey::isAvailable()) { throw new \RuntimeException('PHP OpenSSL is required to create key pairs.'); }
        $created = null;
        if ($key['private_key_path'] !== '') {
            if ($key['private_key'] !== '') { throw new \InvalidArgumentException('Provide a private key or an existing file, not both.'); }
            $key['private_key_path'] = PrivateFolder::create()->resolveFile($key['private_key_path']);
            $key['public_key'] = SigningKey::create($key['private_key_path'], $key['public_key'])->publicKey();
        } else {
            if ($key['private_key'] === '') {
                $generated = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
                if ($generated === false || !openssl_pkey_export($generated, $pem)) { throw new \RuntimeException('Could not generate the signing key.'); }
                $key['private_key'] = $pem;
            }
            $signer = new PhpSigningKey('', $key['public_key'], $key['private_key']);
            $key['public_key'] = $signer->publicKey();
            $key['private_key_path'] = $created = PrivateFolder::create()->writeKey($key['private_key'], $key['id'] === 'example');
        }
        unset($key['private_key']);
        try {
            KeyPairs::create()->add($key);
        } catch (\Throwable $failure) {
            if ($created !== null) { PrivateFolder::create()->discardKey($created); }
            throw $failure;
        }
        return $key['id'];
    }

    /**
     * @param string $id Unassigned key pair to remove with its private file.
     * @return void Refuse keys still used by products; restore metadata when file removal fails.
     */
    public static function delete(string $id): void {
        $repository = KeyPairs::create();
        $key = $repository->get($id);
        if ($key === null) { throw new \InvalidArgumentException('The signing key no longer exists.'); }
        foreach (Products::create()->all() as $product) {
            if (($product['signing_key_id'] ?? '') === $id) { throw new \InvalidArgumentException('Assign another key to this product before deleting its current key.'); }
        }
        $sharedFile = false;
        foreach ($repository->all() as $other) {
            if ($other['id'] !== $id && $other['private_key_path'] === $key['private_key_path']) { $sharedFile = true; break; }
        }
        $repository->delete($id);
        if (!$sharedFile) {
            try { PrivateFolder::create()->discardKey($key['private_key_path']); }
            catch (\Throwable $error) { $repository->add($key); throw $error; }
        }
    }

    /**
     * @return string ID of this installation's persistent shared example pair.
     */
    public static function ensureExample(): string {
        if (KeyPairs::create()->get('example') === null) {
            self::add(['name' => 'Example Key Pair'], 'example');
        }
        self::signer('example')->publicKey();
        return 'example';
    }
}
