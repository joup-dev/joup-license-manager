<?php

/**
 * Simulate a PHP installation without OpenSSL for settings-boundary tests.
 *
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 */
declare(strict_types=1);

namespace JOUP\LicenseIssuer\Infrastructure\Signing;

/**
 * @param string $extension Requested PHP extension.
 * @return bool False for OpenSSL; other extensions retain their real availability.
 */
function extension_loaded(string $extension): bool {
    return !($extension === 'openssl' && ($GLOBALS['issuer_openssl_missing'] ?? false)) && \extension_loaded($extension);
}
