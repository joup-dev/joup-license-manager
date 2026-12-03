<?php

/**
 * Exercise private-folder resolution and access errors without changing real options.
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 */
declare(strict_types=1);
require __DIR__ . '/fixtures/bootstrap.php';

use JOUP\LicenseIssuer\Infrastructure\Storage\PrivateFolder;

/** Read isolated test options. */
function get_option(string $name, mixed $default = false): mixed { return $GLOBALS['folder_options'][$name] ?? $default; }
/** Save isolated test options. */
function update_option(string $name, mixed $value, mixed $autoload = null): bool { $GLOBALS['folder_options'][$name] = $value; return true; }

$folder = PrivateFolder::create();
$root = sys_get_temp_dir() . '/joup-private-' . bin2hex(random_bytes(6));
mkdir($root, 0700);
try {
    issuerCheck($folder->status()['writable'] === null, 'An unset private folder has no misleading access indicator');
    $folder->save($root . '/keys');
    issuerCheck(is_dir($root . '/keys') && $folder->status()['writable'] === true, 'Saving creates a readable and writable private folder');
    issuerCheck(is_file($root . '/keys/index.html') && filesize($root . '/keys/index.html') === 0,
        'New private folders contain a blank index.html');
    issuerCheck(is_file($root . '/keys/index.php') && filesize($root . '/keys/index.php') === 0, 'New private folders also contain a blank index.php');
    file_put_contents($root . '/keys/index.php', 'existing PHP index');
    file_put_contents($root . '/keys/index.html', 'existing index');
    $folder->save($root . '/keys');
    issuerCheck(file_get_contents($root . '/keys/index.html') === 'existing index' && file_get_contents($root . '/keys/index.php') === 'existing PHP index', 'Saving an existing folder never overwrites its index');
    mkdir($root . '/keys/folder2');
    mkdir($root . '/keys/folder10');
    file_put_contents($root . '/keys/hidden.pem', 'not a folder');
    $listing = $folder->listFolders($root . '/keys');
    issuerCheck(array_column($listing['folders'], 'name') === ['folder2', 'folder10'], 'Picker returns naturally sorted folders and never lists key files');
    issuerCheck($listing['parent'] === realpath($root), 'Picker supplies the parent folder');
    foreach (['php://input', 'relative/folder', "bad\0path", $root . '/missing'] as $invalid) {
        issuerReject(fn() => $folder->listFolders($invalid), 'Picker rejects invalid or inaccessible paths');
    }
    rmdir($root . '/keys/folder2');
    rmdir($root . '/keys/folder10');
    unlink($root . '/keys/hidden.pem');
    $created = $folder->createFolder($root . '/keys', 'New Folder');
    issuerCheck(is_dir($created['created_path']) && is_file($created['created_path'] . '/index.html') && is_file($created['created_path'] . '/index.php'), 'Picker creates a child with both blank indexes');
    issuerCheck($folder->status()['path'] === realpath($root . '/keys'), 'Creating a folder does not change Private Folder');
    foreach (['', '.', '..', '../outside', 'a/b', 'a\\b', 'a:b', "bad\0name"] as $invalid) {
        issuerReject(fn() => $folder->createFolder($root . '/keys', $invalid), 'Create Folder rejects paths and invalid names');
    }
    issuerReject(fn() => $folder->createFolder($root . '/keys', 'New Folder'), 'Create Folder never overwrites an existing entry');
    unlink($created['created_path'] . '/index.html');
    unlink($created['created_path'] . '/index.php');
    rmdir($created['created_path']);
    $saved = realpath($root . '/keys');
    issuerCheck($folder->resolveFile('sample.pem') === $saved . '/sample.pem', 'Relative key filenames resolve under Private Folder');
    issuerCheck($folder->resolveFile($root . '/external.pem') === $root . '/external.pem', 'Existing absolute key paths remain unchanged');
    foreach (['../outside.pem', 'php://input', "bad\0.pem"] as $invalid) {
        issuerReject(fn() => $folder->resolveFile($invalid), 'Invalid relative key paths are rejected');
    }
    file_put_contents($root . '/blocked', 'file');
    $messages = [];
    set_error_handler(static function(int $level, string $message) use (&$messages): bool { $messages[] = $message; return true; });
    try { issuerReject(fn() => $folder->save($root . '/blocked/child'), 'Folder creation failures return a controlled error'); }
    finally { restore_error_handler(); }
    issuerCheck($messages === [] && $folder->status()['path'] === $saved, 'Creation errors emit no PHP warnings and preserve the saved path');
    unlink($root . '/keys/index.html');
    unlink($root . '/keys/index.php');
    rmdir($root . '/keys');
    issuerCheck($folder->status()['writable'] === false && $folder->status()['error'] !== '', 'Missing saved folders display an access error');
    $home = $folder->status()['home'];
    if ($home !== null && is_writable($home)) {
        $folder->save('~');
        issuerCheck(rtrim($folder->status()['path'], '/\\') === rtrim($home, '/\\'), 'Tilde resolves to the detected PHP account home');
    }
    $folder->save('');
    issuerCheck($folder->status()['path'] === '', 'Clearing the folder removes the default without deleting files');
    issuerReject(fn() => $folder->resolveFile('key.pem'), 'Relative filenames require a configured private folder');
} finally {
    foreach (['folder2', 'folder10'] as $child) { if (is_dir($root . '/keys/' . $child)) { rmdir($root . '/keys/' . $child); } }
    if (is_file($root . '/keys/hidden.pem')) { unlink($root . '/keys/hidden.pem'); }
    if (is_file($root . '/keys/index.html')) { unlink($root . '/keys/index.html'); }
    if (is_file($root . '/keys/index.php')) { unlink($root . '/keys/index.php'); }
    if (is_dir($root . '/keys')) { rmdir($root . '/keys'); }
    if (is_file($root . '/blocked')) { unlink($root . '/blocked'); }
    rmdir($root);
}
