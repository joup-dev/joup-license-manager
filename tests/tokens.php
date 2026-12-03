<?php

/**
 * Joup License Issuer
 *
 * Verify automatic access renewal, hashed refresh credentials, revocation and bounded retries.
 *
 * File: tokens.php
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */
declare(strict_types=1);

require __DIR__ . '/fixtures/bootstrap.php';

use JOUP\LicenseIssuer\Application\ApiTokens;
use JOUP\LicenseIssuer\Client\LicenseClient;

$now = 1800000000;
$clock = static function () use (&$now): int { return $now; };
$records = new IssuerTestTokenClients();
$server = new ApiTokens($records, str_repeat('separate-server-secret', 2), $clock);
$credentials = $server->issue('Payment integration', ['joup-queue|pro']);
issuerCheck($server->authenticate($credentials['access_token'])['products'] === ['joup-queue|pro'], 'Access tokens authenticate only their assigned product editions');
issuerCheck(!str_contains(json_encode($records->clients), $credentials['refresh_token'])
    && !str_contains(json_encode($records->clients), $credentials['access_token'])
    && !str_contains(json_encode($server->listClients()), 'refresh_hash'), 'Server stores only refresh hashes and lists metadata without credentials');
$changed = substr($credentials['access_token'], 0, -1) . (str_ends_with($credentials['access_token'], 'a') ? 'b' : 'a');
issuerCheck($server->authenticate($changed) === null, 'Changed access signatures do not authenticate');
$stored = $records->clients;
$first = $server->refresh($credentials['client_id'], $credentials['refresh_token']);
$second = $server->refresh($credentials['client_id'], $credentials['refresh_token']);
issuerCheck($first['access_token'] !== $second['access_token'] && $server->authenticate($first['access_token']) !== null
    && $server->authenticate($second['access_token']) !== null && $records->clients === $stored && $records->writes === 1,
    'Concurrent renewal creates distinct valid access tokens without rewriting or rotating refresh storage');
$now += ApiTokens::ACCESS_SECONDS;
issuerCheck($server->authenticate($credentials['access_token']) === null, 'Access tokens expire at the exact deadline');
$renewed = $server->refresh($credentials['client_id'], $credentials['refresh_token']);
issuerCheck($server->authenticate($renewed['access_token']) !== null, 'A valid refresh credential reconnects after access expiry');
issuerReject(fn() => $server->refresh($credentials['client_id'], str_repeat('a', 64)), 'Incorrect refresh credentials are rejected');
$requests = [];
$saved = [];
$post = static function (string $url, array $body, array $headers) use ($server, &$requests): array {
    $requests[] = [$url, $body, $headers];
    if (str_ends_with($url, '/token')) {
        try {
            return ['status' => 200, 'body' => $server->refresh($body['client_id'], $body['refresh_token'])];
        } catch (InvalidArgumentException) {
            return ['status' => 401, 'body' => []];
        }
    }
    $token = substr($headers['Authorization'] ?? '', 7);
    return $server->authenticate($token) !== null ? ['status' => 201, 'body' => ['license' => 'signed-result']] : ['status' => 401, 'body' => []];
};
$client = new LicenseClient('https://issuer.test', $credentials, static function (array $tokens) use (&$saved): void { $saved = $tokens; }, $post, $clock);
issuerCheck($client->requestLicense(['product' => 'joup-queue'])['license'] === 'signed-result'
    && count($requests) === 2 && str_ends_with($requests[0][0], '/token')
    && $saved['refresh_token'] === $credentials['refresh_token'], 'Client refreshes expired access automatically and preserves its longer-lived secret');
$client->requestLicense(['product' => 'joup-queue']);
issuerCheck(count($requests) === 3 && str_ends_with($requests[2][0], '/requests'), 'Valid cached access avoids unnecessary renewal');
$server->revoke($credentials['client_id']);
issuerCheck($server->authenticate($renewed['access_token']) === null, 'Revoking a client disables access tokens before their normal expiry');
issuerReject(fn() => $server->refresh($credentials['client_id'], $credentials['refresh_token']), 'Revocation also disables refresh');
issuerReject(fn() => $client->requestLicense(['product' => 'joup-queue']), 'Client reports revoked credentials without looping');
$expired = $server->issue('Expiring', ['joup-queue|pro']);
$now = $expired['refresh_expires_at'];
issuerReject(fn() => $server->refresh($expired['client_id'], $expired['refresh_token']), 'Refresh expires at the fixed 90-day deadline');
$always401 = 0;
$valid = $server->issue('Bounded retry', ['joup-queue|pro']);
$retry = new LicenseClient('https://issuer.test', $valid, static function (array $tokens): void {},
    static function (string $url, array $body, array $headers) use ($server, &$always401): array {
        $always401++;
        return str_ends_with($url, '/token') ? ['status' => 200, 'body' => $server->refresh($body['client_id'], $body['refresh_token'])] : ['status' => 401, 'body' => []];
    }, $clock);
issuerReject(fn() => $retry->requestLicense(['product' => 'joup-queue']), 'Repeated authorization failure is surfaced');
issuerCheck($always401 === 3, 'Only one refresh and one retry follow an unexpected HTTP 401');
foreach (['http://issuer.test', 'https://user@issuer.test', 'https://issuer.test?token=secret'] as $badUrl) {
    issuerReject(fn() => new LicenseClient($badUrl, $valid, static function (): void {}, $post), 'Client rejects insecure or credential-bearing URLs');
}
