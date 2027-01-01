<?php

namespace Kirki\Ecommerce\Payments;

use Kirki\Ecommerce\Framework\Supports\Facades\Http;
use Throwable;

defined('ABSPATH') || exit;

/**
 * Thin client for the Afterpay Online API, version 2.
 *
 * No message from this class holds a URL, a header, or a request body, so a log entry can never
 * hold the Secret Key.
 */
class AfterpayClient
{
    /** @var string */
    protected string $merchant_id;

    /** @var string */
    protected string $secret_key;

    /** @var bool */
    protected bool $sandbox;

    /** @var string */
    protected string $user_agent;

    /**
     * @param string $merchant_id The Afterpay Merchant ID.
     * @param string $secret_key  The Afterpay Secret Key.
     * @param bool   $sandbox     Whether to use the sandbox host.
     * @param string $user_agent  The User-Agent header that Afterpay requires.
     */
    public function __construct(string $merchant_id, string $secret_key, bool $sandbox, string $user_agent)
    {
        $this->merchant_id = $merchant_id;
        $this->secret_key = $secret_key;
        $this->sandbox = $sandbox;
        $this->user_agent = $user_agent;
    }

    /**
     * Get the merchant configuration: the minimum and maximum amount.
     *
     * @return array<string, mixed>
     * @throws AfterpayRejectedException      If Afterpay refuses the request.
     * @throws AfterpayUnknownResultException If the request has no clear result.
     */
    public function get_configuration(): array
    {
        return $this->send('GET', AfterpayConstant::CONFIGURATION_PATH);
    }

    /**
     * Create a checkout.
     *
     * @param array<string, mixed> $payload The payload from AfterpayTransactionBuilder.
     * @return array<string, mixed>
     * @throws AfterpayRejectedException      If Afterpay refuses the request.
     * @throws AfterpayUnknownResultException If the request has no clear result.
     */
    public function create_checkout(array $payload): array
    {
        return $this->send('POST', AfterpayConstant::CHECKOUTS_PATH, $payload);
    }

    /**
     * Capture the full payment of an approved checkout. Afterpay makes this call idempotent on the token.
     *
     * @param string $token     The checkout token.
     * @param string $reference The merchant reference.
     * @return array<string, mixed>
     * @throws AfterpayRejectedException      If Afterpay refuses the request.
     * @throws AfterpayUnknownResultException If the request has no clear result.
     */
    public function capture_payment(string $token, string $reference): array
    {
        return $this->send('POST', AfterpayConstant::CAPTURE_PATH, ['token' => $token, 'merchantReference' => $reference], AfterpayConstant::LONG_TIMEOUT_SECONDS);
    }

    /**
     * Get the payment of a checkout token.
     *
     * @param string $token                   The checkout token.
     * @param bool   $successful_refunds_only Whether the refund list holds only accepted refunds.
     * @return array<string, mixed>
     * @throws AfterpayRejectedException      If Afterpay refuses the request, with not_found when no payment exists.
     * @throws AfterpayUnknownResultException If the request has no clear result.
     */
    public function get_payment_by_token(string $token, bool $successful_refunds_only = false): array
    {
        $path = AfterpayConstant::PAYMENTS_PATH . AfterpayConstant::PAYMENT_BY_TOKEN_PREFIX . rawurlencode($token);

        return $this->send('GET', $successful_refunds_only ? $path . AfterpayConstant::SUCCESSFUL_REFUNDS_QUERY : $path);
    }

    /**
     * Get a payment by its Afterpay order ID.
     *
     * @param string $order_id The Afterpay order ID.
     * @return array<string, mixed>
     * @throws AfterpayRejectedException      If Afterpay refuses the request.
     * @throws AfterpayUnknownResultException If the request has no clear result.
     */
    public function get_payment(string $order_id): array
    {
        return $this->send('GET', AfterpayConstant::PAYMENTS_PATH . rawurlencode($order_id));
    }

    /**
     * Refund a payment, in full or in part.
     *
     * @param string               $order_id The Afterpay order ID.
     * @param array<string, mixed> $payload  The amount, requestId and references.
     * @return array<string, mixed>
     * @throws AfterpayRejectedException      If Afterpay refuses the request.
     * @throws AfterpayUnknownResultException If the request has no clear result.
     */
    public function create_refund(string $order_id, array $payload): array
    {
        return $this->send('POST', AfterpayConstant::PAYMENTS_PATH . rawurlencode($order_id) . AfterpayConstant::REFUND_PATH, $payload, AfterpayConstant::LONG_TIMEOUT_SECONDS);
    }

    /**
     * Get the base URL for the environment, without a trailing slash.
     *
     * @return string
     */
    public function base_url(): string
    {
        return $this->sandbox ? AfterpayConstant::SANDBOX_BASE_URL : AfterpayConstant::LIVE_BASE_URL;
    }

    /**
     * Send an authorized request.
     *
     * @param string                    $method  The HTTP method.
     * @param string                    $path    The path.
     * @param array<string, mixed>|null $payload The JSON body, or null for no body.
     * @param int                       $timeout Seconds to wait for the response.
     * @return array<string, mixed>
     * @throws AfterpayRejectedException      If Afterpay refuses the request.
     * @throws AfterpayUnknownResultException If the request has no clear result.
     */
    protected function send(string $method, string $path, ?array $payload = null, int $timeout = AfterpayConstant::TIMEOUT_SECONDS): array
    {
        $url = $this->base_url() . $path;

        try {
            $request = Http::with_headers([
                'authorization' => 'Basic ' . base64_encode($this->merchant_id . ':' . $this->secret_key),
                'accept' => AfterpayConstant::CONTENT_TYPE,
                'user-agent' => $this->user_agent,
            ])->timeout($timeout);

            $response = $method === 'GET'
                ? $request->get($url)
                : $request->with_body((string) wp_json_encode($payload ?? [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), AfterpayConstant::CONTENT_TYPE)->post($url);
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
     * @throws AfterpayRejectedException      If Afterpay refuses the request.
     * @throws AfterpayUnknownResultException If the response has no clear result.
     */
    protected function decode($response): array
    {
        $status = (int) $response->status();
        $body = $response->json();

        if ($status >= 200 && $status < 300 && is_array($body)) {
            return $body;
        }

        if ($status === AfterpayConstant::STATUS_UNAUTHORIZED) {
            throw AfterpayRejectedException::with_error($this->error_message(is_array($body) ? $body : [], 'unauthorized'), 'unauthorized', $status); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Caught inside Afterpay, which logs the message or wraps it with throw_anyway(); it never reaches output from here.
        }

        $error_code = is_array($body) && is_string($body['errorCode'] ?? null) ? $body['errorCode'] : '';

        if (!in_array($status, AfterpayConstant::REJECTED_STATUSES, true) || $error_code === '') {
            throw $this->unknown_result();
        }

        throw AfterpayRejectedException::with_error($this->error_message($body, $error_code), $error_code, $status); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Caught inside Afterpay, which logs the message or wraps it with throw_anyway(); it never reaches output from here.
    }

    /**
     * Build the message of a refusal from the Afterpay error code, error ID and message.
     *
     * @param array<string, mixed> $body       The response body.
     * @param string               $error_code The Afterpay error code.
     * @return string
     */
    protected function error_message(array $body, string $error_code): string
    {
        $message = $error_code;

        if (is_string($body['message'] ?? null) && $body['message'] !== '') {
            $message .= ': ' . $body['message'];
        }

        if (is_string($body['errorId'] ?? null) && $body['errorId'] !== '') {
            $message .= ' (' . $body['errorId'] . ')';
        }

        return $message;
    }

    /**
     * Create the exception for a request with no clear result.
     *
     * @return AfterpayUnknownResultException
     */
    protected function unknown_result(): AfterpayUnknownResultException
    {
        return new AfterpayUnknownResultException(__('Afterpay did not give a clear result.', 'kirki-ecommerce-afterpay'));
    }
}
