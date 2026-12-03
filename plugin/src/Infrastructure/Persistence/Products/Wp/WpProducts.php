<?php

/**
 * Joup Product License Management
 *
 * Persist product editions in WordPress database storage.
 *
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 */
declare(strict_types=1);

namespace JOUP\LicenseIssuer\Infrastructure\Persistence\Products\Wp;

use JOUP\LicenseIssuer\Infrastructure\Persistence\Products\Products;

/** Keep product editions in their own table; never store private key contents. */
final class WpProducts extends Products {
    /** @inheritDoc */
    public function all(): array {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare('SELECT configuration FROM %i ORDER BY product_id, edition', $wpdb->prefix . 'joup_license_product'), ARRAY_A);
        if ($wpdb->last_error !== '') {
            throw new \RuntimeException('Could not load products.');
        }
        return array_map(static fn(array $row): array => json_decode($row['configuration'], true, 16, JSON_THROW_ON_ERROR), $rows);
    }
    /** @inheritDoc */
    public function replaceAll(array $products): void {
        global $wpdb;
        if ($wpdb->query('START TRANSACTION') === false) {
            throw new \RuntimeException('Could not start the product save.');
        }
        try {
            if ($wpdb->query($wpdb->prepare('DELETE FROM %i', $wpdb->prefix . 'joup_license_product')) === false) {
                throw new \RuntimeException('Could not replace products.');
            }
            foreach ($products as $product) {
                if ($wpdb->insert($wpdb->prefix . 'joup_license_product', ['product_id' => $product['id'], 'edition' => $product['edition'],
                    'name' => $product['name'], 'description' => $product['description'],
                    'configuration' => json_encode($product, JSON_THROW_ON_ERROR)]) === false) {
                    throw new \RuntimeException('Could not save a product.');
                }
            }
            if ($wpdb->query('COMMIT') === false) {
                throw new \RuntimeException('Could not commit products.');
            }
        } catch (\Throwable $error) {
            $wpdb->query('ROLLBACK');
            throw $error;
        }
    }
}
