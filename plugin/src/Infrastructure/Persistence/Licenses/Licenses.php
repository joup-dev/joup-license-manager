<?php

/**
 * Joup Product License Management
 *
 * Define storage of issued product licenses.
 *
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 */
declare(strict_types=1);

namespace JOUP\LicenseIssuer\Infrastructure\Persistence\Licenses;

use JOUP\LicenseIssuer\Application\Dto\IssuedLicenseDto;
use JOUP\LicenseIssuer\Infrastructure\Persistence\Licenses\Wp\WpLicenses;

/** Record issued entitlements separately from mutable product policies. */
abstract class Licenses {
    /** @return self Platform-selected license history. */
    public static function create(): self {
        $class = defined('JOUP_LICENSE_HISTORY_IMPLEMENTATION') ? JOUP_LICENSE_HISTORY_IMPLEMENTATION : WpLicenses::class;
        return new $class();
    }
    /**
     * @param IssuedLicenseDto $license Immutable issued token and its signed public claims.
     * @param string $publicKey Canonical public PEM used at issuance; never infer it from later product assignments.
     */
    abstract public function add(IssuedLicenseDto $license, string $publicKey): void;
    /** @param int $page One-based page. @return array{items:array,has_more:bool} Newest issuance first, 25 records per page. */
    abstract public function listLicenses(int $page = 1): array;    /**
     * @param string $productId Stable product identifier.
     * @param string $edition Product edition whose issuance history is requested.
     * @param int $page One-based history page.
     * @return array{items:array,has_more:bool} Issued licenses regardless of later signing-key changes.
     */
    abstract public function listProductLicenses(string $productId, string $edition, int $page = 1): array;

}
