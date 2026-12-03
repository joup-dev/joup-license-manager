<?php

/**
 * Joup Product License Management
 *
 * Define the joup_license table.
 *
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 */
declare(strict_types=1);

namespace JOUP\LicenseIssuer\Infrastructure\Persistence\Wp\Install\CurrentSchema\Tables;

/** @return void Create the current joup_license table. */
function joup_license(): void {
    global $wpdb;
    $table = $wpdb->prefix . 'joup_license';
    $charset = $wpdb->get_charset_collate();
    \dbDelta("CREATE TABLE {$table} (
        id bigint unsigned NOT NULL AUTO_INCREMENT,
        product_id varchar(100) NOT NULL,
        edition varchar(100) NOT NULL,
        license_id varchar(128) NOT NULL,
        customer varchar(255) NOT NULL,
        issued_at datetime NOT NULL,
        license longtext NOT NULL,
        public_key text NOT NULL,
        claims longtext NOT NULL,
        PRIMARY KEY  (id),
        KEY product_edition (product_id, edition),
        KEY license_id (license_id),
        KEY issued_at (issued_at)
    ) ENGINE=InnoDB {$charset};");
    if ($wpdb->last_error !== '') {
        throw new \RuntimeException('Could not install license storage.');
    }
}
