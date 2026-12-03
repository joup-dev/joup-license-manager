<?php

/**
 * Joup License Issuer
 *
 * Supply isolated options and assertions for signing and adapter regression tests.
 *
 * File: bootstrap.php
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */
declare(strict_types=1);

require dirname(__DIR__, 2) . '/plugin/vendor/autoload.php';

define('JOUP_LICENSE_ISSUER_PLATFORM', 'wp');

/**
 * Assert a public signing, rendering or authorization contract.
 */
function issuerCheck(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
    echo 'PASS: ' . $message . PHP_EOL;
}

/**
 * Require invalid input to fail without signing or exposing secrets.
 */
function issuerReject(callable $operation, string $message): void {
    try {
        $operation();
    } catch (InvalidArgumentException | RuntimeException) {
        issuerCheck(true, $message);
        return;
    }
    throw new LogicException('Invalid operation accepted: ' . $message);
}

/**
 * @return array{string,string,string} Temporary folder, private file path and public key PEM.
 */
function issuerTestKey(): array {
    $folder = sys_get_temp_dir() . '/joup-issuer-' . bin2hex(random_bytes(6));
    mkdir($folder, 0700);
    $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
    openssl_pkey_export($key, $private);
    $path = $folder . '/private.pem';
    file_put_contents($path, $private);
    chmod($path, 0600);
    return [$folder, $path, openssl_pkey_get_details($key)['key']];
}

/**
 * Keep token clients isolated from WordPress and preserve per-client revoke semantics.
 */
final class IssuerTestTokenClients extends \JOUP\LicenseIssuer\Infrastructure\Persistence\TokenClients\TokenClients {
    public array $clients = [];
    public int $writes = 0;

    /** @inheritDoc */
    public function add(array $client): void {
        if (isset($this->clients[$client['id']])) {
            throw new RuntimeException('Duplicate client.');
        }
        $this->clients[$client['id']] = $client;
        $this->writes++;
    }

    /** @inheritDoc */
    public function get(string $id): ?array {
        return $this->clients[$id] ?? null;
    }

    /** @inheritDoc */
    public function listClients(): array {
        return array_values($this->clients);
    }

    /** @inheritDoc */
    public function revoke(string $id): void {
        unset($this->clients[$id]);
        $this->writes++;
    }
}
\JOUP\LicenseIssuer\Application\ApiTokens::configure(new \JOUP\LicenseIssuer\Application\ApiTokens(new IssuerTestTokenClients(), str_repeat('test-secret-', 4)));

/** Keep test product catalogs isolated from WordPress tables. */
final class IssuerTestProducts extends \JOUP\LicenseIssuer\Infrastructure\Persistence\Products\Products {
    public static array $configuration = ['products' => []];

    /** @inheritDoc */
    public function all(): array {
        return self::$configuration['products'];
    }
    /** @inheritDoc */
    public function replaceAll(array $products): void {
        self::$configuration = ['products' => $products];
    }
}
/** Capture issued licenses without touching installed data. */
final class IssuerTestLicenses extends \JOUP\LicenseIssuer\Infrastructure\Persistence\Licenses\Licenses {
    public static array $issued = [];
    /** @inheritDoc */
    public function add(\JOUP\LicenseIssuer\Application\Dto\IssuedLicenseDto $license, string $publicKey): void {
        self::$issued[] = $license;
    }
    /** @inheritDoc */
    public function listLicenses(int $page = 1): array { return ['items' => [], 'has_more' => false]; }
    /** @inheritDoc */
    public function listProductLicenses(string $productId, string $edition, int $page = 1): array { return ['items' => [], 'has_more' => false]; }
}
define('JOUP_LICENSE_PRODUCTS_IMPLEMENTATION', IssuerTestProducts::class);
define('JOUP_LICENSE_HISTORY_IMPLEMENTATION', IssuerTestLicenses::class);

/** Keep private fixture keys in process memory; production uses encrypted database storage. */
final class IssuerTestKeyPairs extends \JOUP\LicenseIssuer\Infrastructure\Persistence\KeyPairs\KeyPairs {
    public static array $keys = [];
    /** @inheritDoc */
    public function get(string $id): ?array { return self::$keys[$id] ?? null; }
    /** @inheritDoc */
    public function all(): array {
        return array_map(static function(array $key): array { unset($key['private_key']); return $key; }, array_values(self::$keys));
    }
    /** @inheritDoc */
    public function add(array $key): void {
        if (isset(self::$keys[$key['id']])) { throw new RuntimeException('Duplicate signing key.'); }
        self::$keys[$key['id']] = $key;
    }    /** @inheritDoc */
    public function delete(string $id): void { unset(self::$keys[$id]); }

}
define('JOUP_LICENSE_KEYS_IMPLEMENTATION', IssuerTestKeyPairs::class);

/** Register one reusable fixture file key and return its stable test ID. */
function issuerTestKeyId(string $path): string {
    $id = md5($path);
    if (!isset(IssuerTestKeyPairs::$keys[$id])) {
        \JOUP\LicenseIssuer\Application\SigningKeys::add(['name' => 'Fixture key', 'private_key_path' => $path], $id);
    }
    return $id;
}
