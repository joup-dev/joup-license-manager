<?php

/**
 * Share the LicenseTableBlock markup between list and detail views.
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 */
declare(strict_types=1);

namespace JOUP\LicenseIssuer\Ui\Flow\License\Endpoint\Render\Shared;

use JOUP\LicenseIssuer\Ui\Flow\License\LicenseIssuerRequest as Request;
use function JOUP\LicenseIssuer\Shared\Html\esc_html;
use function JOUP\LicenseIssuer\Shared\Html\esc_attr;

/** Render one escaped table without framework or persistence dependencies. */
final class LicenseTableBlock {
    /** Render supplied rows; never read private keys or query persistence. */
    public function handleRenderOutput(array $licenses): void {
        ?>
        <table class="widefat striped"><thead><tr><th>License ID</th><th>Customer</th><th>Created (UTC)</th><th>Product Info and Public Key</th></tr></thead><tbody>
        <?php foreach ($licenses as $license): $claims = $license['claims']; ?>
            <tr><td><?php echo esc_html($license['license_id']); ?></td><td><?php echo esc_html($license['customer']); ?></td>
                <td><?php echo esc_html($license['issued_at']); ?></td><td>
                    <details><summary><?php echo esc_html(($claims['product_name'] ?? $license['product_id']) . ' — ' . $license['edition']); ?></summary>
                    <p>Product: <?php echo esc_html($license['product_id']); ?><br>
                    License Mode: <?php echo esc_html(Request::modeLabel($claims['mode'] ?? 'version_time_locked')); ?><br>
                    Starts: <?php echo esc_html($claims['starts'] ?? ''); ?><br>Expires: <?php echo esc_html(($claims['expires'] ?? '') === '' ? 'Never' : $claims['expires']); ?><br>
                    Minimum Version: <?php echo esc_html(($claims['version_min'] ?? '') === '' ? 'Any' : $claims['version_min']); ?><br>
                    Maximum Version: <?php echo esc_html(($claims['version_max'] ?? '') === '' ? 'Any' : $claims['version_max']); ?> <?php echo ($claims['maximum_exclusive'] ?? '0') === '1' ? '(excluded)' : ''; ?></p>
                    <label>Public Key<textarea class="large-text code" rows="15" readonly><?php echo esc_html($license['public_key']); ?></textarea></label>
                    <?php if ($license['public_key'] === ''): ?><p>Public key was not recorded for this older license.</p><?php endif; ?>
                    <label>License<textarea class="large-text code" rows="15" readonly><?php echo esc_html($license['license']); ?></textarea></label>
                    </details>
                </td></tr>
        <?php endforeach; ?>
        <?php if ($licenses === []): ?><tr><td colspan="4">No licenses have been issued.</td></tr><?php endif; ?>
        </tbody></table>
        <?php
    }
}
