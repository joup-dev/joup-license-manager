<?php

/**
 * Joup License Issuer
 *
 * Connect publisher-only manual issuance and configuration to WordPress.
 *
 * File: WpLicenseIssuerSettingsAdapter.php
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */
declare(strict_types=1);

namespace JOUP\LicenseIssuer\Ui\Flow\License\Adapter\Settings\Wp;

use JOUP\LicenseIssuer\Application\ApiTokens;
use JOUP\LicenseIssuer\Application\SigningKeys;
use JOUP\LicenseIssuer\Ui\Flow\License\Adapter\Ajax\Wp\WpPrivateFolderAjax;
use JOUP\LicenseIssuer\Ui\Flow\License\Adapter\Ajax\Wp\WpPrivateKeyAjax;
use JOUP\LicenseIssuer\Ui\Flow\License\Endpoint\Action\KeyDetailAction;
use JOUP\LicenseIssuer\Ui\Flow\License\Endpoint\Action\ProductDetailAction;
use JOUP\LicenseIssuer\Infrastructure\Persistence\Licenses\Licenses;
use JOUP\LicenseIssuer\Infrastructure\Storage\PrivateFolder;
use JOUP\LicenseIssuer\Infrastructure\Persistence\KeyPairs\KeyPairs;
use JOUP\LicenseIssuer\Infrastructure\Signing\SigningKey;
use JOUP\LicenseIssuer\Application\Settings\LicenseIssuerSettings;
use JOUP\LicenseIssuer\Ui\Flow\License\LicenseIssuerConfiguration;
use JOUP\LicenseIssuer\Ui\Flow\License\LicenseIssuerRequest as Request;
use JOUP\LicenseIssuer\Ui\Flow\License\Endpoint\Action\LicenseIssuerAction;
use JOUP\LicenseIssuer\Ui\Flow\License\Endpoint\Render\LicenseIssuerRenderer;
use JOUP\LicenseIssuer\Ui\Flow\License\Adapter\Rest\Wp\WpLicenseIssuerRestAdapter;

/**
 * Own authorization, nonce checks and WordPress transport; renderers remain framework independent.
 */
final class WpLicenseIssuerSettingsAdapter extends LicenseIssuerConfiguration {
    private ?string $pageHook = null;
    public const PRODUCTS_NONCE_ACTION = 'joup_license_products';
    public const ISSUE_NONCE_ACTION = 'joup_license_issue';
    public const TOKEN_NONCE_ACTION = 'joup_license_client';

    /**
     * @param LicenseIssuerSettings $settings Publisher-controlled signing configuration.
     * @param LicenseIssuerAction $action Shared signing endpoint.
     */
    public function __construct(private readonly LicenseIssuerSettings $settings, private readonly LicenseIssuerAction $action) {
    }

    /** @inheritDoc */
    protected function register(): void {
        WpPrivateFolderAjax::register();
        WpPrivateKeyAjax::register();
        \add_action('admin_enqueue_scripts', [$this, 'enqueueAssets']);
        if (\did_action('admin_menu') > 0) {
            $this->registerAdminPage();
        } else {
            \add_action('admin_menu', [$this, 'registerAdminPage']);
        }

    }

    /**
     * @return void Add a publisher-only page under WordPress Settings.
     */
    public function registerAdminPage(): void {
        $hook = \add_options_page('Joup LicenseManager', 'Joup LicenseManager', 'manage_options', self::PAGE_SLUG, [$this, 'handleRender']);
        $this->pageHook = is_string($hook) ? $hook : null;
    }

    /**
     * @param string $hook Current administrator page hook.
     * @return void Load folder browsing only on the Keys list view.
     */
    public function enqueueAssets(string $hook): void {
        $navigation = Request::navigation(\wp_unslash($_GET));
        if ($hook === $this->pageHook && $navigation['tab'] === 'keys' && $navigation['view'] === 'detail') {
            \wp_enqueue_script('joup-license-key-detail', \plugins_url('assets/js/key-detail.js', JOUP_LICENSE_ISSUER_PLUGIN_FILE), [], JOUP_LICENSE_ISSUER_PLUGIN_VERSION . '.' . filemtime(dirname(JOUP_LICENSE_ISSUER_PLUGIN_FILE) . '/assets/js/key-detail.js'), true);
            \wp_enqueue_style('joup-license-key-detail', \plugins_url('assets/css/key-detail.css', JOUP_LICENSE_ISSUER_PLUGIN_FILE), [], JOUP_LICENSE_ISSUER_PLUGIN_VERSION . '.' . filemtime(dirname(JOUP_LICENSE_ISSUER_PLUGIN_FILE) . '/assets/css/key-detail.css'));
        }
        if ($hook === $this->pageHook && $navigation['tab'] === 'licenses' && $navigation['view'] === 'create') {
            \wp_enqueue_script('joup-license-policy', \plugins_url('assets/js/license-policy.js', JOUP_LICENSE_ISSUER_PLUGIN_FILE), [], JOUP_LICENSE_ISSUER_PLUGIN_VERSION . '.' . filemtime(dirname(JOUP_LICENSE_ISSUER_PLUGIN_FILE) . '/assets/js/license-policy.js'), true);
        }
        if ($hook === $this->pageHook && $navigation['tab'] === 'keys' && $navigation['view'] === 'list') {
            \wp_enqueue_style('joup-license-folder-picker', \plugins_url('assets/css/folder-picker.css', JOUP_LICENSE_ISSUER_PLUGIN_FILE), [], JOUP_LICENSE_ISSUER_PLUGIN_VERSION . '.' . filemtime(dirname(JOUP_LICENSE_ISSUER_PLUGIN_FILE) . '/assets/css/folder-picker.css'));
            \wp_enqueue_script('joup-license-folder-picker', \plugins_url('assets/js/folder-picker.js', JOUP_LICENSE_ISSUER_PLUGIN_FILE), [], JOUP_LICENSE_ISSUER_PLUGIN_VERSION . '.' . filemtime(dirname(JOUP_LICENSE_ISSUER_PLUGIN_FILE) . '/assets/js/folder-picker.js'), true);
        }
    }

    /**
     * @param mixed $input Unslashed configuration after the adapter checks its product nonce.
     * @return array{products:list<array<string,int|string>>} Validated local path, or previous configuration on failure.
     */
    public function sanitize(mixed $input): array {
        $this->authorize();
        if (!SigningKey::isAvailable()) {
            \add_settings_error(LicenseIssuerSettings::OPTION, 'openssl_missing', 'Settings were not saved. Ask your hosting provider to enable the PHP OpenSSL extension.');
            return $this->settings->get();
        }
        try {
            return $this->settings->sanitize($input);
        } catch (\InvalidArgumentException $error) {
            \add_settings_error(LicenseIssuerSettings::OPTION, 'invalid', $error->getMessage());
            return $this->settings->get();
        }
    }

    /**
     * @return void Generate only after an administrator POST and issuance nonce check, then render escaped results.
     */
    public function handleRender(): void {
        $this->authorize();
        \nocache_headers();
        $available = SigningKey::isAvailable();
        $input = [];
        $result = null;
        $error = '';
        $credentials = null;
        $navigation = Request::navigation(\wp_unslash($_GET));
        $method = isset($_SERVER['REQUEST_METHOD']) ? \wp_unslash($_SERVER['REQUEST_METHOD']) : '';
        if ($available && $method === 'POST' && (isset($_POST[Request::DELETE_KEY]) || isset($_POST[Request::ASSIGN_KEY]))) {
            $navigation = ['tab' => 'keys', 'view' => 'list', 'page' => 1];
            \check_admin_referer(self::PRODUCTS_NONCE_ACTION, Request::NONCE);
            try {
                $submitted = \wp_unslash($_POST);
                $keyId = $submitted[Request::KEY_ID] ?? null;
                if (!is_string($keyId) || $keyId === '') { throw new \InvalidArgumentException('Select a signing key.'); }
                if (isset($submitted[Request::DELETE_KEY])) { SigningKeys::delete($keyId); }
                else {
                    $product = $submitted[Request::PROFILE] ?? null;
                    if (!is_string($product)) { throw new \InvalidArgumentException('Select a product.'); }
                    $this->settings->assignKey($product, $keyId);
                }
                \add_settings_error(LicenseIssuerSettings::OPTION, 'keys_updated', 'Signing keys updated.', 'success');
            } catch (\InvalidArgumentException | \RuntimeException $failure) { $error = $failure->getMessage(); }
        }
        if ($available && $method === 'POST' && (isset($_POST[Request::SAVE_KEY]) || isset($_POST[Request::GENERATE_KEY]))) {
            $navigation = ['tab' => 'keys', 'view' => 'create', 'page' => 1];
            \check_admin_referer(self::PRODUCTS_NONCE_ACTION, Request::NONCE);
            try {
                $keyInput = \wp_unslash($_POST['signing_key'] ?? []);
                if (!is_array($keyInput)) {
                    throw new \InvalidArgumentException('Provide signing key fields.');
                }
                if (isset($_POST[Request::GENERATE_KEY])) {
                    $keyInput = ['name' => $keyInput['name'] ?? ''];
                } elseif (!is_string($keyInput['private_key'] ?? null) || trim($keyInput['private_key']) === '') {
                    throw new \InvalidArgumentException('Enter a Private Key or choose Generate Key Pair.');
                }
                SigningKeys::add($keyInput);
                $navigation['view'] = 'list';
                \add_settings_error(LicenseIssuerSettings::OPTION, 'key_saved', 'Signing key saved.', 'success');
            } catch (\InvalidArgumentException | \RuntimeException $failure) {
                $error = $failure->getMessage();
            }
        }
        if ($available && $method === 'POST' && isset($_POST[Request::SAVE_PRODUCTS])) {
            $navigation = ['tab' => 'products', 'view' => 'list', 'page' => 1];
            \check_admin_referer(self::PRODUCTS_NONCE_ACTION, Request::NONCE);
            try {
                $submitted = \wp_unslash($_POST[LicenseIssuerSettings::OPTION] ?? []);
                if (isset($_POST[Request::PRODUCT_ORIGINAL])) {
                    $original = \wp_unslash($_POST[Request::PRODUCT_ORIGINAL]);
                    if (!is_string($original)) { throw new \InvalidArgumentException('Invalid product selection.'); }
                    $this->settings->saveProduct($submitted, $original);
                } else { $this->settings->save($submitted); }
                \add_settings_error(LicenseIssuerSettings::OPTION, 'saved', 'Products saved.', 'success');
            } catch (\InvalidArgumentException | \RuntimeException $failure) {
                $error = $failure->getMessage();
                if (isset($_POST[Request::PRODUCT_ORIGINAL]) && is_string($_POST[Request::PRODUCT_ORIGINAL])) {
                    $navigation['view'] = 'create';
                    $navigation['product'] = \wp_unslash($_POST[Request::PRODUCT_ORIGINAL]);
                    $navigation['product_input'] = is_array($submitted['products'][0] ?? null) ? $submitted['products'][0] : [];
                }
            }
        }
        if ($available && $method === 'POST' && isset($_POST[Request::GENERATE])) {
            $navigation = ['tab' => 'licenses', 'view' => 'create', 'page' => 1];
            \check_admin_referer(self::ISSUE_NONCE_ACTION, Request::NONCE);
            $submitted = \wp_unslash($_POST);
            $input = array_intersect_key($submitted, array_flip(Request::FIELDS));
            try {
                $input = Request::formInput($submitted);
                $result = $this->action->handleActionRequest($input);
            } catch (\InvalidArgumentException | \RuntimeException $failure) {
                $error = $failure->getMessage();
            }
        }
        if ($available && $method === 'POST' && (isset($_POST[Request::CREATE_CLIENT]) || isset($_POST[Request::REVOKE_CLIENT]))) {
            $navigation = ['tab' => 'products', 'view' => 'clients', 'page' => 1];
            \check_admin_referer(self::TOKEN_NONCE_ACTION, Request::NONCE);
            $submitted = \wp_unslash($_POST);
            try {
                $tokens = ApiTokens::create();
                if (isset($submitted[Request::CREATE_CLIENT])) {
                    $name = $submitted[Request::CLIENT_NAME] ?? null;
                    $products = $submitted[Request::CLIENT_PRODUCTS] ?? [];
                    if (!is_string($name) || !is_array($products)) {
                        throw new \InvalidArgumentException('Provide a Client Name and allowed product editions.');
                    }
                    $allowed = array_map(static fn(array $row): string => $row['id'] . '|' . $row['edition'], $this->settings->get()['products']);
                    foreach ($products as $product) {
                        if (!is_string($product) || !in_array($product, $allowed, true)) {
                            throw new \InvalidArgumentException('Select configured product editions.');
                        }
                    }
                    $credentials = $tokens->issue($name, $products);
                } else {
                    $id = $submitted[Request::REVOKE_CLIENT];
                    if (!is_string($id)) {
                        throw new \InvalidArgumentException('Select a valid API client.');
                    }
                    $tokens->revoke($id);
                }
            } catch (\InvalidArgumentException | \RuntimeException $failure) {
                $error = $failure->getMessage();
            }
        }
        if ($navigation['tab'] === 'keys' && $navigation['view'] === 'detail') {
            try { $navigation['key_detail'] = (new KeyDetailAction())->get($navigation['key'] ?? ''); }
            catch (\InvalidArgumentException | \RuntimeException $failure) { $error = $failure->getMessage(); }
            $navigation['key_transport'] = ['ajax' => \admin_url('admin-ajax.php'), 'nonce' => \wp_create_nonce(Request::REVEAL_KEY_ACTION)];
        }
        if ($navigation['tab'] === 'products' && $navigation['view'] === 'detail') {
            try { $navigation['product_detail'] = (new ProductDetailAction($this->settings))->get($navigation['product'], $navigation['page']); }
            catch (\InvalidArgumentException | \RuntimeException $failure) { $error = $failure->getMessage(); }
        }
        \settings_errors(LicenseIssuerSettings::OPTION);
        $fields = static function (): void {
            \wp_nonce_field(self::PRODUCTS_NONCE_ACTION, Request::NONCE);
        };
        $nonce = static function (): void {
            \wp_nonce_field(self::ISSUE_NONCE_ACTION, Request::NONCE);
        };
        $tokenNonce = static function (): void {
            \wp_nonce_field(self::TOKEN_NONCE_ACTION, Request::NONCE);
        };
        $folderStatus = PrivateFolder::create()->status();
        $folderStatus['ajax'] = \admin_url('admin-ajax.php');
        $folderStatus['nonce'] = \wp_create_nonce(Request::FOLDER_ACTION);
        $renderer = new LicenseIssuerRenderer(\admin_url('options-general.php?page=' . self::PAGE_SLUG),
                \admin_url('options-general.php?page=' . self::PAGE_SLUG), $fields, $nonce, $tokenNonce, $available ? KeyPairs::create()->all() : [], $folderStatus);
        $licenses = $navigation['tab'] === 'licenses' && $navigation['view'] === 'list' ? Licenses::create()->listLicenses($navigation['page']) : [];
        $endpoint = \rest_url(WpLicenseIssuerRestAdapter::REST_NAMESPACE . WpLicenseIssuerRestAdapter::REQUEST_ROUTE);
        // WordPress recommends .wrap for standard admin-page spacing; keep it in the adapter.
        ?><div class="wrap"><?php $renderer->handleRenderOutput($this->settings->get(), $input, $result, $error, $endpoint, $available ? ApiTokens::create()->listClients() : [], $credentials, $available, $navigation, $licenses); ?></div><?php
    }

    /**
     * @return void Deny officers and other non-administrator configuration users before reading keys or signing.
     */
    private function authorize(): void {
        if (!\current_user_can('manage_options')) {
            \wp_die(\esc_html('You do not have permission to issue licenses.'), '', ['response' => 403]);
        }
    }
}
