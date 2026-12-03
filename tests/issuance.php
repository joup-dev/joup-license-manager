<?php

/**
 * Joup License Issuer
 *
 * Verify shared issuance, local key handling and compatibility with Joup Queue.
 *
 * File: issuance.php
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */
declare(strict_types=1);

require __DIR__ . '/fixtures/bootstrap.php';
require dirname(__DIR__, 2) . '/joup-queue/plugin/vendor/autoload.php';

use JOUP\LicenseIssuer\Application\Settings\LicenseIssuerSettings;
use JOUP\LicenseIssuer\Ui\Flow\License\Endpoint\Action\LicenseIssuerAction;
use JOUP\LicenseIssuer\Ui\Flow\License\LicenseIssuerRequest;
use JOUP\LicenseIssuer\Infrastructure\Signing\SigningKey;
use JOUP\Queue\Server\Application\Licensing\JobQueueLicenseVerifier;

[$folder, $path, $public] = issuerTestKey();
try {
    $settings = new LicenseIssuerSettings();
    issuerCheck($settings->get()['products'] === [], 'New installs require explicit signing configuration');
    foreach (['https://example.test/key', 'php://filter', 'relative.pem', "\0bad"] as $bad) {
        issuerReject(fn() => $settings->sanitize(['products' => [['id' => 'joup-queue', 'name' => 'Joup JobQueue', 'edition' => 'pro', 'private_key_path' => $bad]]]), 'Nonlocal or malformed key paths are rejected');
    }
    IssuerTestProducts::$configuration = $settings->sanitize(['products' => [['id' => 'joup-queue', 'name' => 'Joup JobQueue', 'edition' => 'pro', 'signing_key_id' => issuerTestKeyId($path)]]]);
    $action = new LicenseIssuerAction($settings);
    $expires = (new DateTimeImmutable('today', new DateTimeZone('UTC')))->modify('+364 days')->format('Y-m-d');
    $result = $action->handleActionRequest(['customer' => 'Test Customer']);
    $verified = (new JobQueueLicenseVerifier($public))->verify($result->license);
    issuerCheck($verified->isValid() && $verified->customer === 'Test Customer' && strlen($verified->licenseId) === 32
        && $verified->expiresOn === $expires, 'Generated licenses verify in the actual Joup JobQueue verifier');
    $next = $action->handleActionRequest([]);
    $another = $action->handleActionRequest([]);
    issuerCheck($next->licenseId !== $another->licenseId && strlen($next->licenseId) === 32, 'Omitted IDs generate distinct identifiers');
    issuerCheck($result->toArray()['product'] === 'joup-queue' && $result->toArray()['edition'] === 'pro'
        && !str_contains(json_encode($result->toArray()), 'PRIVATE KEY'), 'Responses contain public claims only');
    foreach ([['expires' => '20000101'], ['expires' => '20270230'], ['expires' => []], ['expires' => $expires, 'customer' => null],
        ['expires' => $expires, 'private_key_path' => $path], ['expires' => $expires, 'product' => 'other'],
        ['expires' => $expires, 'customer' => str_repeat('x', 256)], ['expires' => $expires, 'license_id' => str_repeat('x', 129)],
        ['expires' => $expires, 'license_id' => []]] as $invalid) {
        issuerReject(fn() => $action->handleActionRequest($invalid), 'Invalid claims and caller-controlled signing configuration are rejected');
    }
    $pem = file_get_contents($path);
    foreach (["<?php exit; ?>\n", "<?php exit; ?>\r\n"] as $prefix) {
        file_put_contents($folder . '/protected.php', $prefix . $pem);
        $signature = SigningKey::create($folder . '/protected.php')->sign('guarded file');
        issuerCheck(openssl_verify('guarded file', $signature, $public, OPENSSL_ALGO_SHA256) === 1,
            'PHP-protected private keys sign without executing their exit guard');
    }
    $marker = $folder . '/executed';
    file_put_contents($folder . '/unsafe.php', '<?php file_put_contents(' . var_export($marker, true) . ', "executed"); ?>' . "\n" . $pem);
    issuerReject(fn() => SigningKey::create($folder . '/unsafe.php')->sign('no execution'), 'Unrecognized PHP wrappers are rejected');
    issuerCheck(!file_exists($marker), 'Key files are never executed');
    file_put_contents($folder . '/bare.php', $pem);
    issuerReject(fn() => SigningKey::create($folder . '/bare.php')->sign('bare PHP'), 'PHP filenames require the fixed guard');
    issuerReject(fn() => SigningKey::create($folder . '/missing.pem')->sign('message'), 'Unreadable keys fail without generating a license');
    file_put_contents($folder . '/invalid.pem', 'not a private key');
    issuerReject(fn() => SigningKey::create($folder . '/invalid.pem')->sign('message'), 'Invalid PEM does not grant signing ability');
    $small = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 1024]);
    openssl_pkey_export($small, $pem);
    file_put_contents($folder . '/small.pem', $pem);
    issuerReject(fn() => SigningKey::create($folder . '/small.pem')->sign('message'), 'Weak RSA keys are rejected');
} finally {
    foreach (glob($folder . '/*') as $file) {
        unlink($file);
    }
    rmdir($folder);
}
