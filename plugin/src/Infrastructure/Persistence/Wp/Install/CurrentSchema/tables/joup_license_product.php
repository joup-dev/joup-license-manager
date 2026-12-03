<?php

/**
 * Joup Product License Management
 *
 * Define the joup_license_product table.
 *
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 */
declare(strict_types=1);

namespace JOUP\LicenseIssuer\Infrastructure\Persistence\Wp\Install\CurrentSchema\Tables;

/** @return void Create the current joup_license_product table. */
function joup_license_product(): void {
    global $wpdb;
    $table = $wpdb->prefix . 'joup_license_product';
    $charset = $wpdb->get_charset_collate();
    \dbDelta("CREATE TABLE {$table} (
        product_id varchar(100) NOT NULL,
        edition varchar(100) NOT NULL,
        name varchar(255) NOT NULL,
        description text NOT NULL,
        configuration longtext NOT NULL,
        PRIMARY KEY  (product_id, edition)
    ) ENGINE=InnoDB {$charset};");
    if ($wpdb->last_error !== '') {
        throw new \RuntimeException('Could not install license storage.');
    }
}
