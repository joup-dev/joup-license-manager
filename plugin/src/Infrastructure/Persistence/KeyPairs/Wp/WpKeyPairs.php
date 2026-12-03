<?php

/**
 * Store only public key metadata and absolute private-file paths.
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 */
declare(strict_types=1);

namespace JOUP\LicenseIssuer\Infrastructure\Persistence\KeyPairs\Wp;

use JOUP\LicenseIssuer\Infrastructure\Persistence\KeyPairs\KeyPairs;

/** Private keys live only in protected files; database reads contain no private material. */
final class WpKeyPairs extends KeyPairs {
    /** @inheritDoc */
    public function get(string $id): ?array {
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare('SELECT id, name, public_key, private_key_path FROM %i WHERE id = %s', $wpdb->prefix . 'joup_license_key_pair', $id), ARRAY_A);
        if ($wpdb->last_error !== '') {
            throw new \RuntimeException('Could not load the signing key.');
        }
        return $row;
    }
    /** @inheritDoc */
    public function all(): array {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare('SELECT id, name, public_key, private_key_path FROM %i ORDER BY name, id', $wpdb->prefix . 'joup_license_key_pair'), ARRAY_A);
        if ($wpdb->last_error !== '') {
            throw new \RuntimeException('Could not list signing keys.');
        }
        return $rows;
    }
    /** @inheritDoc */
    public function add(array $key): void {
        global $wpdb;
        if ($wpdb->insert($wpdb->prefix . 'joup_license_key_pair', $key) === false) {
            throw new \RuntimeException('Could not save the signing key.');
        }
    }
    /** @inheritDoc */
    public function delete(string $id): void {
        global $wpdb;
        if ($wpdb->delete($wpdb->prefix . 'joup_license_key_pair', ['id' => $id]) === false) {
            throw new \RuntimeException('Could not delete the signing-key record.');
        }
    }

}
