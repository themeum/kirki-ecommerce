<?php

namespace Kirki\Ecommerce\Payments;

use Exception;
use Kirki\Ecommerce\Framework\Supports\Facades\Http;
use Throwable;

defined('ABSPATH') || exit;

/**
 * Thin client for the Amazon Pay API, version 2.
 *
 * Every request is signed. No message from this class holds a URL, a header, or a request body,
 * so a log entry can never hold the signature.
 */
class AmazonpayClient
{
    /** @var AmazonpaySigner */
    protected AmazonpaySigner $signer;

    /** @var string */
    protected string $region;

    /** @var bool */
    protected bool $sandbox;

    /** @var string */
    protected string $public_key_id;

    /**
     * @param AmazonpaySigner $signer        The request signer.
     * @param string          $region        One of the AmazonpayConstant::REGION_* values.
     * @param bool            $sandbox       Whether to use the sandbox environment.
     * @param string          $public_key_id The Public Key ID. A SANDBOX- or LIVE- prefix sets the environment.
     */
    public function __construct(AmazonpaySigner $signer, string $region, bool $sandbox, string $public_key_id)
    {
        $this->signer = $signer;
        $this->region = isset(AmazonpayConstant::REGIONS[$region]) ? $region : AmazonpayConstant::DEFAULT_REGION;
        $this->sandbox = $sandbox;
        $this->public_key_id = $public_key_id;
    }

    /**
     * Get a checkout session.
     *
     * @param string $session_id The checkout session ID.
     * @return array<string, mixed>
     * @throws AmazonpayRejectedException      If Amazon Pay refuses the request.
     * @throws AmazonpayUnknownResultException If the request has no clear result.
     */
    public function get_checkout_session(string $session_id): array
    {
        return $this->send('GET', AmazonpayConstant::CHECKOUT_SESSIONS_PATH . rawurlencode($session_id));
    }

    /**
     * Complete a checkout session, which runs its payment intent.
     *
     * @param string                $session_id    The checkout session ID.
     * @param array<string, string> $charge_amount The amount and currencyCode. They must match the session.
     * @return array<string, mixed>
     * @throws AmazonpayRejectedException      If Amazon Pay refuses the request.
     * @throws AmazonpayUnknownResultException If the request has no clear result.
     */
    public function complete_checkout_session(string $session_id, array $charge_amount): array
    {
        return $this->send(
            'POST',
            AmazonpayConstant::CHECKOUT_SESSIONS_PATH . rawurlencode($session_id) . AmazonpayConstant::COMPLETE_PATH,
            ['chargeAmount' => $charge_amount]
        );
    }

    /**
     * Get a charge.
     *
     * @param string $charge_id The charge ID.
     * @return array<string, mixed>
     * @throws AmazonpayRejectedException      If Amazon Pay refuses the request.
     * @throws AmazonpayUnknownResultException If the request has no clear result.
     */
    public function get_charge(string $charge_id): array
    {
        return $this->send('GET', AmazonpayConstant::CHARGES_PATH . rawurlencode($charge_id));
    }

    /**
     * Start a refund.
     *
     * @param array<string, mixed> $payload         The chargeId and refundAmount.
     * @param string               $idempotency_key The idempotency key, at most 32 characters.
     * @return array<string, mixed>
     * @throws AmazonpayRejectedException      If Amazon Pay refuses the request.
     * @throws AmazonpayUnknownResultException If the request has no clear result.
     */
    public function create_refund(array $payload, string $idempotency_key): array
    {
        return $this->send('POST', AmazonpayConstant::REFUNDS_PATH, $payload, $idempotency_key);
    }

    /**
     * Get a refund.
     *
     * @param string $refund_id The refund ID.
     * @return array<string, mixed>
     * @throws AmazonpayRejectedException      If Amazon Pay refuses the request.
     * @throws AmazonpayUnknownResultException If the request has no clear result.
     */
    public function get_refund(string $refund_id): array
    {
        return $this->send('GET', AmazonpayConstant::REFUNDS_PATH . '/' . rawurlencode($refund_id));
    }

    /**
     * Get the base URL for this region and environment, without a trailing slash.
     *
     * @return string
     */
    public function base_url(): string
    {
        $url = 'https://' . AmazonpayConstant::REGIONS[$this->region]['host'];

        if (!$this->has_environment_key()) {
            $url .= '/' . ($this->sandbox ? AmazonpayConstant::ENVIRONMENT_SANDBOX : AmazonpayConstant::ENVIRONMENT_LIVE);
        }

        return $url . '/' . AmazonpayConstant::API_VERSION;
    }

    /**
     * Determine whether the Public Key ID sets the environment itself.
     *
     * @return bool
     */
    public function has_environment_key(): bool
    {
        return strpos($this->public_key_id, AmazonpayConstant::KEY_PREFIX_SANDBOX) === 0
            || strpos($this->public_key_id, AmazonpayConstant::KEY_PREFIX_LIVE) === 0;
    }

    /**
     * Send a signed request.
     *
     * @param string                    $method          The HTTP method.
     * @param string                    $path            The path after the API version.
     * @param array<string, mixed>|null $payload         The JSON body, or null for no body.
     * @param string                    $idempotency_key The idempotency key, or empty for none.
     * @return array<string, mixed>
     * @throws AmazonpayRejectedException      If Amazon Pay refuses the request.
     * @throws AmazonpayUnknownResultException If the request has no clear result.
     */
    protected function send(string $method, string $path, ?array $payload = null, string $idempotency_key = ''): array
    {
        $url = $this->base_url() . $path;
        $body = $payload === null ? '' : (string) wp_json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $headers = [
            AmazonpayConstant::HEADER_ACCEPT => AmazonpayConstant::CONTENT_TYPE,
            AmazonpayConstant::HEADER_CONTENT_TYPE => AmazonpayConstant::CONTENT_TYPE,
            AmazonpayConstant::HEADER_DATE => $this->now(),
            AmazonpayConstant::HEADER_HOST => AmazonpayConstant::REGIONS[$this->region]['host'],
            AmazonpayConstant::HEADER_REGION => AmazonpayConstant::REGIONS[$this->region]['api_region'],
        ];

        if ($idempotency_key !== '') {
            $headers[AmazonpayConstant::HEADER_IDEMPOTENCY_KEY] = $idempotency_key;
        }

        try {
            $headers[AmazonpayConstant::HEADER_AUTHORIZATION] = $this->signer->authorization($method, $url, $headers, $body);
        } catch (Exception $e) {
            throw AmazonpayRejectedException::with_reason($e->getMessage(), ''); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Caught inside Amazonpay, which logs the message or wraps it with throw_anyway(); it never reaches output from here.
        }

        // The client sets its own Content-Type header, and with_headers() matches names by case,
        // so a signed "content-type" goes through content_type() or with_body(). A second
        // Content-Type header makes Amazon Pay refuse the request with an HTML 400 page.
        try {
            $request = Http::with_headers($this->without_content_type($headers))->timeout(AmazonpayConstant::TIMEOUT_SECONDS);
            $response = $method === 'GET'
                ? $request->content_type(AmazonpayConstant::CONTENT_TYPE)->get($url)
                : $request->with_body($body, AmazonpayConstant::CONTENT_TYPE)->post($url);
        } catch (Throwable $e) {
            throw $this->unknown_result();
        }

        return $this->decode($response);
    }

    /**
     * Get the decoded body of a response, or throw for a refusal or an unclear result.
     *
     * @param mixed $response The HTTP response.
     * @return array<string, mixed>
     * @throws AmazonpayRejectedException      If Amazon Pay refuses the request.
     * @throws AmazonpayUnknownResultException If the response has no clear result.
     */
    protected function decode($response): array
    {
        $status = (int) $response->status();
        $body = $response->json();

        if ($status >= AmazonpayConstant::FIRST_SERVER_ERROR_STATUS || in_array($status, AmazonpayConstant::UNKNOWN_RESULT_STATUSES, true) || !is_array($body)) {
            throw $this->unknown_result();
        }

        if ($status >= 200 && $status < 300) {
            return $body;
        }

        $reason_code = is_string($body['reasonCode'] ?? null) ? $body['reasonCode'] : '';

        if ($reason_code === '') {
            throw $this->unknown_result();
        }

        $message = is_string($body['message'] ?? null) && $body['message'] !== ''
            ? $reason_code . ': ' . $body['message']
            : $reason_code;

        throw AmazonpayRejectedException::with_reason($message, $reason_code); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Caught inside Amazonpay, which logs the message or wraps it with throw_anyway(); it never reaches output from here.
    }

    /**
     * Remove the content type from the headers, because the request body sets it.
     *
     * @param array<string, string> $headers The headers.
     * @return array<string, string>
     */
    protected function without_content_type(array $headers): array
    {
        unset($headers[AmazonpayConstant::HEADER_CONTENT_TYPE]);

        return $headers;
    }

    /**
     * Get the request time in the Amazon Pay format.
     *
     * @return string
     */
    protected function now(): string
    {
        return gmdate(AmazonpayConstant::DATE_FORMAT);
    }

    /**
     * Create the exception for a request with no clear result.
     *
     * @return AmazonpayUnknownResultException
     */
    protected function unknown_result(): AmazonpayUnknownResultException
    {
        return new AmazonpayUnknownResultException(__('Amazon Pay did not give a clear result.', 'kirki-ecommerce-amazon-pay'));
    }
}
