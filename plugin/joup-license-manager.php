<?php

/**
 * Plugin Name: Joup LicenseManager
 * Description: Manage products and issue signed offline licenses with version limits, time limits, or both.
 * Version: 27.0.0-beta.1
 * Author: Joup
 * Author URI: https://joup.dev/
 * Requires at least: 6.2
 * Requires PHP: 8.1
 * Plugin Slug: joup-license-manager
 * Text Domain: joup-license-manager
 * License: MIT
 * License URI: https://opensource.org/license/mit
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */
declare(strict_types=1);

use JOUP\LicenseIssuer\Application\Settings\LicenseIssuerSettings;
use JOUP\LicenseIssuer\Ui\Flow\License\Endpoint\Action\LicenseIssuerAction;
use JOUP\LicenseIssuer\Ui\Flow\License\LicenseIssuerConfiguration;
use JOUP\LicenseIssuer\Ui\Flow\License\LicenseIssuerApi;

if (!defined('ABSPATH')) {
    exit;
}
define('JOUP_LICENSE_ISSUER_PLUGIN_VERSION', '27.0.0-beta.1');
define('JOUP_LICENSE_ISSUER_PLUGIN_FILE', __FILE__);
if (!defined('JOUP_LICENSE_ISSUER_PLATFORM')) {
    define('JOUP_LICENSE_ISSUER_PLATFORM', 'wp');
}

/**
 * Register platform-selected adapters in local scope; loading failures propagate unchanged.
 */
(static function (): void {
    $autoload = __DIR__ . '/vendor/autoload.php';
    if (!is_file($autoload)) {
        throw new RuntimeException('Joup LicenseManager could not start because its Composer autoloader is missing. Reinstall the complete plugin package.');
    }
    require_once $autoload;
    $settings = new LicenseIssuerSettings();
    $action = new LicenseIssuerAction($settings);
    LicenseIssuerConfiguration::create($settings, $action);
    LicenseIssuerApi::create($action);
})();

// Activation installs the product catalog and immutable license history separately.
register_activation_hook(__FILE__, [\JOUP\LicenseIssuer\Infrastructure\Persistence\Wp\Install\Installer::class, 'install']);
