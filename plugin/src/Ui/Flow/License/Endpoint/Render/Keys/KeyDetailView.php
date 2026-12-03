<?php

/**
 * Show public key metadata, an on-demand private-key reveal and assigned products.
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 */
declare(strict_types=1);

namespace JOUP\LicenseIssuer\Ui\Flow\License\Endpoint\Render\Keys;

use JOUP\LicenseIssuer\Ui\Flow\License\LicenseIssuerRequest as Request;
use JOUP\LicenseIssuer\Ui\Flow\License\Endpoint\Render\Shared\ProductTableBlock;
use function JOUP\LicenseIssuer\Shared\Html\esc_html;
use function JOUP\LicenseIssuer\Shared\Html\esc_attr;

/** Initial HTML deliberately contains no private PEM. */
final class KeyDetailView {
    /** Receive trusted navigation destination and nonce-protected reveal transport. */
    public function __construct(private readonly string $baseUrl, private readonly array $transport) {}
    /** Render key metadata and the products currently assigned to it. */
    public function handleRenderOutput(array $detail): void {
        $key = $detail['key'];
        ?>
        <p><a class="button" href="<?php echo esc_attr(Request::url($this->baseUrl, 'keys')); ?>">Back to Advanced</a></p>
        <h2><?php echo esc_html($key['name']); ?></h2>
        <p>Key ID: <code><?php echo esc_html($key['id']); ?></code><br>Private Key File: <code><?php echo esc_html($key['private_key_path']); ?></code></p>
        <h3>Public Key</h3>
        <textarea class="large-text code" rows="15" readonly aria-label="Public Key"><?php echo esc_html($key['public_key']); ?></textarea>
        <h3>Private Key</h3>
        <div class="joup-private-key" data-private-key-view data-ajax="<?php echo esc_attr($this->transport['ajax']); ?>" data-nonce="<?php echo esc_attr($this->transport['nonce']); ?>" data-action="<?php echo esc_attr(Request::REVEAL_KEY_ACTION); ?>" data-key-id="<?php echo esc_attr($key['id']); ?>">
            <textarea class="large-text code" rows="15" readonly data-private-key-output id="joup-private-key-output" aria-label="Private Key" spellcheck="false"></textarea>
            <button type="button" class="joup-private-key-cover" data-private-key-reveal aria-controls="joup-private-key-output"><strong>Hidden</strong><span>Click to view</span></button>
        </div>
        <p><button type="button" class="button" data-private-key-hide hidden>Hide Private Key</button></p>
        <p data-private-key-message role="status"></p>
        <h3>Products Using This Key</h3>
        <?php (new ProductTableBlock($this->baseUrl))->handleRenderOutput($detail['products'], 'No products are assigned to this key.'); ?>
        <?php
    }
}
