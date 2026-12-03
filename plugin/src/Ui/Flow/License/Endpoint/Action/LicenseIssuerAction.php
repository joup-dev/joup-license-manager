<?php

/**
 * Joup License Issuer
 *
 * Use trusted settings and shared application signing for every issuance transport.
 *
 * File: LicenseIssuerAction.php
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */
declare(strict_types=1);

namespace JOUP\LicenseIssuer\Ui\Flow\License\Endpoint\Action;

use JOUP\LicenseIssuer\Application\Dto\LicenseIssueRequestDto;
use JOUP\LicenseIssuer\Application\Dto\IssuedLicenseDto;
use JOUP\LicenseIssuer\Application\LicenseIssuerService;
use JOUP\LicenseIssuer\Application\Settings\LicenseIssuerSettings;
use JOUP\LicenseIssuer\Application\SigningKeys;
use JOUP\LicenseIssuer\Infrastructure\Persistence\Licenses\Licenses;
use JOUP\LicenseIssuer\Ui\Flow\License\LicenseIssuerRequest;

/**
 * Callers select a configured product edition; trusted publisher profiles own keys and entitlement limits.
 */
final class LicenseIssuerAction {

    /**
     * @param LicenseIssuerSettings $settings Publisher-controlled signing configuration.
     */
    public function __construct(private readonly LicenseIssuerSettings $settings) {
    }

    /**
     * @param mixed $input Unslashed signing fields shared by both adapters.
     * @return IssuedLicenseDto Public issuance result; exceptions contain no key material.
     */
    public function handleActionRequest(mixed $input): IssuedLicenseDto {
        return $this->issue(LicenseIssuerRequest::parseRequest($input));
    }

    /**
     * @param mixed $input Authenticated post-payment request; the caller is responsible for payment.
     * @param list<string> $allowedProducts Verified token product|edition scope.
     * @return IssuedLicenseDto Immediately issued configured terms, without payment checks or approval.
     */
    public function handleLicenseRequest(mixed $input, array $allowedProducts): IssuedLicenseDto {
        return $this->issue(LicenseIssuerRequest::parseRequest($input, true), $allowedProducts);
    }

    /**
     * @param array<string,string> $input Validated transport fields.
     * @param list<string>|null $allowedProducts Request scope, or null for publisher administrator issuance.
     * @return IssuedLicenseDto Signature over publisher-controlled product, edition, version range and dates.
     */
    private function issue(array $input, ?array $allowedProducts = null): IssuedLicenseDto {
        $product = $this->settings->getProduct($input['product'] ?? 'joup-queue', $input['edition'] ?? null);
        if ($allowedProducts !== null && !in_array($product->id . '|' . $product->edition, $allowedProducts, true)) {
            throw new \DomainException('This API client cannot request the selected product edition.');
        }
        if (isset($input['version']) && !$product->allowsVersion($input['version'])) {
            throw new \InvalidArgumentException('The requested software version is outside this product edition’s licensed range.');
        }
        if (($input['starts'] ?? '') !== '' && !preg_match('/\A(?:[0-9]{8}|[0-9]{4}-[0-9]{2}-[0-9]{2})\z/', $input['starts'])) {
            throw new \InvalidArgumentException('Start Date must use YYYYMMDD or YYYY-MM-DD.');
        }
        $starts = ($input['starts'] ?? '') === '' ? gmdate('Ymd') : str_replace('-', '', $input['starts']);
        $startDate = \DateTimeImmutable::createFromFormat('!Ymd', $starts, new \DateTimeZone('UTC'));
        if ($startDate === false || $startDate->format('Ymd') !== $starts) {
            throw new \InvalidArgumentException('Start Date must be a valid calendar date.');
        }
        $expires = $product->mode === 'version_locked' ? '' : $startDate->modify('+' . ($product->periodDays - 1) . ' days')->format('Ymd');
        $request = new LicenseIssueRequestDto($expires, $input['customer'] ?? '', $starts,
                $product->id, $product->edition, $product->name, $product->minimumVersion, $product->maximumVersion, $product->mode);
        $signer = SigningKeys::signer($product->signingKeyId);
        $license = (new LicenseIssuerService($signer))->issue($request);
        Licenses::create()->add($license, $signer->publicKey());
        return $license;
    }
}
