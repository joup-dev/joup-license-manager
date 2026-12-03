<?php

/**
 * Joup License Issuer
 *
 * Assemble and sign reusable JQ1 licenses with product, edition, version and period claims.
 *
 * File: LicenseIssuerService.php
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */
declare(strict_types=1);

namespace JOUP\LicenseIssuer\Application;

use JOUP\LicenseIssuer\Application\Dto\LicenseIssueRequestDto;
use JOUP\LicenseIssuer\Application\Dto\IssuedLicenseDto;
use JOUP\LicenseIssuer\Infrastructure\Signing\SigningKey;

/**
 * Share issuance between the settings page, REST API and publisher CLI.
 */
final class LicenseIssuerService {

    /**
     * @param SigningKey $key Trusted signing implementation; private material stays behind its contract.
     */
    public function __construct(private readonly SigningKey $key) {
    }

    /**
     * @param LicenseIssueRequestDto $request Validated customer, identifier and expiry.
     * @return IssuedLicenseDto Signed license and public claims only.
     */
    public function issue(LicenseIssueRequestDto $request): IssuedLicenseDto {
        $id = bin2hex(random_bytes(16));
        $json = json_encode(['product' => $request->product, 'product_name' => $request->productName, 'edition' => $request->edition, 'license_id' => $id,
            'customer' => $request->customer, 'starts' => $request->starts, 'expires' => $request->expires,
            'version_min' => $request->minimumVersion, 'version_max' => $request->maximumVersion, 'mode' => $request->mode, 'maximum_exclusive' => $request->maximumExclusive ? '1' : '0'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $message = 'JQ1.' . $this->encode($json);
        return new IssuedLicenseDto($message . '.' . $this->encode($this->key->sign($message)), $id, $request->customer, $request->expires, $request->product, $request->edition, $request->productName,
                $request->starts, $request->minimumVersion, $request->maximumVersion, $request->mode, $request->maximumExclusive);
    }

    /**
     * @param string $bytes Raw JSON or signature bytes.
     * @return string Unpadded base64url component.
     */
    private function encode(string $bytes): string {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
