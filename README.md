# Joup LicenseManager

Publisher-side product configuration, manual license generation and authenticated
REST issuance. Customer software uses the portable `src/Client` API to request and
verify licenses. Copyright John Upchurch. MIT; retain copyright and license notices.

## Administration

**Settings > Joup LicenseManager** contains three tabs:

- **Products** is the default tab. Create Product automatically generates and
  assigns a private/public key pair. Product names link to details with paged
  license history for that product and edition, including licenses issued under
  previously assigned keys. Edit preserves the current assignment. API Clients
  opens a secondary view here.
- **Licenses** lists issuance records, newest first, with 25 per page. Expand a
  record to see its product information, signed restrictions, license and the
  public key saved at issuance. Create License opens its own form.
- **Advanced** contains Private Folder, named key pairs and product assignments.
  Advanced users can create/import keys, assign existing keys to products, and
  delete unassigned pairs. The compact Keys list links to a detail page with
  the public key, a Hidden / Click to view private-key cover, and products
  currently assigned to that key. Licenses are displayed under product details. Private PEM is fetched only after explicit administrator
  authorization and a nonce-protected POST; it is not embedded in initial HTML.
  Hide Private Key clears it from the display. Deletion removes the record and its private file;
  assigned keys must be reassigned first. Issued licenses retain their original
  public-key snapshot and remain verifiable after key deletion.


Key text areas are at least 15 lines tall. Issuance history stores the original
public key, so changing a product’s selected key does not change historical
license displays. Older records without a saved public key say so instead of
substituting a potentially different current key.

## Products and license modes

Each product edition has a stable Product ID, Product Name, Description, Edition,
License Mode, version boundaries, License Period and signing configuration.
Descriptions explain the product to administrators; they are not signed claims.

| Mode | Versions | Expiration |
| --- | --- | --- |
| Version Locked | Configured range | Never |
| Time Locked | Any version | Calculated from configured period and start date |
| Version and Time Locked | Configured range | Calculated from configured period and start date |

Minimum Version (>=) includes the minimum; Maximum Version (<) excludes the
maximum. Leave either blank for no limit. For Version 3.x, enter `3.0.0` as the
minimum and `4.0.0` as the maximum. Version Locked licenses carry an explicit policy
and a blank expiry, rather than an artificial far-future date. Time Locked
products must leave both version limits blank. Both conditions must pass for a
combined license. Dates use UTC and include the complete expiry day.

The first activation creates three clearly labeled sample products covering
these modes. They use a shared example RSA pair generated separately for each
installation with OpenSSL’s operating-system-backed secure random generator.
The private key is stored in `sample/<random-name>.php` beneath the default
`wp-content/uploads/joup-licenses/` folder. The database stores its public key
and absolute file path, not private material. The sample file is created once,
not shipped in the package, and survives plugin-directory updates.
The private key is never copied into product records or displayed in the form.
Reactivation reuses the pair, preserving existing example licenses. Reactivation does not restore deleted samples
or overwrite edited products.

## Storage and installation

The installer creates three site-prefixed tables:

- `joup_license_key_pair`: named key-pair records with public PEM and an
  absolute private-file path. Lists
  never include private PEM.
- `joup_license_product`: configured product editions and their policies.
- `joup_license`: immutable issuance history, including the signed license and
  its public claims. Editing or deleting a product does not change this history
  or invalidate an already signed offline license.

There is one CurrentSchema table file per table. Product examples belong in
`CurrentSchema/seed/joup_license_product.php`, separately from schema declarations.
This is a fresh testing baseline; it does not migrate the previous option-based
product configuration. Activate the plugin to install its tables.

Install the complete package and open **Settings > Joup LicenseManager**. PHP 8.1,
WordPress 6.2 and PHP OpenSSL are required. Missing OpenSSL disables the settings
controls and blocks saves and signing with a clear message.

## Private folder and signing keys

On first activation, **Private Folder** defaults to WordPress’s uploads base
plus `/joup-licenses/`. The shared sample key lives in its `sample/` subfolder.
The folders get blank `index.html` and `index.php` files without overwriting existing indexes.
Generated private keys use random `.php` filenames with owner-only permissions.

Home-relative paths resolve internally from the PHP account home. Absolute
paths are also accepted. Saving creates missing folders. Browse opens an administrator-only server-folder picker. The folder contents appear as links in a bordered, scrolling list. Click a folder to browse inside. The `..` entry opens the parent folder.
Create Folder creates a named child in the current folder, adds both blank
indexes, and highlights it. Select Folder then saves it immediately. Current Folder is a clickable path, with the home folder grouped into a single link. Folder and path links underline on hover or keyboard focus.
A green check indicates PHP can access, read and write the folder; a red X shows an error. Failed saves
keep the previous setting.

**Generate Key Pair** creates and saves a new private/public pair with OpenSSL’s
secure random generator. To import a pair, enter its private RSA PEM in
**Private Key** and choose **Save Key Pair**. The matching public key is derived
and displayed; the private key is not displayed again. Generated and imported
keys both use the same protected file storage.

Every new private file begins with `<?php exit; ?>` on its own line, followed by
PEM data. The reader strips that exact guard as text and never includes or
executes key files. Existing PEM file references remain readable.

Changing Private Folder affects only new files. Each key record retains its
absolute path, so old keys and issued licenses continue to work. Existing keys
are immutable; add a new named pair to use another key for future issuance.
Private keys are no longer stored in the database or options, and no database
encryption constant is needed. Back up the key files along with the database.
Embed only public keys in customer software.

## Authenticated customer API

Create an API Client on the settings page and select its allowed product editions.
Copy the displayed credential JSON once into the requesting system's private
configuration. Do not distribute these credentials with public plugin source.
The issuer stores only a hash of the refresh secret.

- `POST /wp-json/joup-license-issuer/v1/requests` accepts a Bearer access token
  and JSON `product`, optional `edition`, `customer` and `version`.
  The configured product owns the mode, version bounds and duration. The caller
  cannot supply its own keys, dates or policy. Issuance returns HTTP 201.
- `POST /wp-json/joup-license-issuer/v1/token` accepts JSON `client_id` and
  `refresh_token`, returning a new access token. Access tokens last 15 minutes.
  The refresh credential lasts 90 days from creation and is not rotated on each
  use. Create replacement credentials when it expires. Revoking a client stops
  both access and renewal.
- `POST /wp-json/joup-license-issuer/v1/licenses` is the publisher administrator
  endpoint. It uses WordPress administrator authentication and permits a Start Date while deriving expiry from the configured policy.
  Both endpoints reject expiry and license-ID overrides. License IDs are generated
  by the issuer. Browser forms
  use administrator capabilities and separate action nonces.

Credential endpoints require HTTPS except in explicitly local WordPress
environments. The supplied client always requires HTTPS, verifies certificates
and refuses redirects. Credentials never belong in query strings. WordPress user
login alone does not grant access to the customer request endpoint.

The requesting system handles payment **before** requesting a license. The issuer
issues authenticated requests immediately; it does not check payments or require
manual approval. API credential expiry is independent of issued-license expiry.
There is no activation counting or remote revocation of offline licenses.

## Client API

```php
use JOUP\LicenseIssuer\Client\LicenseClient;
use JOUP\LicenseIssuer\Client\LicenseVerifier;

$client = LicenseClient::create('https://issuer.example', 'my_plugin_license_api');
// During connection setup only: $client->setCredentials($credentialJsonArray);

// Call only after the requesting system has handled payment.
$issued = $client->requestLicense([
    'product' => 'sample-version',
    'edition' => 'pro',
    'customer' => 'Customer name',
]);
$result = (new LicenseVerifier($embeddedPublicKey, 'sample-version', 'pro', '3.2.1'))
    ->verify($issued['license']);
```

The client stores credentials in a caller-owned, nonautoloaded WordPress option.
It renews access on demand and retries an unexpected HTTP 401 only once. There is
no polling job. Non-WordPress callers can supply persistence and transport
callbacks to the constructor. Offline verification requires only the embedded
public key, expected product/edition and installed version.

## Checks

Run these commands from the plugin repository root. The issuance and product tests use a sibling checkout at `../joup-queue`.

```sh
php tests/issuance.php
php tests/products.php
php tests/license-modes.php
php tests/private-folder.php
php tests/file-keys.php
php tests/adapters.php
php tests/tokens.php
php tests/admin-tabs.php
php tests/folder-picker.php
node tests/folder-picker.cjs
node tests/license-policy.cjs
php tests/key-detail.php
node tests/key-detail.cjs
```

From the parent `jayaguru.org` repository, with local Docker running:

```sh
cd wordpress-docker
docker compose run --rm --no-deps wpcli wp --skip-plugins --skip-themes eval 'require "/var/www/plugin-tests/joup-license-manager/tests/wordpress.php";'
```

The integration check uses disposable product/license tables, signing keys and
API credentials. It verifies real REST dispatch, product scope, automatic token
renewal, revocation and license history, then cleans up its temporary records.
