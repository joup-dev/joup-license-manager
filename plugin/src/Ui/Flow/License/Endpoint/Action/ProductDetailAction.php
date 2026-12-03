<?php

/**
 * Load product metadata and its issuance history independently of its current signing key.
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 */
declare(strict_types=1);

namespace JOUP\LicenseIssuer\Ui\Flow\License\Endpoint\Action;

use JOUP\LicenseIssuer\Application\Settings\LicenseIssuerSettings;
use JOUP\LicenseIssuer\Infrastructure\Persistence\Licenses\Licenses;

/** Scope product details and pagination to the product and edition identity. */
final class ProductDetailAction {
    /** Receive the configured product catalog. */
    public function __construct(private readonly LicenseIssuerSettings $settings) {}
    /** @return array Current product metadata and historical licenses, including licenses issued under previous keys. */
    public function get(string $identity, int $page = 1): array {
        $parts = explode('|', $identity);
        if (count($parts) !== 2) { throw new \InvalidArgumentException('Select a product.'); }
        $product = $this->settings->getProduct($parts[0], $parts[1]);
        return ['product' => $product->toArray(), 'licenses' => Licenses::create()->listProductLicenses($product->id, $product->edition, $page)];
    }
}
