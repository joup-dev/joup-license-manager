<?php

/**
 * Joup License Issuer
 *
 * Return portable offline verification results without WordPress or signing keys.
 *
 * File: LicenseVerificationDto.php
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */
declare(strict_types=1);

namespace JOUP\LicenseIssuer\Client;

/**
 * Verified claims are available only after signature and expected product/edition checks.
 */
final class LicenseVerificationDto {

    /**
     * @param string $status Valid, Expired, Not Active, Version Not Licensed, or Invalid.
     * @param array<string,mixed>|null $claims Authenticated and structurally valid claims, or null for invalid input.
     */
    public function __construct(public readonly string $status, public readonly ?array $claims = null) {
    }

    /**
     * @return bool Whether dates and the installed version satisfy the signed entitlement.
     */
    public function isValid(): bool {
        return $this->status === 'Valid';
    }
}
