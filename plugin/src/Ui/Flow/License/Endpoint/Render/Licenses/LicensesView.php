<?php

/**
 * Render the LicensesView administration view without WordPress dependencies.
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 */
declare(strict_types=1);

namespace JOUP\LicenseIssuer\Ui\Flow\License\Endpoint\Render\Licenses;

use JOUP\LicenseIssuer\Ui\Flow\License\LicenseIssuerRequest as Request;
use JOUP\LicenseIssuer\Ui\Flow\License\Endpoint\Render\Shared\LicenseTableBlock;
use function JOUP\LicenseIssuer\Shared\Html\esc_html;
use function JOUP\LicenseIssuer\Shared\Html\esc_attr;

/** Render one focused administration view with adapter-provided URLs and nonce fields. */
final class LicensesView {
    /** Receive trusted destinations and nonce callbacks from the main renderer. */
    public function __construct(private readonly string $baseUrl) {}
    /** Output escaped view content; private keys are never redisplayed. */
    public function handleRenderOutput(array $licenses, int $page): void {
        ?>
        <p><a class="button button-primary" href="<?php echo esc_attr(Request::url($this->baseUrl, 'licenses', 'create')); ?>">Create License</a></p>
        <?php (new LicenseTableBlock())->handleRenderOutput($licenses['items']); ?>
        <p><?php if ($page > 1): ?><a class="button" href="<?php echo esc_attr(Request::url($this->baseUrl, 'licenses', 'list', $page - 1)); ?>">Previous</a><?php endif; ?>
        <?php if ($licenses['has_more']): ?><a class="button" href="<?php echo esc_attr(Request::url($this->baseUrl, 'licenses', 'list', $page + 1)); ?>">Next</a><?php endif; ?></p>
        <?php
    }

}
