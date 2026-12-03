<?php

/**
 * Joup License Issuer
 *
 * Authenticate requester access tokens and keep publisher administration under WordPress capabilities.
 *
 * File: WpLicenseIssuerRestAdapter.php
 * Copyright John Upchurch
 * Licensed under MIT. Retain copyright and license notices.
 *
 * @license MIT See LICENSE.
 */
declare(strict_types=1);

namespace JOUP\LicenseIssuer\Ui\Flow\License\Adapter\Rest\Wp;

use JOUP\LicenseIssuer\Application\ApiTokens;
use JOUP\LicenseIssuer\Ui\Flow\License\Endpoint\Action\LicenseIssuerAction;
use JOUP\LicenseIssuer\Ui\Flow\License\LicenseIssuerApi;

/**
 * Accept authenticated POST JSON only; issuance and authenticated requester routes never return private keys.
 */
final class WpLicenseIssuerRestAdapter extends LicenseIssuerApi {
    public const REST_NAMESPACE = 'joup-license-issuer/v1';
    public const ROUTE = '/licenses';
    public const REQUEST_ROUTE = '/requests';
    public const TOKEN_ROUTE = '/token';

    /**
     * @param LicenseIssuerAction $action Validated shared signing operation.
     */
    public function __construct(private readonly LicenseIssuerAction $action) {
    }

    /** @inheritDoc */
    protected function register(): void {
        if (\did_action('rest_api_init') > 0) {
            $this->registerRoutes();
        } else {
            \add_action('rest_api_init', [$this, 'registerRoutes']);
        }
    }

    /**
     * @return void Register authenticated POST issuance only, using WordPress authentication.
     */
    public function registerRoutes(): void {
        \register_rest_route(self::REST_NAMESPACE, self::ROUTE, [
            'methods' => \WP_REST_Server::CREATABLE,
            'permission_callback' => [$this, 'authorize'],
            'callback' => [$this, 'handleAction'],
        ]);
        \register_rest_route(self::REST_NAMESPACE, self::REQUEST_ROUTE, [
            'methods' => \WP_REST_Server::CREATABLE,
            'permission_callback' => [$this, 'authorizeRequest'],
            'callback' => [$this, 'handleRequest'],
        ]);
        \register_rest_route(self::REST_NAMESPACE, self::TOKEN_ROUTE, [
            'methods' => \WP_REST_Server::CREATABLE,
            'permission_callback' => [$this, 'authorizeTransport'],
            'callback' => [$this, 'handleRefresh'],
        ]);
    }

    /**
     * WordPress validates Application Passwords or cookie/nonces before this capability check.
     * @return bool|\WP_Error True for authorized publishers; otherwise 401 or 403.
     */
    public function authorize(): bool|\WP_Error {
        return \current_user_can('manage_options') ? true : new \WP_Error('joup_license_forbidden',
                'You do not have permission to issue licenses.', ['status' => \rest_authorization_required_code()]);
    }

    /**
     * @param \WP_REST_Request $request Bearer-authenticated request; WordPress login grants no request access.
     * @return bool|\WP_Error True only for a valid client access token over HTTPS.
     */
    public function authorizeRequest(\WP_REST_Request $request): bool|\WP_Error {
        $transport = $this->authorizeTransport();
        if ($transport !== true) {
            return $transport;
        }
        return $this->client($request) !== null ? true : new \WP_Error('joup_license_authentication_required',
                'Provide a valid Bearer access token.', ['status' => 401]);
    }

    /**
     * @return bool|\WP_Error Require TLS for bearer and refresh credentials; explicitly local development may use HTTP.
     */
    public function authorizeTransport(): bool|\WP_Error {
        return \is_ssl() || \wp_get_environment_type() === 'local' ? true : new \WP_Error('joup_license_https_required',
                'License API credentials require HTTPS.', ['status' => 403]);
    }

    /**
     * @param \WP_REST_Request $request JSON refresh credential exchange.
     * @return \WP_REST_Response|\WP_Error New short-lived access token, or a non-cacheable credential error.
     */
    public function handleRefresh(\WP_REST_Request $request): \WP_REST_Response|\WP_Error {
        $transport = $this->authorizeTransport();
        if ($transport !== true) {
            return $transport;
        }
        $input = $request->get_json_params();
        if (!$request->is_json_content_type() || !is_array($input) || array_diff(array_keys($input), ['client_id', 'refresh_token']) !== []
                || !is_string($input['client_id'] ?? null) || !is_string($input['refresh_token'] ?? null)) {
            return new \WP_Error('joup_license_invalid_refresh', 'Provide client_id and refresh_token as JSON text fields.', ['status' => 400]);
        }
        try {
            return new \WP_REST_Response(ApiTokens::create()->refresh($input['client_id'], $input['refresh_token']), 200,
                    ['Cache-Control' => 'no-store, private', 'Pragma' => 'no-cache']);
        } catch (\InvalidArgumentException $error) {
            return new \WP_Error('joup_license_invalid_credentials', $error->getMessage(), ['status' => 401]);
        } catch (\Throwable) {
            return new \WP_Error('joup_license_unavailable', 'Token renewal is unavailable.', ['status' => 503]);
        }
    }

    /**
     * @param \WP_REST_Request $request HTTP headers only; query/body tokens are never accepted.
     * @return array{id:string,products:list<string>}|null Verified token scope.
     */
    private function client(\WP_REST_Request $request): ?array {
        $header = $request->get_header('authorization') ?? '';
        return preg_match('/\ABearer ([^\s]+)\z/i', trim($header), $match) ? ApiTokens::create()->authenticate($match[1]) : null;
    }

    /**
     * @param \WP_REST_Request $request Post-payment request from an authenticated client.
     * @return \WP_REST_Response|\WP_Error Configured product terms issued immediately; payment is the caller’s responsibility.
     */
    public function handleRequest(\WP_REST_Request $request): \WP_REST_Response|\WP_Error {
        return $this->dispatch($request, true);
    }

    /**
     * @param \WP_REST_Request $request Authenticated JSON request containing public claims only.
     * @return \WP_REST_Response|\WP_Error Signed token on success, 400 for invalid input or 503 for unavailable signing.
     */
    public function handleAction(\WP_REST_Request $request): \WP_REST_Response|\WP_Error {
        return $this->dispatch($request, false);
    }

    /**
     * @param \WP_REST_Request $request Decoded input supplied by WordPress.
     * @param bool $requestOnly Whether the caller is limited to the configured product period.
     * @return \WP_REST_Response|\WP_Error Public signature data or a bounded failure response.
     */
    private function dispatch(\WP_REST_Request $request, bool $requestOnly): \WP_REST_Response|\WP_Error {
        $permission = $requestOnly ? $this->authorizeRequest($request) : $this->authorize();
        if ($permission !== true) {
            return $permission;
        }
        if (!$request->is_json_content_type()) {
            return new \WP_Error('joup_license_json_required', 'Send a JSON object with Content-Type: application/json.', ['status' => 400]);
        }
        try {
            $result = $requestOnly ? $this->action->handleLicenseRequest($request->get_json_params(), $this->client($request)['products'] ?? [])
                    : $this->action->handleActionRequest($request->get_json_params());
            return new \WP_REST_Response($result->toArray(), 201, ['Cache-Control' => 'no-store, private']);
        } catch (\DomainException $error) {
            return new \WP_Error('joup_license_scope', $error->getMessage(), ['status' => 403]);
        } catch (\InvalidArgumentException $error) {
            return new \WP_Error('joup_license_invalid', $error->getMessage(), ['status' => 400]);
        } catch (\Throwable) {
            // Do not disclose signing paths, OpenSSL diagnostics or private material remotely.
            return new \WP_Error('joup_license_unavailable', 'License signing is unavailable. Check the issuer configuration.', ['status' => 503]);
        }
    }
}
