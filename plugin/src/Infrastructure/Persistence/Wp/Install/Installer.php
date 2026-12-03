<?php

/**
 * Joup Product License Management
 *
 * Install independent product and issued-license tables.
 *
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 */
declare(strict_types=1);

namespace JOUP\LicenseIssuer\Infrastructure\Persistence\Wp\Install;

use JOUP\LicenseIssuer\Infrastructure\Persistence\Products\Products;
use JOUP\LicenseIssuer\Infrastructure\Signing\SigningKey;
use JOUP\LicenseIssuer\Application\SigningKeys;
use JOUP\LicenseIssuer\Infrastructure\Storage\PrivateFolder;


/** Install tables and sample products on first activation only. */
final class Installer {
    /** @return void Install the baseline without overwriting products on reactivation. */
    public static function install(): void {
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        require_once __DIR__ . '/CurrentSchema/tables/joup_license_product.php';
        require_once __DIR__ . '/CurrentSchema/tables/joup_license.php';
        require_once __DIR__ . '/CurrentSchema/tables/joup_license_key_pair.php';
        require_once __DIR__ . '/CurrentSchema/seed/joup_license_product.php';
        CurrentSchema\Tables\joup_license_key_pair();
        CurrentSchema\Tables\joup_license_product();
        CurrentSchema\Tables\joup_license();
        PrivateFolder::create()->initialize();
        if (SigningKey::isAvailable()) {
            SigningKeys::ensureExample();
        }
        if (!\get_option('joup_license_products_seeded', false)) {
            $products = Products::create();
            if ($products->all() === []) {
                $products->replaceAll(CurrentSchema\Seed\joup_license_product());
            }
            \update_option('joup_license_products_seeded', true, false);
        }
    }
}
