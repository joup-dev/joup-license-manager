<?php

/**
 * Joup License Issuer
 *
 * Validate one publisher-configured product edition and its signing terms.
 *
 * File: LicenseProductDto.php
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */
declare(strict_types=1);

namespace JOUP\LicenseIssuer\Application\Dto;

/**
 * A product edition owns its version range, period and signing keys; callers cannot override them.
 */
final class LicenseProductDto {
    public readonly string $mode;

    /**
     * @param string $id Stable product identifier embedded in customer software.
     * @param string $name Display product name.
     * @param string $edition Stable edition identifier, unique together with the product ID.
     * @param string $minimumVersion Inclusive version floor, or blank for no floor.
     * @param string $maximumVersion Exclusive version ceiling, or blank for no ceiling.
     * @param int $periodDays Default inclusive license duration in days.
     * @param string $description Publisher description shown with the product.
     * @param string $mode Version Locked, Time Locked or combined policy identifier.
     * @param string $signingKeyId Reference to a named signing-key record, or blank until configured.
     */
    public function __construct(public readonly string $id, public readonly string $name, public readonly string $edition,
            public readonly string $minimumVersion = '', public readonly string $maximumVersion = '',
            public readonly int $periodDays = 365,
            public readonly string $description = '', string $mode = '', public readonly string $signingKeyId = '') {
        $mode = $mode === '' ? ($minimumVersion === '' && $maximumVersion === '' ? 'time_locked' : 'version_time_locked') : $mode;
        $this->mode = $mode;
        if (!in_array($mode, ['version_locked', 'time_locked', 'version_time_locked'], true)) {
            throw new \InvalidArgumentException('Select a supported License Mode.');
        }
        if (strlen($description) > 10000 || str_contains($description, "\0") || preg_match('//u', $description) !== 1) {
            throw new \InvalidArgumentException('Description must fit 10000 UTF-8 bytes.');
        }
        if ($mode !== 'time_locked' && $minimumVersion === '' && $maximumVersion === '') {
            throw new \InvalidArgumentException('Version-based license modes need a version range.');
        }
        if ($mode === 'time_locked' && ($minimumVersion !== '' || $maximumVersion !== '')) {
            throw new \InvalidArgumentException('Time Locked products must leave version limits blank.');
        }
        foreach ([$id, $edition] as $identifier) {
            if (!preg_match('/\A[a-z0-9][a-z0-9_-]{0,99}\z/', $identifier)) {
                throw new \InvalidArgumentException('Product ID and Edition must use lowercase letters, numbers, hyphens or underscores.');
            }
        }
        if ($name === '' || strlen($name) > 255 || str_contains($name, "\0") || preg_match('//u', $name) !== 1) {
            throw new \InvalidArgumentException('Product Name must contain 1–255 UTF-8 bytes.');
        }
        foreach ([$minimumVersion, $maximumVersion] as $version) {
            if ($version !== '' && !self::isVersion($version)) {
                throw new \InvalidArgumentException('Version limits must be version numbers, or blank for no limit.');
            }
        }
        if ($minimumVersion !== '' && $maximumVersion !== '' && version_compare($minimumVersion, $maximumVersion, '>=')) {
            throw new \InvalidArgumentException('Minimum Version must be less than Maximum Version.');
        }
        if ($periodDays < 1 || $periodDays > 3650) {
            throw new \InvalidArgumentException('License Period must be between 1 and 3650 days.');
        }
        if ($signingKeyId !== '' && !preg_match('/\A[a-z0-9_-]{1,64}\z/', $signingKeyId)) {
            throw new \InvalidArgumentException('Select a valid Signing Key.');
        }
    }

    /**
     * @param array<string,mixed> $input One stored or submitted product row.
     * @return self Canonical configuration; unknown fields and malformed scalar values are rejected.
     */
    public static function fromArray(array $input): self {
        // Older pre-release profiles may still contain the removed boundary control.
        unset($input['maximum_exclusive']);
        $fields = ['id', 'name', 'edition', 'version_min', 'version_max', 'period_days', 'description', 'mode', 'signing_key_id'];
        if (array_diff(array_keys($input), $fields) !== []) {
            throw new \InvalidArgumentException('The product contains an unknown field.');
        }
        $values = [];
        foreach (array_diff($fields, ['period_days']) as $field) {
            $value = $input[$field] ?? '';
            if (!is_string($value)) {
                throw new \InvalidArgumentException('Product fields must contain text.');
            }
            $values[$field] = trim($value);
        }
        $days = $input['period_days'] ?? 365;
        $days = is_int($days) || is_string($days) ? filter_var($days, FILTER_VALIDATE_INT) : false;
        if ($days === false) {
            throw new \InvalidArgumentException('License Period must be a whole number of days.');
        }
        return new self($values['id'], $values['name'], $values['edition'], $values['version_min'], $values['version_max'],
                $days, $values['description'], $values['mode'],
                $values['signing_key_id']);
    }

    /**
     * @return array<string,int|string> Configuration suitable for product persistence and the product form.
     */
    public function toArray(): array {
        return ['id' => $this->id, 'name' => $this->name, 'edition' => $this->edition, 'version_min' => $this->minimumVersion,
            'version_max' => $this->maximumVersion, 'period_days' => $this->periodDays,
            'description' => $this->description, 'mode' => $this->mode,
            'signing_key_id' => $this->signingKeyId];
    }

    /**
     * @param string $version Installed client version.
     * @return bool Whether the version is well formed and within the configured boundaries.
     */
    public function allowsVersion(string $version): bool {
        return self::isVersion($version) && ($this->minimumVersion === '' || version_compare($version, $this->minimumVersion, '>='))
                && ($this->maximumVersion === '' || version_compare($version, $this->maximumVersion, '<'));
    }

    /**
     * @param string $version PHP-comparable release or prerelease version.
     * @return bool Whether the bounded version is suitable for version_compare().
     */
    public static function isVersion(string $version): bool {
        return strlen($version) <= 100 && preg_match('/\A[0-9]+(?:\.[0-9A-Za-z]+)*(?:[-+][0-9A-Za-z.-]+)?\z/', $version) === 1;
    }
}
