<?php

/**
 * Joup License Issuer
 *
 * Persist requester tokens and send HTTPS JSON through the WordPress HTTP API.
 *
 * File: WpLicenseClient.php
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */
declare(strict_types=1);

namespace JOUP\LicenseIssuer\Client\Adapter\Wp;

use JOUP\LicenseIssuer\Client\LicenseClient;

/**
 * Keep WordPress calls in this adapter; credentials never appear in URLs or redirect requests.
 */
final class WpLicenseClient extends LicenseClient {

    /**
     * @param string $serverUrl HTTPS issuer site URL.
     * @param string $optionName Calling plugin's non-autoloaded credential option name.
     */
    public function __construct(string $serverUrl, string $optionName) {
        if (!preg_match('/\A[a-zA-Z0-9_-]{1,150}\z/', $optionName)) {
            throw new \InvalidArgumentException('Provide a valid credential option name.');
        }
        $credentials = \get_option($optionName, []);
        parent::__construct($serverUrl, is_array($credentials) ? $credentials : [],
                static function (array $tokens) use ($optionName): void {
                    if (!\update_option($optionName, $tokens, false) && \get_option($optionName) !== $tokens) {
                        throw new \RuntimeException('Could not save API credentials.');
                    }
                },
                static function (string $url, array $body, array $headers): array {
                    $response = \wp_remote_post($url, ['headers' => $headers + ['Content-Type' => 'application/json'],
                        'body' => json_encode($body, JSON_THROW_ON_ERROR), 'timeout' => 20, 'redirection' => 0, 'sslverify' => true]);
                    if (\is_wp_error($response)) {
                        throw new \RuntimeException('The license issuer could not be reached.');
                    }
                    $json = json_decode(\wp_remote_retrieve_body($response), true);
                    return ['status' => (int) \wp_remote_retrieve_response_code($response), 'body' => is_array($json) ? $json : []];
                });
    }
}
