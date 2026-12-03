<?php

/**
 * Joup License Issuer
 *
 * Store token-client JSON in separate non-autoloaded WordPress options.
 *
 * File: WpTokenClients.php
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */
declare(strict_types=1);

namespace JOUP\LicenseIssuer\Infrastructure\Persistence\TokenClients\Wp;

use JOUP\LicenseIssuer\Infrastructure\Persistence\TokenClients\TokenClients;

/**
 * Per-client creation/deletion needs no shared map, write lock or schema installer.
 */
final class WpTokenClients extends TokenClients {
    private const PREFIX = 'joup_license_issuer_client_';

    /** @inheritDoc */
    public function add(array $client): void {
        if (!\add_option(self::PREFIX . $client['id'], json_encode($client, JSON_THROW_ON_ERROR), '', false)) {
            throw new \RuntimeException('Could not save the API client.');
        }
    }

    /** @inheritDoc */
    public function get(string $id): ?array {
        return $this->decode(\get_option(self::PREFIX . $id, ''));
    }

    /** @inheritDoc */
    public function listClients(): array {
        global $wpdb;
        $values = $wpdb->get_col($wpdb->prepare('SELECT option_value FROM %i WHERE option_name LIKE %s ORDER BY option_id DESC',
                $wpdb->options, $wpdb->esc_like(self::PREFIX) . '%'));
        if ($wpdb->last_error !== '') {
            throw new \RuntimeException('Could not list API clients.');
        }
        $clients = [];
        foreach ($values as $value) {
            $client = $this->decode($value);
            if ($client !== null) {
                $clients[] = $client;
            }
        }
        return $clients;
    }

    /** @inheritDoc */
    public function revoke(string $id): void {
        if (!\delete_option(self::PREFIX . $id) && \get_option(self::PREFIX . $id, null) !== null) {
            throw new \RuntimeException('Could not revoke the API client.');
        }
    }

    /**
     * @param mixed $json Stored JSON string, or an unavailable/corrupt option.
     * @return array<string,mixed>|null Decoded record; corrupted storage never authenticates a client.
     */
    private function decode(mixed $json): ?array {
        if (!is_string($json)) {
            return null;
        }
        $value = json_decode($json, true, 8);
        return is_array($value) ? $value : null;
    }
}
