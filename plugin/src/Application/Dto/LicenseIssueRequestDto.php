<?php

/**
 * Joup License Issuer
 *
 * Validate the claims accepted by both manual and remote issuance.
 *
 * File: LicenseIssueRequestDto.php
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */
declare(strict_types=1);

namespace JOUP\LicenseIssuer\Application\Dto;

/**
 * Validated signed claims, assembled from a publisher profile before reaching the signer.
 */
final class LicenseIssueRequestDto {
    public readonly string $mode;
    public readonly string $expires;
    public readonly string $customer;
    public readonly string $starts;
    public readonly string $product;
    public readonly string $productName;
    public readonly string $edition;
    public readonly string $minimumVersion;
    public readonly string $maximumVersion;

    /**
     * @param string $expires Inclusive UTC expiry, YYYYMMDD or YYYY-MM-DD; blank only for Version Locked licenses.
     * @param string $customer Customer label, up to 255 UTF-8 bytes.
     * @param string $starts Inclusive UTC start date, blank for today.
     * @param string $product Stable product identifier.
     * @param string $edition Configured edition identifier.
     * @param string $productName Publisher display name.
     * @param string $minimumVersion Inclusive minimum software version, blank for unrestricted.
     * @param string $maximumVersion Maximum software version, excluded by default; blank for unrestricted.
     * @param string $mode Policy identifier, or blank to infer from the version limits.
     * @param bool $maximumExclusive Whether the maximum version is excluded.
     * @throws \InvalidArgumentException On invalid, expired or oversized input.
     */
    public function __construct(string $expires, string $customer = '', string $starts = '',
            string $product = 'joup-queue', string $edition = 'pro', string $productName = 'Joup JobQueue',
            string $minimumVersion = '', string $maximumVersion = '',
            string $mode = '', public readonly bool $maximumExclusive = true) {
        $mode = $mode === '' ? ($minimumVersion === '' && $maximumVersion === '' ? 'time_locked' : 'version_time_locked') : $mode;
        $this->mode = $mode;
        if ($mode !== 'version_locked' && !preg_match('/\A(?:[0-9]{8}|[0-9]{4}-[0-9]{2}-[0-9]{2})\z/', $expires)) {
            throw new \InvalidArgumentException('Expiry Date must use YYYYMMDD or YYYY-MM-DD.');
        }
        $expires = str_replace('-', '', $expires);
        $date = \DateTimeImmutable::createFromFormat('!Ymd', $expires, new \DateTimeZone('UTC'));
        if ($mode !== 'version_locked' && ($date === false || $date->format('Ymd') !== $expires || $expires < gmdate('Ymd'))) {
            throw new \InvalidArgumentException('Expiry Date must be a valid date today or later (UTC).');
        }
        $customer = trim($customer);
        if (strlen($customer) > 255 || preg_match('//u', $customer) !== 1 || str_contains($customer, "\0")) {
            throw new \InvalidArgumentException('Customer must fit 255 UTF-8 bytes.');
        }
        if ($starts !== '' && !preg_match('/\A(?:[0-9]{8}|[0-9]{4}-[0-9]{2}-[0-9]{2})\z/', $starts)) {
            throw new \InvalidArgumentException('Start Date must use YYYYMMDD or YYYY-MM-DD.');
        }
        $starts = $starts === '' ? gmdate('Ymd') : str_replace('-', '', $starts);
        $startDate = \DateTimeImmutable::createFromFormat('!Ymd', $starts, new \DateTimeZone('UTC'));
        if ($startDate === false || $startDate->format('Ymd') !== $starts || ($expires !== '' && $starts > $expires)) {
            throw new \InvalidArgumentException('Start Date must be a valid date on or before Expiry Date.');
        }
        // Reuse the same product/edition/version rules for publisher CLI requests.
        new LicenseProductDto($product, $productName, $edition, $minimumVersion, $maximumVersion, mode: $mode);
        if ($mode === 'version_locked' && $expires !== '') {
            throw new \InvalidArgumentException('Version Locked licenses do not expire.');
        }
        $this->starts = $starts;
        $this->product = $product;
        $this->productName = $productName;
        $this->edition = $edition;
        $this->minimumVersion = $minimumVersion;
        $this->maximumVersion = $maximumVersion;
        $this->expires = $expires;
        $this->customer = $customer;
    }
}
