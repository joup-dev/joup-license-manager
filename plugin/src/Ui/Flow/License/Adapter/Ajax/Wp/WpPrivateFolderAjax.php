<?php

/**
 * Restrict server folder browsing to authenticated administrators with a valid nonce.
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 */
declare(strict_types=1);

namespace JOUP\LicenseIssuer\Ui\Flow\License\Adapter\Ajax\Wp;

use JOUP\LicenseIssuer\Ui\Flow\License\Endpoint\Action\PrivateFolderAction;
use JOUP\LicenseIssuer\Ui\Flow\License\LicenseIssuerRequest as Request;

/** Adapt the folder-listing action to authenticated WordPress AJAX only. */
final class WpPrivateFolderAjax {
    /** @return void Register one authenticated endpoint; there is no public AJAX counterpart. */
    public static function register(): void {
        \add_action('wp_ajax_' . Request::FOLDER_ACTION, [self::class, 'handleRequest']);
    }

    /** @return never Verify authorization and nonce before reading any server folders. */
    public static function handleRequest(): never {
        if (!\current_user_can('manage_options')) {
            \wp_send_json_error(['message' => 'You do not have permission to browse server folders.'], 403);
        }
        if (\check_ajax_referer(Request::FOLDER_ACTION, 'nonce', false) === false) {
            \wp_send_json_error(['message' => 'This folder picker has expired. Reload the page.'], 403);
        }
        $method = isset($_SERVER['REQUEST_METHOD']) ? \wp_unslash($_SERVER['REQUEST_METHOD']) : '';
        if ($method !== 'POST') { \wp_send_json_error(['message' => 'Use a POST request.'], 405); }
        $path = isset($_POST[Request::FOLDER_PATH]) ? \wp_unslash($_POST[Request::FOLDER_PATH]) : '';
        try {
            $operation = isset($_POST[Request::FOLDER_OPERATION]) ? \wp_unslash($_POST[Request::FOLDER_OPERATION]) : 'list';
            $action = new PrivateFolderAction();
            $result = match ($operation) {
                'list' => $action->listFolders($path),
                'select' => $action->selectFolder($path),
                'create' => $action->createFolder($path, isset($_POST[Request::FOLDER_NAME]) ? \wp_unslash($_POST[Request::FOLDER_NAME]) : ''),
                default => throw new \InvalidArgumentException('Unsupported folder operation.'),
            };
        } catch (\InvalidArgumentException | \RuntimeException $error) {
            \wp_send_json_error(['message' => $error->getMessage()], 400);
        }
        \wp_send_json_success($result);
    }
}
