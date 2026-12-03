<?php

/**
 * Verify private PEM is absent initially and only disclosed through authorized reveal.
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 */
declare(strict_types=1);
require __DIR__ . '/fixtures/bootstrap.php';

use JOUP\LicenseIssuer\Ui\Flow\License\Adapter\Ajax\Wp\WpPrivateKeyAjax;
use JOUP\LicenseIssuer\Ui\Flow\License\Endpoint\Action\KeyDetailAction;
use JOUP\LicenseIssuer\Ui\Flow\License\Endpoint\Render\Keys\KeyDetailView;
use JOUP\LicenseIssuer\Ui\Flow\License\LicenseIssuerRequest as Request;

/** Capture WordPress's terminal response without ending the test. */
final class KeyDetailResponse extends Exception {
    /** Preserve only in-memory response data for assertions; never print private contents. */
    public function __construct(public array $data, public int $status) { parent::__construct('JSON'); }
}
/** Require the administrator capability. */
function current_user_can($capability): bool { return ($GLOBALS['key_admin'] ?? false) && $capability === 'manage_options'; }
/** Simulate nonce verification independently of authorization. */
function check_ajax_referer($action, $key, $die): bool { return $GLOBALS['key_nonce'] ?? false; }
/** Record response cache protection. */
function nocache_headers(): void { $GLOBALS['key_nocache'] = true; }
/** Capture authenticated hook registration. */
function add_action($name, $callback): void { $GLOBALS['key_hooks'][$name] = $callback; }
/** Unslash the request at the WordPress boundary. */
function wp_unslash($value): mixed { return is_string($value) ? stripslashes($value) : $value; }
/** Capture denied or invalid reveal requests. */
function wp_send_json_error($data, $status): never { throw new KeyDetailResponse($data, $status); }
/** Capture the private response in memory only. */
function wp_send_json_success($data): never { throw new KeyDetailResponse($data, 200); }
/** Invoke the adapter without terminating the test process. */
function revealKeyResponse(): KeyDetailResponse {
    try { WpPrivateKeyAjax::handleRequest(); } catch (KeyDetailResponse $response) { return $response; }
    throw new RuntimeException('Missing response');
}

[$folder, $path, $public] = issuerTestKey();
try {
    $id = issuerTestKeyId($path);
    $action = new KeyDetailAction();
    $detail = $action->get($id);
    ob_start();
    (new KeyDetailView('/settings', ['ajax' => '/ajax', 'nonce' => 'trusted']))->handleRenderOutput($detail);
    $html = ob_get_clean();
    issuerCheck(str_contains($html, 'Hidden') && str_contains($html, 'Click to view') && str_contains($html, 'rows="15"')
        && !str_contains($html, 'BEGIN PRIVATE KEY'), 'Initial key detail HTML contains a cover and public key but no private PEM');
    issuerCheck(str_contains($html, 'Products Using This Key') && !str_contains($html, 'Licenses Using This Key'), 'Key detail shows products instead of license history');
    WpPrivateKeyAjax::register();
    issuerCheck(array_keys($GLOBALS['key_hooks']) === ['wp_ajax_' . Request::REVEAL_KEY_ACTION], 'Private reveal has no unauthenticated endpoint');
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_POST = [Request::KEY_ID => $id];
    issuerCheck(revealKeyResponse()->status === 403, 'Non-administrators cannot reveal a private key');
    $GLOBALS['key_admin'] = true;
    issuerCheck(revealKeyResponse()->status === 403, 'An administrator must also provide a valid nonce');
    $GLOBALS['key_nonce'] = true;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    issuerCheck(revealKeyResponse()->status === 405, 'Private reveal requires POST');
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $response = revealKeyResponse();
    $private = openssl_pkey_get_private($response->data['private_key']);
    issuerCheck($response->status === 200 && openssl_pkey_get_details($private)['key'] === $public && $GLOBALS['key_nocache'],
        'Explicit authorized reveal returns the matching private PEM with cache protection');
    $_POST = [Request::KEY_ID => '../invalid'];
    issuerCheck(revealKeyResponse()->status === 400, 'Invalid key identifiers cannot be used as file paths');
} finally { unlink($path); rmdir($folder); }
