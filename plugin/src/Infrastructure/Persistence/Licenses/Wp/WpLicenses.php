<?php

/**
 * Joup Product License Management
 *
 * Persist signed product license history.
 *
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 */
declare(strict_types=1);

namespace JOUP\LicenseIssuer\Infrastructure\Persistence\Licenses\Wp;

use JOUP\LicenseIssuer\Application\Dto\IssuedLicenseDto;
use JOUP\LicenseIssuer\Infrastructure\Persistence\Licenses\Licenses;

/** Append issuance records without modifying previously issued signed terms. */
final class WpLicenses extends Licenses {
    /** @inheritDoc */
    public function add(IssuedLicenseDto $license, string $publicKey): void {
        global $wpdb;
        if ($wpdb->insert($wpdb->prefix . 'joup_license', ['product_id' => $license->product, 'edition' => $license->edition,
            'license_id' => $license->licenseId, 'customer' => $license->customer, 'issued_at' => gmdate('Y-m-d H:i:s'),
            'license' => $license->license, 'public_key' => $publicKey, 'claims' => json_encode($license->toArray(), JSON_THROW_ON_ERROR)]) === false) {
            throw new \RuntimeException('Could not record the issued license.');
        }
    }
    /** @inheritDoc */
    public function listLicenses(int $page = 1): array {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare('SELECT id, product_id, edition, license_id, customer, issued_at, license, claims, public_key FROM %i ORDER BY id DESC LIMIT 26 OFFSET %d',
            $wpdb->prefix . 'joup_license', (max(1, $page) - 1) * 25), ARRAY_A);
        if ($wpdb->last_error !== '') { throw new \RuntimeException('Could not list issued licenses.'); }
        return $this->pageResult($rows);
    }

    /** @inheritDoc */
    public function listProductLicenses(string $productId, string $edition, int $page = 1): array {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare('SELECT id, product_id, edition, license_id, customer, issued_at, license, claims, public_key FROM %i WHERE product_id = %s AND edition = %s ORDER BY id DESC LIMIT 26 OFFSET %d',
            $wpdb->prefix . 'joup_license', $productId, $edition, (max(1, $page) - 1) * 25), ARRAY_A);
        if ($wpdb->last_error !== '') { throw new \RuntimeException('Could not list product licenses.'); }
        return $this->pageResult($rows);
    }

    /** @return array Decode immutable claims and use the extra row to determine whether another page exists. */
    private function pageResult(array $rows): array {
        $more = count($rows) > 25;
        $rows = array_slice($rows, 0, 25);
        foreach ($rows as &$row) { $row['claims'] = json_decode($row['claims'], true, 16, JSON_THROW_ON_ERROR); }
        unset($row);
        return ['items' => $rows, 'has_more' => $more];
    }
}
