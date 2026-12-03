<?php

/**
 * Verify the folder-picker transport refuses unauthorized requests before directory access.
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 */
declare(strict_types=1);
require __DIR__ . '/fixtures/bootstrap.php';
use JOUP\LicenseIssuer\Ui\Flow\License\Adapter\Ajax\Wp\WpPrivateFolderAjax;
use JOUP\LicenseIssuer\Ui\Flow\License\LicenseIssuerRequest as Request;

/** Capture WordPress's terminal JSON response without ending the test process. */
final class FolderResponse extends Exception {
    /** Preserve the response for assertions. */
    public function __construct(public array $payload, public int $status, public bool $success) { parent::__construct('JSON response'); }
}
/** Check only the required administrator capability. */
function current_user_can(string $capability): bool { return ($GLOBALS['folder_admin'] ?? false) && $capability === 'manage_options'; }
/** Simulate a nonce check independently from capabilities. */
function check_ajax_referer($action, $field, $die): bool { $GLOBALS['nonce_checks'] = ($GLOBALS['nonce_checks'] ?? 0) + 1; return $GLOBALS['folder_nonce'] ?? false; }
/** Capture authenticated endpoint registration. */
function add_action($name, $callback): void { $GLOBALS['folder_hooks'][$name] = $callback; }
/** Capture a JSON failure before any response reaches a browser. */
function wp_send_json_error(array $data, int $status): never { throw new FolderResponse($data, $status, false); }
/** Capture a successful JSON listing. */
function wp_send_json_success(array $data): never { throw new FolderResponse($data, 200, true); }
/** Unslash request transport exactly once. */
function wp_unslash($value): mixed { return is_string($value) ? stripslashes($value) : $value; }
/** Read an unset private-folder option for fixture browsing. */
function get_option($name, $default = false): mixed { return $GLOBALS['picker_options'][$name] ?? $default; }
/** Save only isolated options during selection tests. */
function update_option($name, $value, $autoload = null): bool { $GLOBALS['picker_options'][$name] = $value; return true; }
/** Invoke the real adapter and capture its terminal response. */
function folderResponse(): FolderResponse {
    try { WpPrivateFolderAjax::handleRequest(); } catch (FolderResponse $response) { return $response; }
    throw new RuntimeException('No JSON response.');
}
WpPrivateFolderAjax::register();
issuerCheck(array_keys($GLOBALS['folder_hooks']) === ['wp_ajax_' . Request::FOLDER_ACTION], 'Folder browsing registers no unauthenticated endpoint');
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = [Request::FOLDER_PATH => sys_get_temp_dir()];
issuerCheck(folderResponse()->status === 403 && empty($GLOBALS['nonce_checks']), 'Unauthorized users are rejected before nonce or filesystem checks');
$GLOBALS['folder_admin'] = true;
issuerCheck(folderResponse()->status === 403, 'An administrator still needs a valid nonce');
$GLOBALS['folder_nonce'] = true;
$_SERVER['REQUEST_METHOD'] = 'GET';
issuerCheck(folderResponse()->status === 405, 'The picker accepts POST only');
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = [Request::FOLDER_PATH => []];
issuerCheck(folderResponse()->status === 400, 'Array paths are rejected');
$_POST = [Request::FOLDER_PATH => sys_get_temp_dir()];
$response = folderResponse();
issuerCheck($response->success && isset($response->payload['folders'], $response->payload['path']), 'Authorized requests return directory metadata');

$root = sys_get_temp_dir() . '/joup-picker-create-' . bin2hex(random_bytes(6));
mkdir($root,0700);
try {
    $_POST = [Request::FOLDER_PATH => $root, Request::FOLDER_OPERATION => 'create', Request::FOLDER_NAME => 'Child'];
    $GLOBALS['folder_nonce'] = false;
    issuerCheck(folderResponse()->status === 403 && !file_exists($root . '/Child'), 'Folder creation requires the same valid administrator nonce');
    $GLOBALS['folder_nonce'] = true;
    $response = folderResponse();
    issuerCheck($response->success && is_dir($root . '/Child') && $response->payload['created_path'] === realpath($root) . '/Child', 'Authenticated creation returns the new child and refreshed listing');
    $_POST = [Request::FOLDER_PATH => $root . '/Child', Request::FOLDER_OPERATION => 'select'];
    $selection = folderResponse();
    issuerCheck($selection->success && $selection->payload['path'] === realpath($root . '/Child')
        && get_option('joup_license_private_folder') === $selection->payload['path'], 'Select Folder saves the setting immediately');
    $_POST[Request::FOLDER_PATH] = $root . '/missing';
    issuerCheck(folderResponse()->status === 400 && get_option('joup_license_private_folder') === $selection->payload['path'],
        'Failed selection preserves the saved folder');
    $_POST = [Request::FOLDER_PATH => $root, Request::FOLDER_OPERATION => 'create', Request::FOLDER_NAME => '../outside'];
    issuerCheck(folderResponse()->status === 400, 'AJAX creation rejects directory traversal');
} finally {
    foreach (['index.html','index.php'] as $index) { if (is_file($root . '/Child/' . $index)) { unlink($root . '/Child/' . $index); } }
    if (is_dir($root . '/Child')) { rmdir($root . '/Child'); }
    rmdir($root);
}
