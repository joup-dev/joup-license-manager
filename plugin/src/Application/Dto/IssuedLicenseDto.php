<?php

/**
 * Joup License Issuer
 *
 * Return only signed licensing and its public claims to callers.
 *
 * File: IssuedLicenseDto.php
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */
declare(strict_types=1);

namespace JOUP\LicenseIssuer\Application\Dto;

/**
 * Issuance result; never contains a private key, file path or signing credentials.
 */
final class IssuedLicenseDto {

    /**
     * @param string $license Complete signed token accepted by Joup Queue.
     * @param string $licenseId Publisher-assigned or generated identifier.
     * @param string $customer Customer label included in the signature.
     * @param string $expires Inclusive UTC expiry as YYYYMMDD, or blank for a lifetime license.
     * @param string $product Configured product identifier.
     * @param string $edition Configured edition identifier.
     * @param string $productName Display product name.
     * @param string $starts Signed inclusive UTC start date.
     * @param string $minimumVersion Signed minimum software version.
     * @param string $maximumVersion Signed maximum software version.
     * @param string $mode Signed license policy identifier.
     * @param bool $maximumExclusive Whether the maximum software version is excluded.
     */
    public function __construct(public readonly string $license, public readonly string $licenseId,
            public readonly string $customer, public readonly string $expires,
            public readonly string $product = 'joup-queue', public readonly string $edition = 'pro',
            public readonly string $productName = 'Joup JobQueue', public readonly string $starts = '',
            public readonly string $minimumVersion = '', public readonly string $maximumVersion = '',
            public readonly string $mode = 'version_time_locked', public readonly bool $maximumExclusive = false) {
    }

    /**
     * @return array<string,string> Public response shared by the REST adapter and tests.
     */
    public function toArray(): array {
        return ['license' => $this->license, 'product' => $this->product, 'product_name' => $this->productName, 'edition' => $this->edition,
            'license_id' => $this->licenseId, 'customer' => $this->customer, 'starts' => $this->starts, 'expires' => $this->expires,
            'version_min' => $this->minimumVersion, 'version_max' => $this->maximumVersion, 'mode' => $this->mode, 'maximum_exclusive' => $this->maximumExclusive ? '1' : '0'];
    }
}
