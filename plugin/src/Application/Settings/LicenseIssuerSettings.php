<?php

/**
 * Joup License Issuer
 *
 * Store publisher product editions and validate their signing-key pairs.
 *
 * File: LicenseIssuerSettings.php
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */
declare(strict_types=1);

namespace JOUP\LicenseIssuer\Application\Settings;

use JOUP\LicenseIssuer\Application\Dto\LicenseProductDto;
use JOUP\LicenseIssuer\Infrastructure\Persistence\Products\Products;
use JOUP\LicenseIssuer\Application\SigningKeys;

/**
 * Read product metadata without opening key files; validate configured pairs only when saving or signing.
 */
final class LicenseIssuerSettings {
    public const OPTION = 'joup_license_issuer_settings';
    private readonly Products $products;

    /**
     * Resolve the product repository through its nearby contract/factory.
     */
    public function __construct() {
        $this->products = Products::create();
    }

    /**
     * @return array{products:list<array<string,int|string>>} Configured product editions from their own table; no option-based fallback.
     */
    public function get(): array {
        $rows = $this->products->all();
        $products = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                throw new \InvalidArgumentException('Saved product configuration is invalid.');
            }
            $products[] = LicenseProductDto::fromArray($row)->toArray();
        }
        return ['products' => $products];
    }

    /**
     * @param mixed $input Unslashed complete product catalog.
     * @return void Validate all profiles before committing the catalog atomically.
     */
    public function save(mixed $input): void {
        $this->products->replaceAll($this->sanitize($input)['products']);
    }

    /**
     * @param mixed $input Single product form, validated before merging with the catalog.
     * @param string $original Original product|edition for editing, blank for creation.
     * @return void Save one product without deleting unrelated products.
     */
    public function saveProduct(mixed $input, string $original): void {
        $rows = $this->sanitize($input)['products'];
        if (count($rows) !== 1) { throw new \InvalidArgumentException('Provide one product.'); }
        $products = $this->get()['products'];
        $found = $original === '';
        $retained = [];
        $row = $rows[0];
        foreach ($products as $product) {
            $identity = $product['id'] . '|' . $product['edition'];
            if ($identity === $original) {
                $found = true;
                $row['signing_key_id'] = $product['signing_key_id'];
            } else {
                if ($identity === $row['id'] . '|' . $row['edition']) { throw new \InvalidArgumentException('Each Product ID and Edition combination must be unique.'); }
                $retained[] = $product;
            }
        }
        if (!$found) { throw new \InvalidArgumentException('The selected product no longer exists.'); }
        $created = null;
        if ($original === '' || $row['signing_key_id'] === '') {
            $row['signing_key_id'] = $created = SigningKeys::add(['name' => $row['name']]);
        }
        $retained[] = $row;
        try { $this->save(['products' => $retained]); }
        catch (\Throwable $error) {
            if ($created !== null) { SigningKeys::delete($created); }
            throw $error;
        }
    }

    /**
     * @param string $identity Existing product|edition identity.
     * @param string $keyId Existing named key selected from Advanced.
     * @return void Assign a verified key without modifying existing issued licenses.
     */
    public function assignKey(string $identity, string $keyId): void {
        SigningKeys::signer($keyId)->publicKey();
        $products = $this->get()['products'];
        $found = false;
        foreach ($products as &$product) {
            if ($product['id'] . '|' . $product['edition'] === $identity) { $product['signing_key_id'] = $keyId; $found = true; break; }
        }
        unset($product);
        if (!$found) { throw new \InvalidArgumentException('Select an existing product.'); }
        $this->save(['products' => $products]);
    }

    /**
     * @param mixed $input Unslashed product form rows.
     * @return array{products:list<array<string,int|string>>} Validated products with matching or derived public keys.
     * @throws \InvalidArgumentException On malformed configuration, duplicate editions or mismatched keys.
     */
    public function sanitize(mixed $input): array {
        if (is_array($input) && ($input['products'] ?? null) === '') {
            $input['products'] = [];
        }
        if (!is_array($input) || array_diff(array_keys($input), ['products']) !== [] || !is_array($input['products'] ?? [])) {
            throw new \InvalidArgumentException('Provide a list of products.');
        }
        $products = [];
        $seen = [];
        foreach ($input['products'] ?? [] as $row) {
            if (!is_array($row)) {
                throw new \InvalidArgumentException('Each product must be a configuration row.');
            }
            $product = LicenseProductDto::fromArray($row);
            $identity = $product->id . '|' . $product->edition;
            if (isset($seen[$identity])) {
                throw new \InvalidArgumentException('Each Product ID and Edition combination must be unique.');
            }
            $seen[$identity] = true;
            if ($product->signingKeyId !== '') {
                SigningKeys::signer($product->signingKeyId)->publicKey();
            }
            $products[] = $product->toArray();
        }
        return ['products' => $products];
    }

    /**
     * @param string $id Configured product identifier.
     * @param string|null $edition Edition, or null when only one configured edition is available.
     * @return LicenseProductDto Selected publisher profile, never caller-supplied terms or keys.
     */
    public function getProduct(string $id, ?string $edition = null): LicenseProductDto {
        $matches = [];
        foreach ($this->get()['products'] as $row) {
            if ($row['id'] === $id && ($edition === null || $row['edition'] === $edition)) {
                $matches[] = LicenseProductDto::fromArray($row);
            }
        }
        if (count($matches) !== 1) {
            throw new \InvalidArgumentException('Select a configured Product ID and Edition.');
        }
        return $matches[0];
    }
}
