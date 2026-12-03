<?php

/**
 * Joup License Issuer
 *
 * Verify configurable products, key pairing and fixed-term authenticated requests.
 *
 * File: products.php
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */
declare(strict_types=1);

require __DIR__ . '/fixtures/bootstrap.php';
require dirname(__DIR__, 2) . '/joup-queue/plugin/vendor/autoload.php';

use JOUP\LicenseIssuer\Application\Dto\LicenseProductDto;
use JOUP\LicenseIssuer\Application\Settings\LicenseIssuerSettings;
use JOUP\LicenseIssuer\Client\LicenseVerifier;
use JOUP\LicenseIssuer\Ui\Flow\License\Endpoint\Action\LicenseIssuerAction;
use JOUP\Queue\Server\Application\Licensing\JobQueueLicenseVerifier;

/**
 * Request configured fixture products using explicit verified token scope.
 */
function requestProductLicense(LicenseIssuerAction $action, array $input): \JOUP\LicenseIssuer\Application\Dto\IssuedLicenseDto {
    return $action->handleLicenseRequest($input, ['joup-queue|pro', 'other-plugin|enterprise']);
}

[$folder, $path, $public] = issuerTestKey();
[$otherFolder, $otherPath, $otherPublic] = issuerTestKey();
try {
    $settings = new LicenseIssuerSettings();
    $profiles = [
        ['id' => 'joup-queue', 'name' => 'Joup JobQueue', 'edition' => 'pro', 'signing_key_id' => issuerTestKeyId($path),
            'period_days' => 30, 'version_min' => '27.0.0', 'version_max' => '27.9.9'],
        ['id' => 'other-plugin', 'name' => 'Other Plugin', 'edition' => 'enterprise', 'signing_key_id' => issuerTestKeyId($otherPath),
            'period_days' => 10, 'version_min' => '2.0.0', 'version_max' => '2.0.1'],
    ];
    $normalized = $settings->sanitize(['products' => $profiles]);
    issuerCheck(trim(IssuerTestKeyPairs::$keys[issuerTestKeyId($otherPath)]['public_key']) === trim($otherPublic), 'Blank public keys are derived from the configured private key on save');
    IssuerTestProducts::$configuration = $normalized;
    $action = new LicenseIssuerAction($settings);
    $scopes = ['joup-queue|pro', 'other-plugin|enterprise'];
    $queue = requestProductLicense($action, ['product' => 'joup-queue', 'edition' => 'pro', 'customer' => 'Buyer', 'version' => '27.0.1']);
    $manual = $action->handleActionRequest(['product' => 'joup-queue', 'edition' => 'pro', 'starts' => '2028-02-29']);
    issuerCheck($manual->expires === '20280329', 'Manual issuance derives expiry from Start Date and the configured 30-day period');
    foreach (['expires' => '20991231', 'license_id' => 'chosen-id'] as $field => $value) {
        issuerReject(fn() => $action->handleActionRequest(['product' => 'joup-queue', $field => $value]), 'Manual requests cannot override calculated expiry or generated IDs');
        issuerReject(fn() => requestProductLicense($action, ['product' => 'joup-queue', $field => $value]), 'Customer API cannot override calculated expiry or generated IDs');
    }
    $today = new DateTimeImmutable('today', new DateTimeZone('UTC'));
    issuerCheck($queue->starts === $today->format('Ymd') && $queue->expires === $today->modify('+29 days')->format('Ymd'),
        'Requests receive exactly the configured inclusive period, beginning today in UTC');
    issuerCheck((new LicenseVerifier($public, 'joup-queue', 'pro', '27.0.1'))->verify($queue->license)->isValid(), 'Portable customer verifier accepts configured dates and version bounds');
    issuerCheck((new LicenseVerifier($public, 'joup-queue', 'pro', '28.0.0'))->verify($queue->license)->status === 'Version Not Licensed', 'Portable verifier rejects out-of-range installed software');
    issuerCheck((new JobQueueLicenseVerifier($public))->verify($queue->license, null, '27.0.1')->isValid()
        && !(new JobQueueLicenseVerifier($public))->verify($queue->license, null, '28.0.0')->isValid(), 'Joup JobQueue enforces newly signed version bounds without depending on the issuer');
    issuerCheck((new LicenseVerifier($public, 'joup-queue', 'pro', '27.0.0'))->verify($queue->license)->isValid()
        && !(new LicenseVerifier($public, 'joup-queue', 'pro', '27.9.9'))->verify($queue->license)->isValid(),
        'New licenses include the minimum and exclude the exact maximum');
    issuerCheck((new JobQueueLicenseVerifier($public))->verify($queue->license, null, '27.0.0')->isValid()
        && !(new JobQueueLicenseVerifier($public))->verify($queue->license, null, '27.9.9')->isValid(),
        'Joup JobQueue applies the same exact boundary rules');
    issuerCheck(LicenseProductDto::fromArray(['id' => 'lower-only', 'name' => 'Lower only', 'edition' => 'pro', 'version_min' => '3.0.0'])->allowsVersion('100.0.0')
        && LicenseProductDto::fromArray(['id' => 'upper-only', 'name' => 'Upper only', 'edition' => 'pro', 'version_max' => '4.0.0'])->allowsVersion('1.0.0'),
        'Blank version fields impose no limit at that boundary');
    $other = requestProductLicense($action, ['product' => 'other-plugin', 'edition' => 'enterprise', 'version' => '2.0.0']);
    issuerCheck((new LicenseVerifier($otherPublic, 'other-plugin', 'enterprise', '2.0.0'))->verify($other->license)->isValid(), 'A second product uses its own edition, version range and key pair');
    issuerCheck(!(new LicenseVerifier($public, 'other-plugin', 'enterprise', '2.0.0'))->verify($other->license)->isValid()
        && !(new LicenseVerifier($otherPublic, 'joup-queue', 'pro', '2.0.0'))->verify($other->license)->isValid(), 'Keys and product/edition identities cannot be substituted between products');
    $future = $action->handleActionRequest(['product' => 'joup-queue', 'edition' => 'pro', 'starts' => '2099-01-01']);
    issuerCheck((new LicenseVerifier($public, 'joup-queue', 'pro', '27.0.1'))->verify($future->license, new DateTimeImmutable('2098-12-31'))->status === 'Not Active'
        && (new LicenseVerifier($public, 'joup-queue', 'pro', '27.0.1'))->verify($future->license, new DateTimeImmutable('2099-01-30 23:59:59', new DateTimeZone('UTC')))->isValid()
        && (new LicenseVerifier($public, 'joup-queue', 'pro', '27.0.1'))->verify($future->license, new DateTimeImmutable('2099-01-31'))->status === 'Expired', 'Portable verifier enforces start and inclusive expiry boundaries');
    issuerCheck((new JobQueueLicenseVerifier($public))->verify($future->license, new DateTimeImmutable('2098-12-31'), '27.0.1')->status === 'Not Active', 'Joup JobQueue does not enable future licenses early');
    foreach (['expires' => '20991231', 'starts' => '20990101', 'period_days' => '999', 'version_min' => '0', 'private_key_path' => $otherPath, 'public_key' => $otherPublic] as $field => $value) {
        issuerReject(fn() => requestProductLicense($action, ['product' => 'joup-queue', $field => $value]), 'Requesters cannot override publisher license terms or keys');
    }
    issuerReject(fn() => requestProductLicense($action, ['product' => 'other-plugin', 'version' => '2.0.1']), 'Exact version entitlements reject a different requested software version');
    issuerReject(fn() => $settings->sanitize(['products' => [$profiles[0], $profiles[0]]]), 'Duplicate product/edition combinations are rejected');
    $mismatch = $profiles[0];
    $mismatch['signing_key_id'] = 'missing-key';
    issuerReject(fn() => $settings->sanitize(['products' => [$mismatch]]), 'Supplied public and private keys must match');
    foreach ([['version_min' => '3.0', 'version_max' => '2.0'], ['period_days' => 0], ['period_days' => 3651], ['id' => 'bad product'], ['version_min' => '>=1']] as $invalid) {
        issuerReject(fn() => $settings->sanitize(['products' => [array_replace($profiles[0], $invalid)]]), 'Invalid product identity, period or version ranges are rejected');
    }
    $twoEditions = $profiles;
    $twoEditions[] = array_replace($profiles[0], ['edition' => 'enterprise']);
    IssuerTestProducts::$configuration = $settings->sanitize(['products' => $twoEditions]);
    issuerReject(fn() => requestProductLicense($action, ['product' => 'joup-queue']), 'An edition is required when multiple editions exist');
    issuerCheck($settings->sanitize(['products' => '']) === ['products' => []], 'Removing every product saves an empty catalog');
} finally {
    unlink($path);
    rmdir($folder);
    unlink($otherPath);
    rmdir($otherFolder);
}
