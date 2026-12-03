<?php

/**
 * Verify sample policies, descriptions and immutable issuance records.
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 */
declare(strict_types=1);

require __DIR__ . '/fixtures/bootstrap.php';
require dirname(__DIR__) . '/plugin/src/Infrastructure/Persistence/Wp/Install/CurrentSchema/seed/joup_license_product.php';

use JOUP\LicenseIssuer\Application\Settings\LicenseIssuerSettings;
use JOUP\LicenseIssuer\Client\LicenseVerifier;
use function JOUP\LicenseIssuer\Infrastructure\Persistence\Wp\Install\CurrentSchema\Seed\joup_license_product;
use JOUP\LicenseIssuer\Ui\Flow\License\Endpoint\Action\LicenseIssuerAction;

[$folder, $path, $public] = issuerTestKey();
try {
    $settings = new LicenseIssuerSettings();
    $samples = joup_license_product();
    issuerCheck(count($samples) === 3 && count(array_unique(array_column($samples, 'mode'))) === 3,
        'Samples illustrate all three licensing modes');
    foreach ($samples as &$sample) {
        issuerCheck($sample['description'] !== '' && $sample['signing_key_id'] === 'example',
            'Samples have descriptions and contain no signing keys');
        $sample['signing_key_id'] = issuerTestKeyId($path);
    }
    unset($sample);
    $settings->save(['products' => $samples]);
    issuerCheck($settings->get()['products'][0]['description'] === $samples[0]['description'],
        'Product descriptions survive persistence');
    $action = new LicenseIssuerAction($settings);
    $scope = array_map(static fn(array $p): string => $p['id'] . '|pro', $samples);
    foreach ($samples as $sample) {
        $license = $action->handleLicenseRequest(['product' => $sample['id'], 'edition' => 'pro'], $scope);
        $v3 = new LicenseVerifier($public, $sample['id'], 'pro', '3.99.99');
        $v4 = new LicenseVerifier($public, $sample['id'], 'pro', '4.0.0');
        issuerCheck($v3->verify($license->license)->isValid(), 'Sample issues a valid Version 3 license');
        issuerCheck($v4->verify($license->license)->isValid() === ($sample['mode'] === 'time_locked'),
            'Only Time Locked licenses allow Version 4');
        $future = new DateTimeImmutable('2100-01-01', new DateTimeZone('UTC'));
        issuerCheck($v3->verify($license->license, $future)->isValid() === ($sample['mode'] === 'version_locked'),
            'Only Version Locked licenses remain valid without expiration');
        issuerCheck(($license->expires === '') === ($sample['mode'] === 'version_locked'),
            'Lifetime licenses carry an explicit mode and no expiry');
    }
    issuerCheck(count(IssuerTestLicenses::$issued) === 3, 'Each issued license is recorded separately from its product');
    $original = IssuerTestLicenses::$issued[0]->license;
    $settings->save(['products' => []]);
    issuerCheck(IssuerTestLicenses::$issued[0]->license === $original,
        'Changing the product catalog preserves previously issued licenses');
    $invalid = $samples[0];
    $invalid['mode'] = 'time_locked';
    issuerReject(fn() => $settings->save(['products' => [$invalid]]), 'Time Locked products cannot silently retain version restrictions');
} finally {
    unlink($path);
    rmdir($folder);
}
