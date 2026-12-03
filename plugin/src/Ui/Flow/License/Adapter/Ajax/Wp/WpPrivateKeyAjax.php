<?php

/**
 * Require administrator authorization and an explicit nonce-protected POST to reveal a private key.
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 */
declare(strict_types=1);

namespace JOUP\LicenseIssuer\Ui\Flow\License\Adapter\Ajax\Wp;

use JOUP\LicenseIssuer\Ui\Flow\License\Endpoint\Action\KeyDetailAction;
use JOUP\LicenseIssuer\Ui\Flow\License\LicenseIssuerRequest as Request;

/** Private keys are never embedded in the initial page, browser URL or an unauthenticated endpoint. */
final class WpPrivateKeyAjax {
    /** @return void Register the authenticated reveal transport. */
    public static function register(): void {
        \add_action('wp_ajax_' . Request::REVEAL_KEY_ACTION, [self::class, 'handleRequest']);
    }
    /** @return never Return a noncacheable private PEM only after capability, method and nonce validation. */
    public static function handleRequest(): never {
        \nocache_headers();
        if (!\current_user_can('manage_options')) { \wp_send_json_error(['message' => 'You do not have permission to view private keys.'], 403); }
        if (\check_ajax_referer(Request::REVEAL_KEY_ACTION, 'nonce', false) === false) { \wp_send_json_error(['message' => 'This request has expired. Reload the page.'], 403); }
        $method = isset($_SERVER['REQUEST_METHOD']) ? \wp_unslash($_SERVER['REQUEST_METHOD']) : '';
        if ($method !== 'POST') { \wp_send_json_error(['message' => 'Use a POST request.'], 405); }
        $id = isset($_POST[Request::KEY_ID]) ? \wp_unslash($_POST[Request::KEY_ID]) : null;
        try { $pem = (new KeyDetailAction())->reveal($id); }
        catch (\InvalidArgumentException | \RuntimeException $error) { \wp_send_json_error(['message' => $error->getMessage()], 400); }
        \wp_send_json_success(['private_key' => $pem]);
    }
}
