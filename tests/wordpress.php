<?php

/**
 * Exercise product and license storage, REST dispatch and client renewal on isolated tables.
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 */
declare(strict_types=1);

if (!function_exists('rest_do_request')) {
    throw new RuntimeException('Run through wp --skip-plugins --skip-themes eval with require.');
}
require_once WP_PLUGIN_DIR . '/joup-license-manager/joup-license-manager.php';
require_once WP_PLUGIN_DIR . '/joup-job-queue/vendor/autoload.php';
require_once WP_PLUGIN_DIR . '/joup-license-manager/src/Infrastructure/Persistence/Wp/Install/CurrentSchema/tables/joup_license_product.php';
require_once WP_PLUGIN_DIR . '/joup-license-manager/src/Infrastructure/Persistence/Wp/Install/CurrentSchema/tables/joup_license.php';
require_once WP_PLUGIN_DIR . '/joup-license-manager/src/Infrastructure/Persistence/Wp/Install/CurrentSchema/tables/joup_license_key_pair.php';
require_once WP_PLUGIN_DIR . '/joup-license-manager/src/Infrastructure/Persistence/Wp/Install/CurrentSchema/seed/joup_license_product.php';

use JOUP\LicenseIssuer\Application\ApiTokens;
use JOUP\LicenseIssuer\Application\Settings\LicenseIssuerSettings;
use JOUP\LicenseIssuer\Client\LicenseClient;
use JOUP\LicenseIssuer\Client\LicenseVerifier;
use JOUP\LicenseIssuer\Infrastructure\Persistence\Products\Products;
use JOUP\LicenseIssuer\Infrastructure\Persistence\Wp\Install\CurrentSchema;

/** Assert a real WordPress integration contract. */
function checkWordPressIssuer(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
    echo 'PASS: ' . $message . PHP_EOL;
}

/** Dispatch authenticated JSON locally without contacting a remote server. */
function requestWordPressIssuer(string $route, array $claims, string $access = ''): WP_REST_Response {
    $request = new WP_REST_Request('POST', '/joup-license-issuer/v1' . $route);
    $request->set_header('Content-Type', 'application/json');
    if ($access !== '') {
        $request->set_header('Authorization', 'Bearer ' . $access);
    }
    $request->set_body(wp_json_encode($claims));
    return rest_do_request($request);
}

global $wpdb;
$previousUser = get_current_user_id();
$previousPrefix = $wpdb->prefix;
$previousHttps = $_SERVER['HTTPS'] ?? null;
$previousPost = $_POST;
$previousRequest = $_REQUEST;
$previousMethod = $_SERVER['REQUEST_METHOD'] ?? null;
$folder = sys_get_temp_dir() . '/issuer-wordpress-' . bin2hex(random_bytes(6));
mkdir($folder, 0700);
$path = $folder . '/private.pem';
$key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
openssl_pkey_export($key, $pem);
file_put_contents($path, $pem);
chmod($path, 0600);
$public = openssl_pkey_get_details($key)['key'];
$clientIds = [];
$createdKeyPaths = [];
$clientOption = 'joup_license_test_' . bin2hex(random_bytes(6));
$http = null;
$wpdb->prefix .= 'license_test_' . bin2hex(random_bytes(4)) . '_';
try {
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    CurrentSchema\Tables\joup_license_key_pair();
    CurrentSchema\Tables\joup_license_product();
    CurrentSchema\Tables\joup_license();
    $keys = \JOUP\LicenseIssuer\Infrastructure\Persistence\KeyPairs\KeyPairs::create();
    $exampleId = \JOUP\LicenseIssuer\Application\SigningKeys::ensureExample();
    $createdKeyPaths[] = $keys->get($exampleId)['private_key_path'];
    $examplePublic = \JOUP\LicenseIssuer\Application\SigningKeys::signer($exampleId)->publicKey();
    checkWordPressIssuer(\JOUP\LicenseIssuer\Application\SigningKeys::ensureExample() === $exampleId
        && \JOUP\LicenseIssuer\Application\SigningKeys::signer($exampleId)->publicKey() === $examplePublic,
        'Repeated example setup preserves the same key pair');
    $otherId = \JOUP\LicenseIssuer\Application\SigningKeys::add(['name' => 'Another installation example', 'private_key' => '']);
    $createdKeyPaths[] = $keys->get($otherId)['private_key_path'];
    checkWordPressIssuer(\JOUP\LicenseIssuer\Application\SigningKeys::signer($otherId)->publicKey() !== $examplePublic,
        'Separately generated file pairs are distinct');
    $example = $keys->get($exampleId);
    checkWordPressIssuer(is_file($example['private_key_path']) && str_ends_with($example['private_key_path'], '.php')
        && str_starts_with(file_get_contents($example['private_key_path']), "<?php exit; ?>\n"),
        'Generated private files have random PHP names and the exit guard');
    checkWordPressIssuer(!array_key_exists('private_key', $example) && !array_key_exists('source', $example),
        'Key records store no private key or database-storage source');
    $fileId = \JOUP\LicenseIssuer\Application\SigningKeys::add(['name' => 'Fixture file key', 'private_key_path' => $path]);
    $samples = CurrentSchema\Seed\joup_license_product();
    foreach ($samples as &$sample) { $sample['signing_key_id'] = $fileId; }
    unset($sample);
    $settings = new LicenseIssuerSettings();
    $settings->save(['products' => $samples]);
    checkWordPressIssuer(count(Products::create()->all()) === 3, 'Real tables persist all sample products and descriptions');
    $_SERVER['HTTPS'] = 'on';
    wp_set_current_user(0);
    checkWordPressIssuer(requestWordPressIssuer('/requests', ['product' => 'sample-version'])->get_status() === 401,
        'WordPress rejects unauthenticated license requests');
    $tokens = ApiTokens::create();
    $credentials = $tokens->issue('Disposable integration client', ['sample-version|pro']);
    $clientIds[] = $credentials['client_id'];
    $issued = requestWordPressIssuer('/requests', ['product' => 'sample-version'], $credentials['access_token']);
    checkWordPressIssuer($issued->get_status() === 201 && $issued->get_data()['expires'] === '',
        'Bearer API issues non-expiring Version Locked licenses');
    $verifier = new LicenseVerifier($public, 'sample-version', 'pro', '3.99.99');
    checkWordPressIssuer($verifier->verify($issued->get_data()['license'], new DateTimeImmutable('2100-01-01'))->isValid(),
        'Real issued lifetime licenses verify offline without a date limit');
    checkWordPressIssuer(requestWordPressIssuer('/requests', ['product' => 'sample-time'], $credentials['access_token'])->get_status() === 403,
        'Product scope prevents issuance of another configured product');
    $refreshed = requestWordPressIssuer('/token', ['client_id' => $credentials['client_id'], 'refresh_token' => $credentials['refresh_token']]);
    checkWordPressIssuer($refreshed->get_status() === 200, 'WordPress renews access without a user login');
    checkWordPressIssuer(requestWordPressIssuer('/token', ['client_id' => $credentials['client_id'], 'refresh_token' => str_repeat('0', 64)])->get_status() === 401,
        'Incorrect refresh credentials are rejected');
    $http = static function ($pre, array $args, string $url) {
        if (!str_starts_with($url, 'https://issuer.example.invalid/wp-json/joup-license-issuer/v1/')) {
            return $pre;
        }
        $route = substr(parse_url($url, PHP_URL_PATH), strlen('/wp-json/joup-license-issuer/v1'));
        $response = requestWordPressIssuer($route, json_decode($args['body'], true),
            isset($args['headers']['Authorization']) ? substr($args['headers']['Authorization'], 7) : '');
        return ['headers' => [], 'body' => wp_json_encode($response->get_data()), 'response' => ['code' => $response->get_status(), 'message' => 'Test'], 'cookies' => []];
    };
    add_filter('pre_http_request', $http, 10, 3);
    $client = LicenseClient::create('https://issuer.example.invalid', $clientOption);
    $credentials['access_expires_at'] = 0;
    $client->setCredentials($credentials);
    $result = $client->requestLicense(['product' => 'sample-version']);
    checkWordPressIssuer($verifier->verify($result['license'])->isValid()
        && get_option($clientOption)['refresh_token'] === $credentials['refresh_token'],
        'WordPress client automatically renews expired access and preserves its refresh credential');
    $tokens->revoke($credentials['client_id']);
    checkWordPressIssuer(requestWordPressIssuer('/requests', ['product' => 'sample-version'], $credentials['access_token'])->get_status() === 401,
        'Revocation disables outstanding access tokens');
    $history = \JOUP\LicenseIssuer\Infrastructure\Persistence\Licenses\Licenses::create()->listLicenses();
    checkWordPressIssuer(count($history['items']) === 2 && $history['items'][0]['public_key'] === $public, 'License history preserves the actual issuance public key');
    $detailAction = new \JOUP\LicenseIssuer\Ui\Flow\License\Endpoint\Action\KeyDetailAction();
    checkWordPressIssuer(count($detailAction->get($fileId)['products']) === 3
        && count($detailAction->get($otherId)['products']) === 0, 'Key detail lists its currently assigned products');
    $productDetails = new \JOUP\LicenseIssuer\Ui\Flow\License\Endpoint\Action\ProductDetailAction($settings);
    checkWordPressIssuer(count($productDetails->get('sample-version|pro')['licenses']['items']) === 2
        && count($productDetails->get('sample-time|pro')['licenses']['items']) === 0, 'Product details include only that product edition’s licenses');
    $settings->assignKey('sample-version|pro', $otherId);
    checkWordPressIssuer(count($productDetails->get('sample-version|pro')['licenses']['items']) === 2
        && count($detailAction->get($fileId)['products']) === 2 && count($detailAction->get($otherId)['products']) === 1,
        'Key reassignment updates key details without hiding product license history');
    $private = openssl_pkey_get_private($detailAction->reveal($fileId));
    checkWordPressIssuer(openssl_pkey_get_details($private)['key'] === $public, 'On-demand export matches the key detail public key');
    $count = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', $wpdb->prefix . 'joup_license'));
    checkWordPressIssuer($count === 2, 'Only successful issuance creates immutable license history records');
    $settings->saveProduct(['products' => [['id' => 'automatic-test', 'name' => 'Automatic Product', 'edition' => 'pro']]], '');
    $automaticId = $settings->getProduct('automatic-test', 'pro')->signingKeyId;
    $automaticPath = $keys->get($automaticId)['private_key_path'];
    $createdKeyPaths[] = $automaticPath;
    checkWordPressIssuer($automaticId !== '' && is_file($automaticPath), 'Real product creation generates and assigns a protected key file');
    $settings->saveProduct(['products' => [['id' => 'automatic-test', 'name' => 'Edited Product', 'edition' => 'pro']]], 'automatic-test|pro');
    checkWordPressIssuer($settings->getProduct('automatic-test', 'pro')->signingKeyId === $automaticId, 'Real product edits keep their key assignment');
    $blocked = false;
    try { \JOUP\LicenseIssuer\Application\SigningKeys::delete($automaticId); } catch (InvalidArgumentException) { $blocked = true; }
    checkWordPressIssuer($blocked && is_file($automaticPath), 'Real deletion refuses assigned keys');
    $settings->assignKey('automatic-test|pro', $otherId);
    \JOUP\LicenseIssuer\Application\SigningKeys::delete($automaticId);
    checkWordPressIssuer($keys->get($automaticId) === null && !is_file($automaticPath), 'Real Advanced reassignment permits complete removal of the old key');
    $settings->save(['products' => []]);
    checkWordPressIssuer((int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', $wpdb->prefix . 'joup_license')) === $count,
        'Removing products does not delete issued licenses');
} finally {
    if ($http !== null) {
        remove_filter('pre_http_request', $http, 10);
    }
    foreach ($clientIds as $id) {
        ApiTokens::create()->revoke($id);
    }
    delete_option($clientOption);
    $wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i, %i, %i', $wpdb->prefix . 'joup_license', $wpdb->prefix . 'joup_license_product', $wpdb->prefix . 'joup_license_key_pair'));
    $wpdb->prefix = $previousPrefix;
    wp_set_current_user($previousUser);
    $_POST = $previousPost;
    $_REQUEST = $previousRequest;
    if ($previousHttps === null) {
        unset($_SERVER['HTTPS']);
    } else {
        $_SERVER['HTTPS'] = $previousHttps;
    }
    if ($previousMethod === null) {
        unset($_SERVER['REQUEST_METHOD']);
    } else {
        $_SERVER['REQUEST_METHOD'] = $previousMethod;
    }
    foreach ($createdKeyPaths as $createdPath) { if (is_file($createdPath)) { unlink($createdPath); } }
    unlink($path);
    rmdir($folder);
}
