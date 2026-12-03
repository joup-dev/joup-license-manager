<?php

/**
 * Share the ProductTableBlock markup between list and detail views.
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 */
declare(strict_types=1);

namespace JOUP\LicenseIssuer\Ui\Flow\License\Endpoint\Render\Shared;

use JOUP\LicenseIssuer\Ui\Flow\License\LicenseIssuerRequest as Request;
use function JOUP\LicenseIssuer\Shared\Html\esc_html;
use function JOUP\LicenseIssuer\Shared\Html\esc_attr;

/** Render one escaped table without framework or persistence dependencies. */
final class ProductTableBlock {
    /** Receive a trusted base destination for row links. */
    public function __construct(private readonly string $baseUrl) {}
    /** Render supplied rows; never read private keys or query persistence. */
    public function handleRenderOutput(array $products, string $emptyMessage = 'No products have been created.'): void {
        ?>
        <table class="widefat striped"><thead><tr><th>Product</th><th>Edition</th><th>Description</th><th>License Mode</th><th>Actions</th></tr></thead><tbody>
        <?php foreach ($products as $product): ?>
            <tr><td><a href="<?php echo esc_attr(Request::url($this->baseUrl, 'products', 'detail', 1, $product['id'] . '|' . $product['edition'])); ?>"><?php echo esc_html($product['name']); ?></a><br><code><?php echo esc_html($product['id']); ?></code></td>
                <td><?php echo esc_html($product['edition']); ?></td><td><?php echo esc_html($product['description']); ?></td>
                <td><?php echo esc_html(Request::modeLabel($product['mode'])); ?></td>
                <td><a href="<?php echo esc_attr(Request::url($this->baseUrl, 'products', 'detail', 1, $product['id'] . '|' . $product['edition'])); ?>">View Details</a> · <a href="<?php echo esc_attr(Request::url($this->baseUrl, 'products', 'create', 1, $product['id'] . '|' . $product['edition'])); ?>">Edit</a></td></tr>
        <?php endforeach; ?>
        <?php if ($products === []): ?><tr><td colspan="5"><?php echo esc_html($emptyMessage); ?></td></tr><?php endif; ?>
        </tbody></table>
        <?php
    }
}
