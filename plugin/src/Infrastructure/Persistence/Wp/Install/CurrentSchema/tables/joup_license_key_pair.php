<?php

/**
 * Define named signing-key storage.
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 */
declare(strict_types=1);

namespace JOUP\LicenseIssuer\Infrastructure\Persistence\Wp\Install\CurrentSchema\Tables;

/** @return void Create one record per reusable signing key. */
function joup_license_key_pair(): void {
    global $wpdb;
    $tableKeyPair = $wpdb->prefix . 'joup_license_key_pair';
    $charset = $wpdb->get_charset_collate();
    \dbDelta("CREATE TABLE {$tableKeyPair} (
        id varchar(64) NOT NULL,
        name varchar(255) NOT NULL,
        public_key text NOT NULL,
        private_key_path text NOT NULL,
        PRIMARY KEY  (id)
    ) ENGINE=InnoDB {$charset};");
    if ($wpdb->last_error !== '') {
        throw new \RuntimeException('Could not install signing-key storage.');
    }
}
