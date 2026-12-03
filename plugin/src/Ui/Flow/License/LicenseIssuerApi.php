<?php

/**
 * Joup License Issuer
 *
 * Select and register the remote issuance adapter without framework code in bootstrap.
 *
 * File: LicenseIssuerApi.php
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */
declare(strict_types=1);

namespace JOUP\LicenseIssuer\Ui\Flow\License;

use JOUP\LicenseIssuer\Ui\Flow\License\Adapter\Rest\Wp\WpLicenseIssuerRestAdapter;
use JOUP\LicenseIssuer\Ui\Flow\License\Endpoint\Action\LicenseIssuerAction;

/**
 * Keep route registration and authentication in the selected platform adapter.
 */
abstract class LicenseIssuerApi {

    /**
     * @param LicenseIssuerAction $action Signing endpoint shared with manual issuance.
     * @return self Registered remote transport.
     */
    public static function create(LicenseIssuerAction $action): self {
        $adapter = match (defined('JOUP_LICENSE_ISSUER_PLATFORM') ? JOUP_LICENSE_ISSUER_PLATFORM : null) {
            'wp' => new WpLicenseIssuerRestAdapter($action),
            default => throw new \RuntimeException('Unsupported platform for license API.'),
        };
        $adapter->register();
        return $adapter;
    }

    /**
     * @return void Attach remote route registration to the selected framework.
     */
    abstract protected function register(): void;
}
