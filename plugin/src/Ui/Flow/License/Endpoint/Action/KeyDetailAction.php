<?php

/**
 * Load public key details and assigned products; export private PEM only on demand.
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 */
declare(strict_types=1);

namespace JOUP\LicenseIssuer\Ui\Flow\License\Endpoint\Action;

use JOUP\LicenseIssuer\Application\SigningKeys;
use JOUP\LicenseIssuer\Infrastructure\Persistence\KeyPairs\KeyPairs;
use JOUP\LicenseIssuer\Infrastructure\Persistence\Products\Products;

/** Keep initial detail rendering free of private key contents. */
final class KeyDetailAction {
    /** @return array Key metadata and products currently assigned to this named key. */
    public function get(string $id): array {
        $key = KeyPairs::create()->get($id);
        if ($key === null) { throw new \InvalidArgumentException('The signing key no longer exists.'); }
        return ['key' => $key, 'products' => array_values(array_filter(Products::create()->all(),
            static fn(array $product): bool => ($product['signing_key_id'] ?? '') === $id))];
    }
    /** @return string Private PEM for explicit, authorized reveal only. */
    public function reveal(mixed $id): string {
        if (!is_string($id) || !preg_match('/\A[a-z0-9_-]{1,64}\z/', $id)) { throw new \InvalidArgumentException('Select a valid signing key.'); }
        return SigningKeys::signer($id)->exportPrivateKey();
    }
}
