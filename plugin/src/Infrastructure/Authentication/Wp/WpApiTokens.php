<?php

/**
 * Joup License Issuer
 *
 * Bind token signing to the WordPress server secret rather than stored bearer credentials.
 *
 * File: WpApiTokens.php
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */
declare(strict_types=1);

namespace JOUP\LicenseIssuer\Infrastructure\Authentication\Wp;

use JOUP\LicenseIssuer\Application\ApiTokens;
use JOUP\LicenseIssuer\Infrastructure\Persistence\TokenClients\TokenClients;

/**
 * Salt stays on the issuer; rotating it invalidates access tokens while valid refresh credentials can reconnect.
 */
final class WpApiTokens extends ApiTokens {

    /**
     * Use domain-separated WordPress auth salt for HMAC access-token signatures.
     */
    public function __construct() {
        parent::__construct(TokenClients::create(), hash('sha256', 'joup-license-api|' . \wp_salt('auth')));
    }
}
