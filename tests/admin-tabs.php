<?php

/**
 * Verify tab isolation, focused creation views and immutable license-key display.
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 */
declare(strict_types=1);
require __DIR__ . '/fixtures/bootstrap.php';

use JOUP\LicenseIssuer\Ui\Flow\License\Endpoint\Render\LicenseIssuerRenderer;
use JOUP\LicenseIssuer\Ui\Flow\License\LicenseIssuerRequest as Request;
use JOUP\LicenseIssuer\Application\Settings\LicenseIssuerSettings;

/** Read isolated private-folder configuration for automatic product keys. */
function get_option($name, $default = false): mixed { return $GLOBALS['admin_tab_options'][$name] ?? $default; }
/** Save isolated private-folder configuration. */
function update_option($name, $value, $autoload = null): bool { $GLOBALS['admin_tab_options'][$name] = $value; return true; }

/** Capture one pure renderer view with fixture transport. */
function renderLicenseTab(string $tab, string $view = 'list', array $licenses = []): string {
    $fields = static function(): void { echo '<input type="hidden" name="fixture_nonce" value="trusted">'; };
    $keys = [['id' => 'example', 'name' => 'Example Key Pair', 'public_key' => 'PUBLIC KEY TEST', 'private_key_path' => '/keys/example.php']];
    $renderer = new LicenseIssuerRenderer('/wp-admin/options-general.php?page=joup-license-issuer', '/wp-admin/options-general.php?page=joup-license-issuer', $fields, $fields, $fields, $keys);
    ob_start();
    $renderer->handleRenderOutput(['products' => [['id' => 'sample', 'name' => '<Sample>', 'edition' => 'pro', 'description' => 'Example product', 'mode' => 'time_locked', 'period_days' => 365, 'version_min' => '', 'version_max' => '', 'signing_key_id' => 'example']]], [], null, '', '/api/requests', [], null, true,
        ['tab' => $tab, 'view' => $view, 'page' => 1], $licenses);
    return ob_get_clean();
}

$html = renderLicenseTab('licenses');
issuerCheck(str_contains($html, '<h1>Joup LicenseManager</h1>') && substr_count($html, 'class="nav-tab') === 4,
    'The heading and three tabs use Joup LicenseManager');
issuerCheck(!str_contains($html, 'joup-key-private') && !str_contains($html, 'joup-license-profile'), 'The license list does not embed creation forms');
$licenseForm = renderLicenseTab('licenses', 'create');
issuerCheck(!str_contains($licenseForm, 'name="expires"') && !str_contains($licenseForm, 'name="license_id"')
    && str_contains($licenseForm, 'Expiry Date (calculated)'), 'License creation has no expiry or license-ID override fields');
$products = renderLicenseTab('products');
issuerCheck(str_contains($products, 'Create Product') && str_contains($products, '&lt;Sample&gt;') && !str_contains($products, 'data-product>'),
    'Products displays an escaped list with a separate create action');
issuerCheck(strpos($html, '>Products</a>') < strpos($html, '>Licenses</a>') && strpos($html, '>Licenses</a>') < strpos($html, '>Advanced</a>'), 'Tabs are Products, Licenses and Advanced');
$create = renderLicenseTab('products', 'create');
issuerCheck(str_contains($create, 'product_original') && str_contains($create, 'Save Product') && !str_contains($create, 'joup-key-private'),
    'Product creation renders a single dedicated form');
issuerCheck(str_contains($create, 'Minimum Version (&gt;=)') && str_contains($create, 'Maximum Version (&lt;)')
    && !str_contains($create, 'Maximum Version Boundary'), 'Product form shows fixed boundary operators without a dropdown');
issuerCheck(!str_contains($create, 'Signing Key'), 'Normal product creation does not expose signing-key controls');
$keys = renderLicenseTab('keys');
issuerCheck(str_contains($keys, 'Create Key Pair') && str_contains($keys, 'View Details') && !str_contains($keys, 'PUBLIC KEY TEST') && !str_contains($keys, 'id="joup-key-private"'),
    'Advanced displays compact key details links without public PEM');
issuerCheck(!str_contains($keys, 'Save Private Folder') && str_contains($keys, 'Select Folder saves'), 'Folder selection has no separate Save button');
issuerCheck(str_contains($keys, '<span data-folder-path') && !str_contains($keys, 'name="private_folder"'), 'Private Folder is a plain span, not a form control');
$createKey = renderLicenseTab('keys', 'create');
issuerCheck(str_contains($createKey, 'id="joup-key-private"') && str_contains($createKey, 'rows="15"') && !str_contains($createKey, '<h2>Private Folder'),
    'Key creation has a 15-row private-key input without unrelated settings');
$license = ['license_id' => 'test-id', 'customer' => 'Buyer', 'issued_at' => '2026-12-01 10:00:00', 'product_id' => 'sample', 'edition' => 'pro', 'license' => 'SIGNED TEST', 'public_key' => 'ORIGINAL PUBLIC KEY',
    'claims' => ['product_name' => 'Historical Product', 'mode' => 'version_locked', 'version_min' => '3.0.0', 'version_max' => '4.0.0', 'maximum_exclusive' => '1', 'expires' => '']];
$history = renderLicenseTab('licenses', 'list', ['items' => [$license], 'has_more' => true]);
issuerCheck(str_contains($history, 'Historical Product') && str_contains($history, 'ORIGINAL PUBLIC KEY') && str_contains($history, 'Never') && str_contains($history, 'Next'),
    'Each license displays its historical product details and original public key');
$productDetail = ['product' => ['id' => 'sample', 'name' => 'Sample Product', 'edition' => 'pro', 'description' => 'Description', 'mode' => 'version_locked'],
    'licenses' => ['items' => [$license], 'has_more' => true]];
ob_start();
(new \JOUP\LicenseIssuer\Ui\Flow\License\Endpoint\Render\Products\ProductDetailView('/settings'))->handleRenderOutput($productDetail, 1);
$productHtml = ob_get_clean();
issuerCheck(str_contains($productHtml, 'Historical Product') && str_contains($productHtml, 'ORIGINAL PUBLIC KEY')
    && str_contains($productHtml, 'product_original=sample%7Cpro'), 'Product details reuse immutable license information and preserve product identity in pagination');
issuerCheck(Request::navigation(['tab' => ['keys'], 'view' => 'bad', 'license_page' => -5])['tab'] === 'products', 'Malformed navigation falls back to safe defaults');

[$folder, $path] = issuerTestKey();
try {
    \JOUP\LicenseIssuer\Infrastructure\Storage\PrivateFolder::create()->save($folder . '/keys');
    $settings = new LicenseIssuerSettings();
    $settings->save(['products' => [['id' => 'first', 'name' => 'First', 'edition' => 'pro']]]);
    $settings->saveProduct(['products' => [['id' => 'second', 'name' => 'Second', 'edition' => 'pro']]], '');
    issuerCheck(count($settings->get()['products']) === 2, 'Creating a product preserves existing products');
    $automaticKey = $settings->get()['products'][1]['signing_key_id'];
    issuerCheck($automaticKey !== '' && \JOUP\LicenseIssuer\Application\SigningKeys::signer($automaticKey)->publicKey() !== '', 'Product creation automatically generates and assigns a valid key pair');
    $settings->saveProduct(['products' => [['id' => 'second', 'name' => 'Updated', 'edition' => 'pro']]], 'second|pro');
    issuerCheck(count($settings->get()['products']) === 2 && $settings->get()['products'][1]['name'] === 'Updated', 'Editing replaces only the selected product');
    issuerCheck($settings->get()['products'][1]['signing_key_id'] === $automaticKey, 'Normal product edits retain the assigned key');
    issuerReject(fn() => \JOUP\LicenseIssuer\Application\SigningKeys::delete($automaticKey), 'Keys assigned to products cannot be deleted');
    $replacement = \JOUP\LicenseIssuer\Application\SigningKeys::add(['name' => 'Replacement']);
    $settings->assignKey('second|pro', $replacement);
    issuerCheck($settings->get()['products'][1]['signing_key_id'] === $replacement, 'Advanced assignment changes the product key');
    $oldPath = IssuerTestKeyPairs::$keys[$automaticKey]['private_key_path'];
    \JOUP\LicenseIssuer\Application\SigningKeys::delete($automaticKey);
    issuerCheck(!isset(IssuerTestKeyPairs::$keys[$automaticKey]) && !is_file($oldPath), 'Deleting an unassigned key removes its record and private file');
    issuerReject(fn() => $settings->saveProduct(['products' => [['id' => 'first', 'name' => 'Duplicate', 'edition' => 'pro']]], ''), 'Creating a duplicate does not overwrite another product');
} finally {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $item) { $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname()); }
    rmdir($folder);
}
