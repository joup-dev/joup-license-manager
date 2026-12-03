<?php

/**
 * Show product metadata and its paged issuance history using the shared license table.
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 */
declare(strict_types=1);

namespace JOUP\LicenseIssuer\Ui\Flow\License\Endpoint\Render\Products;

use JOUP\LicenseIssuer\Ui\Flow\License\LicenseIssuerRequest as Request;
use JOUP\LicenseIssuer\Ui\Flow\License\Endpoint\Render\Shared\LicenseTableBlock;
use function JOUP\LicenseIssuer\Shared\Html\esc_html;
use function JOUP\LicenseIssuer\Shared\Html\esc_attr;

/** Keep current product settings separate from immutable issued-license claims. */
final class ProductDetailView {
    /** Receive the trusted administration destination. */
    public function __construct(private readonly string $baseUrl) {}
    /** Render the selected product and only its edition's licenses. */
    public function handleRenderOutput(array $detail, int $page): void {
        $product = $detail['product']; $licenses = $detail['licenses']; $identity = $product['id'] . '|' . $product['edition'];
        ?>
        <p><a class="button" href="<?php echo esc_attr(Request::url($this->baseUrl, 'products')); ?>">Back to Products</a>
        <a class="button" href="<?php echo esc_attr(Request::url($this->baseUrl, 'products', 'create', 1, $identity)); ?>">Edit Product</a></p>
        <h2><?php echo esc_html($product['name']); ?></h2>
        <p>Product ID: <code><?php echo esc_html($product['id']); ?></code><br>Edition: <?php echo esc_html($product['edition']); ?><br>
        License Mode: <?php echo esc_html(Request::modeLabel($product['mode'])); ?></p>
        <p><?php echo esc_html($product['description']); ?></p>
        <h3>Licenses</h3>
        <?php (new LicenseTableBlock())->handleRenderOutput($licenses['items']); ?>
        <p><?php if ($page > 1): ?><a class="button" href="<?php echo esc_attr(Request::url($this->baseUrl, 'products', 'detail', $page - 1, $identity)); ?>">Previous</a><?php endif; ?>
        <?php if ($licenses['has_more']): ?><a class="button" href="<?php echo esc_attr(Request::url($this->baseUrl, 'products', 'detail', $page + 1, $identity)); ?>">Next</a><?php endif; ?></p>
        <?php
    }
}
