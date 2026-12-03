<?php

/**
 * Verify generated and imported private keys stay in protected files across folder changes.
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 */
declare(strict_types=1);
require __DIR__ . '/fixtures/bootstrap.php';

use JOUP\LicenseIssuer\Application\SigningKeys;
use JOUP\LicenseIssuer\Infrastructure\Storage\PrivateFolder;

/** Read only isolated folder configuration. */
function get_option(string $name, mixed $default = false): mixed { return $GLOBALS['key_options'][$name] ?? $default; }
/** Persist only isolated folder configuration. */
function update_option(string $name, mixed $value, mixed $autoload = null): bool { $GLOBALS['key_options'][$name] = $value; return true; }
/** Return an isolated WordPress uploads location. */
function wp_upload_dir(): array { return ['basedir' => $GLOBALS['test_uploads'], 'error' => false]; }

$root = sys_get_temp_dir() . '/joup-key-files-' . bin2hex(random_bytes(6));
mkdir($root,0700);
$GLOBALS['test_uploads'] = $root . '/uploads';
try {
    $folder = PrivateFolder::create();
    $folder->initialize();
    issuerCheck(str_ends_with($folder->status()['path'], '/uploads/joup-licenses'), 'Initial folder defaults under WordPress uploads');
    $example = SigningKeys::ensureExample();
    $record = IssuerTestKeyPairs::$keys[$example];
    $public = $record['public_key'];
    issuerCheck(str_contains($record['private_key_path'], '/sample/') && is_file(dirname($record['private_key_path']) . '/index.html') && is_file(dirname($record['private_key_path']) . '/index.php'),
        'The shared sample pair lives under sample with both blank index files');
    issuerCheck(str_starts_with(file_get_contents($record['private_key_path']), "<?php exit; ?>\n")
        && !isset($record['private_key']) && !isset($record['source']), 'Database records contain no private material');
    issuerCheck(SigningKeys::ensureExample() === $example && IssuerTestKeyPairs::$keys[$example] === $record,
        'Repeated initialization preserves the sample key and filename');
    if (PHP_OS_FAMILY !== 'Windows') {
        issuerCheck((fileperms($record['private_key_path']) & 0777) === 0600, 'Generated private files have owner-only permissions');
    }
    $pem = substr(file_get_contents($record['private_key_path']), strlen("<?php exit; ?>\n"));
    $imported = SigningKeys::add(['name' => 'Imported', 'private_key' => $pem]);
    issuerCheck(IssuerTestKeyPairs::$keys[$imported]['public_key'] === $public
        && IssuerTestKeyPairs::$keys[$imported]['private_key_path'] !== $record['private_key_path'],
        'Import derives the matching public key and uses another random filename');
    $folder->save($root . '/changed');
    $folder->initialize();
    $new = SigningKeys::add(['name' => 'New location']);
    issuerCheck(str_contains(IssuerTestKeyPairs::$keys[$new]['private_key_path'], '/changed/'), 'New keys use the selected private folder');
    issuerCheck(openssl_verify('old key', SigningKeys::signer($example)->sign('old key'), $public, OPENSSL_ALGO_SHA256) === 1,
        'Changing folders leaves existing keys usable at their original paths');
    $before = glob($root . '/changed/*.php');
    issuerReject(fn() => SigningKeys::add(['name' => 'Duplicate'], $example), 'Existing named keys cannot be overwritten');
    issuerCheck(glob($root . '/changed/*.php') === $before, 'Failed metadata saves remove their newly created orphan file');
    issuerReject(fn() => SigningKeys::add(['name' => 'Invalid', 'private_key' => 'not PEM']), 'Invalid imports fail before saving a file');
} finally {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $item) { $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname()); }
    rmdir($root);
}
