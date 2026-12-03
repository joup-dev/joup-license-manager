=== Joup LicenseManager ===
Contributors: joup
Tags: licenses, rest-api, administration
Requires at least: 6.2
Requires PHP: 8.1
Stable tag: 27.0.0-beta.1
License: MIT
License URI: https://opensource.org/license/mit

Manage products and issue signed offline licenses with version limits, time limits, or both.

== Description ==

Configure multiple product editions with names, descriptions and signing keys.
Choose Version Locked for lifetime access to a version range, Time Locked for
access to any version until expiry, or Version and Time Locked for both limits.

First activation creates three editable sample products with descriptions and a
shared example RSA key pair generated uniquely for that installation. The pair
is stored in a PHP-protected file under the default
wp-content/uploads/joup-licenses/sample/ folder and reused on reactivation.
The signing-key table stores only public keys and absolute file paths. Product configuration and issued licenses use separate database
tables. Changing a product never rewrites previously issued licenses.

Generate licenses manually or through an authenticated REST API. API clients have
product-edition scopes, short-lived access tokens and renewable access through a
longer-lived refresh credential. The requesting system handles payment before
requesting a license. A portable client handles renewal and offline verification.

Private RSA keys remain on the publisher server in protected files. Folder
changes affect new files only; existing key records keep their absolute paths. Clients verify RSA/SHA-256
signatures with an embedded public key. PHP OpenSSL is required; unavailable
OpenSSL disables configuration controls and license generation.

== Installation ==

1. Install and activate the complete package on the publisher's site.
2. Open Settings > Joup LicenseManager.
3. Edit a sample or add a product edition, description and license policy.
4. Keep the default Private Folder or choose another accessible folder. Generate a named key pair or import a private PEM; its public key is derived automatically.
5. Generate licenses manually or create scoped API credentials for a trusted requesting system.

== Frequently Asked Questions ==

= Can a lifetime license exclude future major versions? =

Yes. Choose Version Locked. For Version 3.x, use minimum 3.0.0 and maximum 4.0.0.
The minimum is included and the maximum is excluded. Leave either blank for no limit. The license never expires but does not
permit Version 4.0.0 or later.

= Do the samples have signing keys? =

Yes. Activation generates a shared example key pair unique to the installation
and saves it as a randomly named PHP-protected file. Only public metadata and
the absolute file path are stored in the signing-key table. Samples can issue licenses when requested;
activation does not issue licenses. Use private-key files for production products.

= Does API credential renewal extend an issued license? =

No. API credentials authenticate requests. Issued licenses retain their signed
version limits and expiration date independently.

= Does the issuer handle payment? =

No. The authenticated requesting system must handle payment before calling the
API. The issuer does not check payments, count activations or revoke offline licenses.

== Changelog ==

= 27.0.0-beta.1 =
* Initial testing release with manual generation and authenticated REST issuance.

== License and warranty ==

Copyright John Upchurch. Licensed under MIT. Retain copyright and license notices.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR IMPLIED.
It is not guaranteed to meet your intended use. To the extent allowed by law, the
authors and copyright holders are not liable for damages or other liability arising
from use of the software. See LICENSE for the full MIT terms.
