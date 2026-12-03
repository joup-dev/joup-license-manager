<?php

/**
 * Render the ProductsView administration view without WordPress dependencies.
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 */
declare(strict_types=1);

namespace JOUP\LicenseIssuer\Ui\Flow\License\Endpoint\Render\Products;

use JOUP\LicenseIssuer\Ui\Flow\License\LicenseIssuerRequest as Request;
use JOUP\LicenseIssuer\Ui\Flow\License\Endpoint\Render\Shared\ProductTableBlock;
use function JOUP\LicenseIssuer\Shared\Html\esc_html;
use function JOUP\LicenseIssuer\Shared\Html\esc_attr;

/** Render one focused administration view with adapter-provided URLs and nonce fields. */
final class ProductsView {
    /** Receive trusted destinations and nonce callbacks from the main renderer. */
    public function __construct(private readonly string $baseUrl) {}
    /** Output escaped view content; private keys are never redisplayed. */
    public function handleRenderOutput(array $products): void {
        ?>
        <p><a class="button button-primary" href="<?php echo esc_attr(Request::url($this->baseUrl, 'products', 'create')); ?>">Create Product</a>
        <a class="button" href="<?php echo esc_attr(Request::url($this->baseUrl, 'products', 'clients')); ?>">API Clients</a></p>
        <?php (new ProductTableBlock($this->baseUrl))->handleRenderOutput($products); ?>
        <?php
    }

}
