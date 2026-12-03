<?php

/**
 * Joup Product License Management
 *
 * Provide safe sample product editions for the three licensing modes.
 *
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 */
declare(strict_types=1);

namespace JOUP\LicenseIssuer\Infrastructure\Persistence\Wp\Install\CurrentSchema\Seed;

use JOUP\LicenseIssuer\Application\Dto\LicenseProductDto;

/**
 * @return list<array<string,int|string>> Editable policy examples using installation-specific example keys, never a bundled private key.
 */
function joup_license_product(): array {
        $examples = [
            ['sample-version', 'Sample: Version 3 Lifetime', 'version_locked', '3.0.0', '4.0.0',
                'Lifetime access to Version 3.x.x. Version 4 and later are not licensed.'],
            ['sample-time', 'Sample: One Year, Any Version', 'time_locked', '', '',
                'Access to any version for 365 days from the license start date.'],
            ['sample-combined', 'Sample: Version 3 for One Year', 'version_time_locked', '3.0.0', '4.0.0',
                'Access to Version 3.x.x for 365 days. Both the version range and expiration date apply.'],
        ];
        $products = [];
        foreach ($examples as [$id, $name, $mode, $min, $max, $description]) {
            $products[] = LicenseProductDto::fromArray(['id' => $id, 'name' => $name, 'edition' => 'pro',
                'mode' => $mode, 'version_min' => $min, 'version_max' => $max,
                'description' => $description, 'signing_key_id' => 'example'])->toArray();
        }
        return $products;
    }
