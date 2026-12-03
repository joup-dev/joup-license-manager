<?php

/**
 * Joup License Issuer
 *
 * Normalize the controls shared by manual and REST license requests.
 *
 * File: LicenseIssuerRequest.php
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */
declare(strict_types=1);

namespace JOUP\LicenseIssuer\Ui\Flow\License;


/**
 * Parse supported controls without reading globals or invoking WordPress.
 */
final class LicenseIssuerRequest {
    public const REVEAL_KEY_ACTION = 'joup_license_reveal_private_key';
    public const FOLDER_ACTION = 'joup_license_browse_folders';
    public const FOLDER_OPERATION = 'operation';
    public const FOLDER_NAME = 'name';
    public const FOLDER_PATH = 'path';
    public const TAB = 'tab';
    public const VIEW = 'view';
    public const PAGE = 'license_page';
    public const PRODUCT_ORIGINAL = 'product_original';
    public const PRODUCT = 'product';
    public const EDITION = 'edition';
    public const PROFILE = 'profile';
    public const STARTS = 'starts';
    public const EXPIRES = 'expires';
    public const CUSTOMER = 'customer';
    public const LICENSE_ID = 'license_id';
    public const VERSION = 'version';
    public const GENERATE_KEY = 'joup_generate_signing_key';
    public const DELETE_KEY = 'joup_delete_signing_key';
    public const ASSIGN_KEY = 'joup_assign_signing_key';
    public const KEY_ID = 'signing_key_id';
    public const SAVE_KEY = 'joup_save_signing_key';
    public const SAVE_PRODUCTS = 'joup_save_products';
    public const GENERATE = 'joup_license_generate';
    public const NONCE = 'joup_license_nonce';
    public const CREATE_CLIENT = 'joup_create_api_client';
    public const REVOKE_CLIENT = 'joup_revoke_api_client';
    public const CLIENT_NAME = 'client_name';
    public const CLIENT_PRODUCTS = 'client_products';
    public const FIELDS = [self::PRODUCT, self::EDITION, self::STARTS, self::CUSTOMER, self::VERSION];

    /** @param array $input Unslashed query parameters. @return array Validated tab, view and pagination controls. */
    public static function navigation(array $input): array {
        $tab = is_string($input[self::TAB] ?? null) && in_array($input[self::TAB], ['products', 'licenses', 'keys'], true) ? $input[self::TAB] : 'products';
        $view = is_string($input[self::VIEW] ?? null) && in_array($input[self::VIEW], ['list', 'create', 'clients', 'detail'], true) ? $input[self::VIEW] : 'list';
        $page = filter_var($input[self::PAGE] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000000]]) ?: 1;
        return ['tab' => $tab, 'view' => $view, 'page' => $page,
            'key' => is_string($input[self::KEY_ID] ?? null) && preg_match('/\A[a-z0-9_-]{1,64}\z/', $input[self::KEY_ID]) ? $input[self::KEY_ID] : '',
            'product' => is_string($input[self::PRODUCT_ORIGINAL] ?? null) ? $input[self::PRODUCT_ORIGINAL] : ''];
    }

    /** @return string URL built from a trusted base and validated internal navigation values. */
    public static function url(string $base, string $tab, string $view = 'list', int $page = 1, string $product = '', string $key = ''): string {
        $parts = parse_url($base);
        $query = [];
        parse_str($parts['query'] ?? '', $query);
        $query = array_merge($query, [self::TAB => $tab, self::VIEW => $view, self::PAGE => $page, self::PRODUCT_ORIGINAL => $product, self::KEY_ID => $key]);
        return explode('?', $base, 2)[0] . '?' . http_build_query($query);
    }

    /** @return string Consistent labels for stored license-mode identifiers. */
    public static function modeLabel(string $mode): string {
        return ['version_locked' => 'Version Locked', 'time_locked' => 'Time Locked', 'version_time_locked' => 'Version and Time Locked'][$mode] ?? $mode;
    }

    /**
     * @param mixed $input Canonical manual, authenticated issuer or customer-request fields.
     * @param bool $requestOnly Requests cannot choose their own period or expiry.
     * @return array<string,string> Strict supported text fields.
     */
    public static function parseRequest(mixed $input, bool $requestOnly = false): array {
        $fields = $requestOnly ? [self::PRODUCT, self::EDITION, self::CUSTOMER, self::VERSION] : self::FIELDS;
        if (!is_array($input) || array_diff(array_keys($input), $fields) !== []) {
            throw new \InvalidArgumentException('Only supported license request fields are accepted.');
        }
        foreach ($input as $value) {
            if (!is_string($value)) {
                throw new \InvalidArgumentException('License request fields must contain text.');
            }
        }
        if ($requestOnly && (!isset($input[self::PRODUCT]) || $input[self::PRODUCT] === '')) {
            throw new \InvalidArgumentException('Product ID is required.');
        }
        return $input;
    }

    /**
     * @param array<string,mixed> $input Unslashed manual form, including adapter controls.
     * @return array<string,mixed> Canonical fields using the selected configured product/edition.
     */
    public static function formInput(array $input): array {
        if (array_key_exists(self::EXPIRES, $input) || array_key_exists(self::LICENSE_ID, $input)) {
            throw new \InvalidArgumentException('Expiry follows the product policy and License ID is generated automatically.');
        }
        $result = array_intersect_key($input, array_flip(self::FIELDS));
        if (!is_string($input[self::PROFILE] ?? null)) {
            throw new \InvalidArgumentException('Select a product edition.');
        }
        $profile = explode('|', $input[self::PROFILE]);
        if (count($profile) !== 2) {
            throw new \InvalidArgumentException('Select a product edition.');
        }
        $result[self::PRODUCT] = $profile[0];
        $result[self::EDITION] = $profile[1];
        return $result;
    }
}
