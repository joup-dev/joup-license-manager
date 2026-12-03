<?php

/**
 * Joup License Issuer
 *
 * Select and register the publisher configuration adapter near its contract.
 *
 * File: LicenseIssuerConfiguration.php
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */
declare(strict_types=1);

namespace JOUP\LicenseIssuer\Ui\Flow\License;

use JOUP\LicenseIssuer\Application\Settings\LicenseIssuerSettings;
use JOUP\LicenseIssuer\Ui\Flow\License\Adapter\Settings\Wp\WpLicenseIssuerSettingsAdapter;
use JOUP\LicenseIssuer\Ui\Flow\License\Endpoint\Action\LicenseIssuerAction;

/**
 * Bootstrap selects the contract, while the factory owns platform implementation selection.
 */
abstract class LicenseIssuerConfiguration {
    public const PAGE_SLUG = 'joup-license-issuer';

    /**
     * @param LicenseIssuerSettings $settings Publisher configuration.
     * @param LicenseIssuerAction $action Shared manual/API signing endpoint.
     * @return self Registered platform configuration adapter.
     */
    public static function create(LicenseIssuerSettings $settings, LicenseIssuerAction $action): self {
        $adapter = match (defined('JOUP_LICENSE_ISSUER_PLATFORM') ? JOUP_LICENSE_ISSUER_PLATFORM : null) {
            'wp' => new WpLicenseIssuerSettingsAdapter($settings, $action),
            default => throw new \RuntimeException('Unsupported platform for license configuration.'),
        };
        $adapter->register();
        return $adapter;
    }

    /**
     * @return void Attach page and settings transport to the selected framework.
     */
    abstract protected function register(): void;
}
