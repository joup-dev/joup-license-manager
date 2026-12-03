<?php

/**
 * Joup Product License Management
 *
 * Define the product persistence boundary.
 *
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 */
declare(strict_types=1);

namespace JOUP\LicenseIssuer\Infrastructure\Persistence\Products;

use JOUP\LicenseIssuer\Infrastructure\Persistence\Products\Wp\WpProducts;

/** Persist configured product editions independently of the UI transport. */
abstract class Products {
    /** @return self Platform-selected product storage. */
    public static function create(): self {
        $class = defined('JOUP_LICENSE_PRODUCTS_IMPLEMENTATION') ? JOUP_LICENSE_PRODUCTS_IMPLEMENTATION : WpProducts::class;
        return new $class();
    }
    /** @return list<array<string,mixed>> Saved products with descriptions and license policies. */
    abstract public function all(): array;
    /** @param list<array<string,mixed>> $products Complete validated catalog; replace atomically. */
    abstract public function replaceAll(array $products): void;
}
