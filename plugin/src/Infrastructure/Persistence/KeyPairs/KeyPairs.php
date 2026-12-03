<?php

/**
 * Persist named signing keys independently of products.
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 */
declare(strict_types=1);

namespace JOUP\LicenseIssuer\Infrastructure\Persistence\KeyPairs;

use JOUP\LicenseIssuer\Infrastructure\Persistence\KeyPairs\Wp\WpKeyPairs;

/** Own named signing-key metadata and absolute private-file paths. */
abstract class KeyPairs {
    /** @return self Platform-selected key repository. */
    public static function create(): self {
        $class = defined('JOUP_LICENSE_KEYS_IMPLEMENTATION') ? JOUP_LICENSE_KEYS_IMPLEMENTATION : WpKeyPairs::class;
        return new $class();
    }
    /** @param string $id Stable signing-key ID. @return array<string,string>|null Public metadata and private-file path, never private PEM. */
    abstract public function get(string $id): ?array;
    /** @return list<array<string,string>> Public metadata only, never private PEM. */
    abstract public function all(): array;
    /** @param array<string,string> $key Validated immutable record. Existing IDs must not be overwritten. */
    abstract public function add(array $key): void;    /** @param string $id Unassigned key registration. @return void Remove its database metadata. */
    abstract public function delete(string $id): void;

}
