<?php

/**
 * Joup License Issuer
 *
 * Render product profiles, publisher issuance and authenticated request API guidance.
 *
 * File: LicenseIssuerRenderer.php
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */
declare(strict_types=1);

namespace JOUP\LicenseIssuer\Ui\Flow\License\Endpoint\Render;

use JOUP\LicenseIssuer\Application\Dto\IssuedLicenseDto;
use JOUP\LicenseIssuer\Ui\Flow\License\LicenseIssuerRequest as Request;
use function JOUP\LicenseIssuer\Shared\Html\esc_html;
use function JOUP\LicenseIssuer\Shared\Html\esc_attr;

/** Select a single view from normalized navigation; no globals or WordPress calls. */
final class LicenseIssuerRenderer {
    /** Receive trusted transport, key metadata and folder status from the adapter. */
    public function __construct(private readonly string $settingsAction, private readonly string $issueAction,
            private readonly \Closure $settingsFields, private readonly \Closure $issueNonce,
            private readonly ?\Closure $clientNonce = null, private readonly array $keys = [], private readonly array $folder = []) {}

    /** Render the selected tab/view with escaped common notices and disabled controls when OpenSSL is absent. */
    public function handleRenderOutput(array $settings, array $input, ?IssuedLicenseDto $result, string $error, string $endpoint,
            array $clients = [], ?array $credentials = null, bool $available = true, array $navigation = [], array $licenses = []): void {
        $tab = $navigation['tab'] ?? 'products';
        $view = $navigation['view'] ?? 'list';
        ?>
        <h1>Joup LicenseManager</h1>
        <nav class="nav-tab-wrapper" aria-label="Joup LicenseManager">
            <?php foreach (['products' => 'Products', 'licenses' => 'Licenses', 'keys' => 'Advanced'] as $id => $label): ?>
                <a class="nav-tab<?php echo $tab === $id ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_attr(Request::url($this->settingsAction, $id)); ?>" <?php echo $tab === $id ? 'aria-current="page"' : ''; ?>><?php echo esc_html($label); ?></a>
            <?php endforeach; ?>
        </nav>
        <?php if (!$available): ?><div class="notice notice-error inline" role="alert"><p>Joup LicenseManager requires the PHP OpenSSL extension. Settings and license generation are disabled. Ask your hosting provider to enable OpenSSL, then reload this page.</p></div><?php endif; ?>
        <?php if ($error !== ''): ?><div class="notice notice-error inline" role="alert"><p><?php echo esc_html($error); ?></p></div><?php endif; ?>
        <fieldset <?php echo $available ? '' : 'disabled'; ?>>
        <?php
        if ($tab === 'keys') {
            if ($view === 'detail') {
                if (isset($navigation['key_detail'])) { (new Keys\KeyDetailView($this->settingsAction, $navigation['key_transport']))->handleRenderOutput($navigation['key_detail']); }
            } elseif ($view === 'create') { (new Keys\KeyFormView(Request::url($this->settingsAction, 'keys', 'create'), $this->settingsFields))->handleRenderOutput(); }
            else { (new Keys\KeysView(Request::url($this->settingsAction, 'keys'), $this->settingsFields, $this->keys, $this->folder))->handleRenderOutput($settings['products']); }
        } elseif ($tab === 'products') {
            if ($view === 'detail') {
                if (isset($navigation['product_detail'])) { (new Products\ProductDetailView($this->settingsAction))->handleRenderOutput($navigation['product_detail'], $navigation['page'] ?? 1); }
            } elseif ($view === 'clients') { (new Products\ApiClientsView(Request::url($this->issueAction, 'products', 'clients'), $this->clientNonce))->handleRenderOutput($settings['products'], $clients, $credentials, $endpoint); }
            elseif ($view === 'create') {
                $original = $navigation['product'] ?? '';
                $product = ['edition' => 'pro', 'period_days' => 365, 'mode' => 'time_locked'];
                foreach ($settings['products'] as $row) { if ($row['id'] . '|' . $row['edition'] === $original) { $product = $row; break; } }
                if (isset($navigation['product_input'])) { $product = $navigation['product_input']; }
                (new Products\ProductFormView($this->settingsAction, $this->settingsFields))->handleRenderOutput($product, $original);
            } else { (new Products\ProductsView($this->settingsAction))->handleRenderOutput($settings['products']); }
        } elseif ($view === 'create') {
            (new Licenses\LicenseFormView(Request::url($this->issueAction, 'licenses', 'create'), $this->issueNonce, $this->keys))->handleRenderOutput($settings, $input, $result);
        } else { (new Licenses\LicensesView($this->settingsAction))->handleRenderOutput($licenses + ['items' => [], 'has_more' => false], $navigation['page'] ?? 1); }
        ?></fieldset><?php
    }
}
