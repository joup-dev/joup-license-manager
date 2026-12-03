<?php

/**
 * Render the ApiClientsView administration view without WordPress dependencies.
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 */
declare(strict_types=1);

namespace JOUP\LicenseIssuer\Ui\Flow\License\Endpoint\Render\Products;

use JOUP\LicenseIssuer\Ui\Flow\License\LicenseIssuerRequest as Request;
use JOUP\LicenseIssuer\Application\Settings\LicenseIssuerSettings;
use function JOUP\LicenseIssuer\Shared\Html\esc_html;
use function JOUP\LicenseIssuer\Shared\Html\esc_attr;

/** Render one focused administration view with adapter-provided URLs and nonce fields. */
final class ApiClientsView {
    /** Receive trusted destinations and nonce callbacks from the main renderer. */
    public function __construct(private readonly string $issueAction, private readonly ?\Closure $clientNonce) {}
    /** Output escaped view content; private keys are never redisplayed. */
    public function handleRenderOutput(array $products, array $clients, ?array $credentials, string $endpoint): void {
        ?>
        <h2>API Clients</h2>
        <p>Create separate credentials for each integration or installation. Access tokens last 15 minutes. Refresh credentials last 90 days and let the client helper renew access automatically.</p>
        <?php if ($credentials !== null): ?>
            <div class="notice notice-success inline"><p>Copy these credentials now. They are shown only in this response. Store them in the requesting system’s private configuration, never in publicly distributed source code.</p></div>
            <label class="screen-reader-text" for="joup-api-credentials">New API Credentials</label>
            <textarea id="joup-api-credentials" class="large-text code" rows="15" readonly spellcheck="false"><?php echo esc_html(json_encode($credentials, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)); ?></textarea>
        <?php endif; ?>
        <form method="post" action="<?php echo esc_attr($this->issueAction); ?>">
            <?php if ($this->clientNonce !== null) { ($this->clientNonce)(); } ?>
            <table class="form-table" role="presentation"><tbody>
                <tr><th scope="row"><label for="joup-client-name">Client Name</label></th><td><input id="joup-client-name" class="regular-text" name="<?php echo esc_attr(Request::CLIENT_NAME); ?>" maxlength="100" required></td></tr>
                <tr><th scope="row">Allowed Product Editions</th><td>
                    <?php foreach ($products as $product): ?>
                        <p><label><input type="checkbox" name="<?php echo esc_attr(Request::CLIENT_PRODUCTS . '[]'); ?>" value="<?php echo esc_attr($product['id'] . '|' . $product['edition']); ?>"> <?php echo esc_html($product['name'] . ' — ' . $product['edition']); ?></label></p>
                    <?php endforeach; ?>
                </td></tr>
            </tbody></table>
            <p><button class="button button-primary" name="<?php echo esc_attr(Request::CREATE_CLIENT); ?>" value="1" <?php echo $products === [] ? 'disabled' : ''; ?>>Create API Client</button></p>
        </form>
        <?php if ($clients !== []): ?>
            <table class="widefat striped"><thead><tr><th>Client Name</th><th>Allowed Product Editions</th><th>Refresh Expires (UTC)</th><th>Actions</th></tr></thead><tbody>
                <?php foreach ($clients as $client): ?>
                    <tr><td><?php echo esc_html((string) ($client['name'] ?? '')); ?></td><td><?php echo esc_html(implode(', ', $client['products'] ?? [])); ?></td>
                        <td><?php echo esc_html(gmdate('Y-m-d H:i', (int) ($client['refresh_expires_at'] ?? 0))); ?></td><td>
                            <form method="post" action="<?php echo esc_attr($this->issueAction); ?>">
                                <?php if ($this->clientNonce !== null) { ($this->clientNonce)(); } ?>
                                <button class="button" name="<?php echo esc_attr(Request::REVOKE_CLIENT); ?>" value="<?php echo esc_attr((string) ($client['id'] ?? '')); ?>">Revoke</button>
                            </form>
                        </td></tr>
                <?php endforeach; ?>
            </tbody></table>
        <?php endif; ?>

        <h2>License Request API</h2>
        <p>Send a JSON POST to <code><?php echo esc_html($endpoint); ?></code> over HTTPS with <code>Authorization: Bearer ACCESS_TOKEN</code>. The client helper renews short-lived access tokens using its refresh credential.</p>
        <p>The calling plugin must handle payment before requesting a license. The issuer does not check payment or wait for approval.</p>
        <p>Send <code>product</code> and, when needed, <code>edition</code>. Optional fields are <code>customer</code> and the installed software <code>version</code>. The token must allow that product edition. License periods and version limits come from the configured product.</p>

        <?php
    }

}
