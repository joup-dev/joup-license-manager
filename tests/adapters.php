<?php

/**
 * Joup License Issuer
 *
 * Verify route registration, authorization, nonce checks and escaped manual output.
 *
 * File: adapters.php
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */
declare(strict_types=1);

require __DIR__ . '/fixtures/openssl-unavailable.php';
require __DIR__ . '/fixtures/bootstrap.php';

use JOUP\LicenseIssuer\Application\Settings\LicenseIssuerSettings;
use JOUP\LicenseIssuer\Ui\Flow\License\LicenseIssuerApi;
use JOUP\LicenseIssuer\Ui\Flow\License\LicenseIssuerConfiguration;
use JOUP\LicenseIssuer\Ui\Flow\License\LicenseIssuerRequest;
use JOUP\LicenseIssuer\Ui\Flow\License\Endpoint\Action\LicenseIssuerAction;

$GLOBALS['issuer_allowed'] = false;
$GLOBALS['issuer_nonce'] = false;
$GLOBALS['issuer_hooks'] = [];

/** Record transport registration without running WordPress. */
function add_action(string $hook, callable $callback): void { $GLOBALS['issuer_hooks'][$hook][] = $callback; }
/** Report hooks not yet run to exercise deferred registration. */
function did_action(string $hook): int { return 0; }
/** Read isolated folder options without WordPress. */
function get_option($name, $default = false): mixed { return $GLOBALS['issuer_options'][$name] ?? $default; }
/** Save isolated folder options without WordPress. */
function update_option($name, $value, $autoload = null): bool { $GLOBALS['issuer_options'][$name] = $value; return true; }
/** Emulate WordPress capability authorization independently of authentication mechanism. */
function is_ssl(): bool { return $GLOBALS['issuer_tls'] ?? true; }
/** Supply a production transport policy unless explicitly testing local mode. */
function wp_get_environment_type(): string { return 'production'; }
/** WordPress user authentication does not grant Bearer API access. */
function is_user_logged_in(): bool { return $GLOBALS['issuer_authenticated'] ?? false; }
/** Check administrator capability for signing configuration and custom issuance. */
function current_user_can(string $capability): bool { return $GLOBALS['issuer_allowed'] && $capability === 'manage_options'; }
/** Preserve status codes for anonymous versus authenticated-but-forbidden callers. */
function rest_authorization_required_code(): int { return $GLOBALS['issuer_authenticated'] ?? false ? 403 : 401; }
/** Capture an administrator-only page registration. */
function add_options_page($title, $label, $capability, $slug, $callback): string { $GLOBALS['issuer_page'] = [$capability, $callback]; return 'settings_page_' . $slug; }
/** Capture the real REST permission and action callbacks. */
function register_rest_route($namespace, $route, $args): void { $GLOBALS['issuer_routes'][$route] = [$namespace, $route, $args]; }
/** Emulate capability rejection before any key read. */
function wp_die($message, $title, $args): never { throw new RuntimeException('HTTP ' . $args['response']); }
/** Escape platform-owned error text. */
function esc_html($value): string { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
/** Record Settings API validation errors. */
function add_settings_error($option, $code, $message): void { $GLOBALS['issuer_errors'][] = $message; }
/** Settings notices are handled by WordPress. */
function settings_errors($option): void {}
/** Record response caching policy. */
function nocache_headers(): void { $GLOBALS['issuer_nocache'] = true; }
/** Unslash form fields exactly once at the adapter boundary. */
function wp_unslash($value): mixed { return is_array($value) ? array_map('wp_unslash', $value) : (is_string($value) ? stripslashes($value) : $value); }
/** Reject failed issuance nonces before calling the signing action. */
function check_admin_referer($action, $field): void { if (!$GLOBALS['issuer_nonce']) { throw new RuntimeException('HTTP 403 nonce'); } }
/** Supply a test nonce for administrator AJAX transport. */
function wp_create_nonce(string $action): string { return 'trusted'; }
/** Supply platform-generated issuance fields. */
function wp_nonce_field($action, $field): void { echo '<input type="hidden" name="joup_license_nonce" value="trusted">'; }
/** Generate trusted administrator URLs. */
function admin_url($path): string { return '/wp-admin/' . $path; }
/** Generate the JSON route URL. */
function rest_url($path): string { return 'https://issuer.test/wp-json/' . $path; }

/** Minimal WordPress REST status constant. */
class WP_REST_Server { public const CREATABLE = 'POST'; }
/** Minimal REST error transport. */
class WP_Error {
    /** Store only public error information. */
    public function __construct(public string $code, public string $message, public array $data) {}
}
/** Minimal REST result transport. */
class WP_REST_Response {
    /** Store result, status and headers for assertion. */
    public function __construct(public array $data, public int $status, public array $headers) {}
}
/** Minimal JSON request, preserving malformed/unsupported values. */
class WP_REST_Request {
    private array $headers = [];
    /** Set one fixture HTTP header. */
    public function set_header(string $name, string $value): void { $this->headers[$name] = $value; }
    /** Return one fixture HTTP header. */
    public function get_header(string $name): string { return $this->headers[$name] ?? ''; }
    /** Accept decoded fixture JSON and content type. */
    public function __construct(private mixed $data, private bool $json = true) {}
    /** Report the fixture content type. */
    public function is_json_content_type(): bool { return $this->json; }
    /** Return decoded fixture JSON. */
    public function get_json_params(): mixed { return $this->data; }
}

[$folder, $path] = issuerTestKey();
try {
    $settings = new LicenseIssuerSettings();
    IssuerTestProducts::$configuration = ['products' => [['id' => 'joup-queue', 'name' => 'Joup JobQueue', 'edition' => 'pro', 'signing_key_id' => issuerTestKeyId($path)]]];
    $action = new LicenseIssuerAction($settings);
    $admin = LicenseIssuerConfiguration::create($settings, $action);
    $rest = LicenseIssuerApi::create($action);
    foreach (['admin_menu', 'rest_api_init'] as $hook) {
        ($GLOBALS['issuer_hooks'][$hook][0])();
    }
    issuerCheck($GLOBALS['issuer_page'][0] === 'manage_options' && $GLOBALS['issuer_routes']['/licenses'][2]['methods'] === 'POST',
        'Factories register an administrator page and POST-only REST route');
    $permission = $GLOBALS['issuer_routes']['/licenses'][2]['permission_callback'];
    issuerCheck($permission()->data['status'] === 401, 'Anonymous issuance is denied');
    $GLOBALS['issuer_authenticated'] = true;
    issuerCheck($permission()->data['status'] === 403, 'Authenticated non-administrators cannot issue licenses');
    issuerCheck($rest->handleAction(new WP_REST_Request(['expires' => '20991231']))->data['status'] === 403,
        'The REST callback also enforces authorization when invoked directly');
    issuerReject(fn() => $admin->handleRender(), 'Unauthorized users cannot read the settings page');
    issuerReject(fn() => $admin->sanitize(['products' => [['id' => 'joup-queue', 'name' => 'Joup JobQueue', 'edition' => 'pro', 'signing_key_id' => issuerTestKeyId($path)]]]), 'Unauthorized users cannot change signing configuration');
    $GLOBALS['issuer_allowed'] = true;
    issuerCheck($permission() === true, 'Authorized publisher accounts may issue licenses');
    $response = $rest->handleAction(new WP_REST_Request(['customer' => 'Remote']));
    issuerCheck($response instanceof WP_REST_Response && $response->status === 201
        && $response->headers['Cache-Control'] === 'no-store, private' && str_starts_with($response->data['license'], 'JQ1.'),
        'Authenticated JSON requests return a signed license without cacheable credentials');
    foreach ([new WP_REST_Request(['expires' => '20991231'], false), new WP_REST_Request(['expires' => '20991231', 'private_key_path' => $path]),
        new WP_REST_Request(null), new WP_REST_Request(['expires' => []])] as $request) {
        issuerCheck($rest->handleAction($request)->data['status'] === 400, 'Non-JSON, invalid or key-path-overriding REST input is rejected');
    }
    IssuerTestKeyPairs::$keys[issuerTestKeyId($path)]['private_key_path'] = $folder . '/missing.pem';
    $failure = $rest->handleAction(new WP_REST_Request([]));
    issuerCheck($failure->data['status'] === 503 && !str_contains($failure->message, $folder), 'Remote signing failures disclose no key path or private contents');
    IssuerTestKeyPairs::$keys[issuerTestKeyId($path)]['private_key_path'] = $path;
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_POST = ['joup_license_generate' => '1', 'profile' => 'joup-queue|pro', 'customer' => '<script>test</script>'];
    issuerReject(fn() => $admin->handleRender(), 'Administrator manual issuance still requires a valid nonce');
    $GLOBALS['issuer_nonce'] = true;
    ob_start();
    $admin->handleRender();
    $html = ob_get_clean();
    issuerCheck(str_contains($html, 'id="joup-issued-license"') && !str_contains($html, '<script>test</script>')
        && str_contains($html, '&lt;script&gt;test&lt;/script&gt;') && !str_contains($html, 'BEGIN PRIVATE KEY')
        && str_contains($html, '<div class="wrap">') && !empty($GLOBALS['issuer_nocache']),
        'Manual generation shares signing, escapes results and uses only the adapter admin wrapper');
    issuerCheck($admin->sanitize(['products' => [['id' => 'joup-queue', 'name' => 'Joup JobQueue', 'edition' => 'pro', 'private_key_path' => 'php://input']]])['products'][0]['signing_key_id'] === issuerTestKeyId($path),
        'Invalid path settings preserve the prior publisher configuration');
    $GLOBALS['issuer_allowed'] = false;
    $GLOBALS['issuer_authenticated'] = false;
    issuerCheck($rest->authorizeRequest(new WP_REST_Request([]))->data['status'] === 401, 'License requests require authentication');
    $GLOBALS['issuer_authenticated'] = true;
    $credentials = \JOUP\LicenseIssuer\Application\ApiTokens::create()->issue('Requester', ['joup-queue|pro']);
    $request = new WP_REST_Request(['product' => 'joup-queue', 'customer' => 'Paid customer']);
    $request->set_header('authorization', 'Bearer ' . $credentials['access_token']);
    $requested = $rest->handleRequest($request);
    issuerCheck($requested instanceof WP_REST_Response && $requested->status === 201,
        'Scoped Bearer clients receive configured licenses immediately, without approval or payment checks');
    issuerCheck($rest->handleAction(new WP_REST_Request(['expires' => '20991231']))->data['status'] === 403,
        'Request authentication does not grant administrator issuance privileges');
    $overridden = new WP_REST_Request(['product' => 'joup-queue', 'expires' => '20991231']);
    $overridden->set_header('authorization', 'Bearer ' . $credentials['access_token']);
    issuerCheck($rest->handleRequest($overridden)->data['status'] === 400,
        'Request API cannot override the configured period');
    $GLOBALS['issuer_allowed'] = true;
    $GLOBALS['issuer_nonce'] = false;
    $_POST = ['joup_save_products' => '1', LicenseIssuerSettings::OPTION => ['products' => [
        ['id' => 'joup-queue', 'name' => 'Joup JobQueue', 'edition' => 'pro', 'description' => '<script>sample description</script>', 'signing_key_id' => issuerTestKeyId($path)],
    ]]];
    issuerReject(fn() => $admin->handleRender(), 'Product saves require their own administrator nonce');
    $GLOBALS['issuer_nonce'] = true;
    ob_start();
    $admin->handleRender();
    $productHtml = ob_get_clean();
    issuerCheck($settings->get()['products'][0]['description'] === '<script>sample description</script>'
        && str_contains($productHtml, '&lt;script&gt;sample description&lt;/script&gt;')
        && !str_contains($productHtml, '<script>sample description</script>'),
        'Authorized saves persist descriptions while rendering them as escaped text');
    $GLOBALS['issuer_openssl_missing'] = true;
    $GLOBALS['issuer_allowed'] = true;
    $before = $settings->get();
    issuerCheck($admin->sanitize(['products' => []]) === $before,
        'Missing OpenSSL preserves settings even for a direct save request');
    $_POST = ['joup_license_generate' => '1', 'profile' => 'joup-queue|pro', 'expires' => '20991231'];
    ob_start();
    $admin->handleRender();
    $disabled = ob_get_clean();
    issuerCheck(str_contains($disabled, '<fieldset disabled>')
        && str_contains($disabled, 'Ask your hosting provider to enable OpenSSL')
        && !str_contains($disabled, 'id="joup-issued-license"'),
        'Missing OpenSSL disables settings and refuses manual issuance with a clear warning');
    issuerReject(fn() => \JOUP\LicenseIssuer\Infrastructure\Signing\SigningKey::create($path),
        'Missing OpenSSL produces a controlled signing error');
} finally {
    unlink($path);
    rmdir($folder);
}
