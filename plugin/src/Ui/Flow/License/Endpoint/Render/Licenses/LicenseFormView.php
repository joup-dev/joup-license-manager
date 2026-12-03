<?php

/**
 * Render the LicenseFormView administration view without WordPress dependencies.
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 */
declare(strict_types=1);

namespace JOUP\LicenseIssuer\Ui\Flow\License\Endpoint\Render\Licenses;

use JOUP\LicenseIssuer\Ui\Flow\License\LicenseIssuerRequest as Request;
use JOUP\LicenseIssuer\Application\Settings\LicenseIssuerSettings;
use function JOUP\LicenseIssuer\Shared\Html\esc_html;
use function JOUP\LicenseIssuer\Shared\Html\esc_attr;

/** Render one focused administration view with adapter-provided URLs and nonce fields. */
final class LicenseFormView {
    /** Receive trusted destinations and nonce callbacks from the main renderer. */
    public function __construct(private readonly string $issueAction, private readonly \Closure $issueNonce, private readonly array $keys) {}
    /** Output escaped view content; private keys are never redisplayed. */
    public function handleRenderOutput(array $settings, array $input, ?\JOUP\LicenseIssuer\Application\Dto\IssuedLicenseDto $result): void {
        ?>
        <h2>Generate License</h2>
        <p>Choose a product edition. The license follows its configured version limits and period. License ID is generated automatically. Blank Start Date uses today (UTC).</p>
        <form data-license-policy-form data-today="<?php echo esc_attr(gmdate('Y-m-d')); ?>" method="post" action="<?php echo esc_attr($this->issueAction); ?>">
            <?php ($this->issueNonce)(); ?>
            <table class="form-table" role="presentation"><tbody>
                <tr><th scope="row"><label for="joup-license-profile">Product Edition</label></th><td>
                    <select id="joup-license-profile" name="<?php echo esc_attr(Request::PROFILE); ?>" required>
                        <?php foreach ($settings['products'] as $product): ?>
                            <?php $selected = ($input[Request::PRODUCT] ?? '') === $product['id'] && ($input[Request::EDITION] ?? '') === $product['edition']; ?>
                            <option data-mode="<?php echo esc_attr($product['mode']); ?>" data-mode-label="<?php echo esc_attr(Request::modeLabel($product['mode'])); ?>" data-days="<?php echo esc_attr((string) $product['period_days']); ?>" data-min="<?php echo esc_attr($product['version_min']); ?>" data-max="<?php echo esc_attr($product['version_max']); ?>" value="<?php echo esc_attr($product['id'] . '|' . $product['edition']); ?>" <?php echo $selected ? 'selected' : ''; ?>><?php echo esc_html($product['name'] . ' — ' . $product['edition']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </td></tr>
                <?php foreach ([Request::CUSTOMER => ['Customer', 'text'], Request::STARTS => ['Start Date', 'date']] as $key => [$label, $type]): ?>
                    <tr><th scope="row"><label for="<?php echo esc_attr('joup-license-' . $key); ?>"><?php echo esc_html($label); ?></label></th>
                        <td><input class="regular-text" type="<?php echo esc_attr($type); ?>" id="<?php echo esc_attr('joup-license-' . $key); ?>" name="<?php echo esc_attr($key); ?>" value="<?php echo esc_attr($this->value($input, $key)); ?>"></td></tr>
                <?php endforeach; ?>
                <tr><th scope="row">License Mode</th><td data-license-mode></td></tr>
                <tr data-license-version-row hidden><th scope="row">Licensed Versions</th><td data-license-versions></td></tr>
                <tr data-license-period-row hidden><th scope="row">License Period</th><td data-license-period></td></tr>
                <tr data-license-expiry-row hidden><th scope="row">Expiry Date (calculated)</th><td data-license-expiry></td></tr>
            </tbody></table>
            <p class="description">Timed licenses include the whole calculated expiry day in UTC. Version Locked licenses never expire.</p>
            <p class="submit"><button type="submit" class="button button-primary" name="<?php echo esc_attr(Request::GENERATE); ?>" value="1" <?php echo $settings['products'] === [] ? 'disabled' : ''; ?>>Generate License</button></p>
        </form>
        <?php if ($result !== null): ?>
            <h2>Generated License</h2>
            <p>Product: <?php echo esc_html($result->productName); ?> · Edition: <?php echo esc_html($result->edition); ?> · License Mode: <?php echo esc_html(Request::modeLabel($result->mode)); ?></p>
            <?php foreach ($settings['products'] as $product): ?>
                <?php if ($product['id'] === $result->product && $product['edition'] === $result->edition): ?>
                    <?php foreach ($this->keys as $key): ?>
                        <?php if ($key['id'] === $product['signing_key_id']): ?>
                            <label>Public Key<textarea class="large-text code" rows="15" readonly><?php echo esc_html($key['public_key']); ?></textarea></label>
                        <?php endif; ?>
                    <?php endforeach; ?>
                <?php endif; ?>
            <?php endforeach; ?>
            <p>Copy this license into the customer’s plugin. Save it in your customer records; this issuer also keeps its issuance history.</p>
            <p>License ID: <code><?php echo esc_html($result->licenseId); ?></code> · Starts: <?php echo esc_html($result->starts); ?> · Expires: <?php echo esc_html($result->expires === '' ? 'Never' : $result->expires); ?> (UTC)</p>
            <label class="screen-reader-text" for="joup-issued-license">Generated License</label>
            <textarea id="joup-issued-license" class="large-text code" rows="15" readonly spellcheck="false"><?php echo esc_html($result->license); ?></textarea>
        <?php endif; ?>

        <?php
    }
    /**
     * @param array<string,mixed> $input Form or product values.
     * @param string $key Control name.
     * @return string Text or integer suitable for escaping in a control.
     */
    private function value(array $input, string $key): string {
        $value = $input[$key] ?? '';
        return is_string($value) || is_int($value) ? (string) $value : '';
    }
}
