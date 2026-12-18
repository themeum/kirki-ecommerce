<?php

namespace Kirki\Ecommerce\Payments;

use Kirki\Ecommerce\Framework\Supports\Facades\Http;
use Throwable;

defined('ABSPATH') || exit;

/**
 * Thin client for the PayHere Merchant API: the Retrieval API (payment search) and the Refund API.
 *
 * Both need an access token from the App ID and the App Secret. A token lives 599 seconds and only
 * a refund or a refund check needs one, so the client asks for a new token once per instance and
 * keeps no token in storage. No message from this class holds a URL, a header, a token, or a
 * request body, so a log entry can never hold a secret.
 */
class PayhereClient
{
    /** @var string */
    protected string $app_id;

    /** @var string */
    protected string $app_secret;

    /** @var bool */
    protected bool $sandbox;

    /** @var string|null */
    protected ?string $token = null;

    /**
     * @param string $app_id     The App ID of the PayHere API key.
     * @param string $app_secret The App Secret of the PayHere API key.
     * @param bool   $sandbox    Whether to call the sandbox host.
     */
    public function __construct(string $app_id, string $app_secret, bool $sandbox)
    {
        $this->app_id = $app_id;
        $this->app_secret = $app_secret;
        $this->sandbox = $sandbox;
    }

    /**
     * Search the successful payments of a PayHere order ID.
     *
     * PayHere returns only successful payments, so an order with none gives an empty list.
     *
     * @param string $order_id The order ID that the store sent to PayHere (the attempt ID).
     * @return array<int, array<string, mixed>>
     * @throws PayhereRejectedException      If PayHere refuses the request.
     * @throws PayhereUnknownResultException If the request has no clear result.
     */
    public function search_payments(string $order_id): array
    {
        $path = PayhereConstant::SEARCH_PATH . '?' . http_build_query(['order_id' => $order_id]);
        $body = $this->call('GET', $path, null, true);

        return array_values(array_filter(is_array($body['data'] ?? null) ? $body['data'] : [], 'is_array'));
    }

    /**
     * Refund a payment. With no amount, PayHere refunds the whole payment.
     *
     * @param string      $payment_id  The PayHere payment ID.
     * @param string      $description The reason of the refund.
     * @param string|null $amount      The decimal amount of a partial refund, or null for a full refund.
     * @return array<string, mixed> The answer. `data` is the PayHere refund number.
     * @throws PayhereRejectedException      If PayHere refuses the refund.
     * @throws PayhereUnknownResultException If the request has no clear result.
     */
    public function refund_payment(string $payment_id, string $description, ?string $amount = null): array
    {
        $payload = ['payment_id' => $payment_id, 'description' => $description];

        if ($amount !== null) {
            $payload['amount'] = $amount;
        }

        return $this->call('POST', PayhereConstant::REFUND_PATH, $payload, false);
    }

    /**
     * Send an authorized request. An expired token gets one new token and one repeat.
     *
     * @param string                    $method      GET or POST.
     * @param string                    $path        The path, with a query for a GET.
     * @param array<string, mixed>|null $payload     The JSON body of a POST.
     * @param bool                      $allow_empty Whether "no payments found" is a normal answer.
     * @return array<string, mixed>
     * @throws PayhereRejectedException      If PayHere refuses the request.
     * @throws PayhereUnknownResultException If the request has no clear result.
     */
    protected function call(string $method, string $path, ?array $payload, bool $allow_empty): array
    {
        $response = $this->send($method, $path, $payload);

        if ($this->is_invalid_token($response)) {
            $this->token = null;
            $response = $this->send($method, $path, $payload);

            if ($this->is_invalid_token($response)) {
                throw new PayhereRejectedException(__('PayHere did not accept the access token. Check the App ID, the App Secret and Sandbox Mode.', 'kirki-ecommerce-payhere')); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Caught inside Payhere, which logs the message or wraps it with throw_anyway(); it never reaches output from here.
            }
        }

        return $this->decode($response, $allow_empty);
    }

    /**
     * Send one request with the access token.
     *
     * @param string                    $method  GET or POST.
     * @param string                    $path    The path, with a query for a GET.
     * @param array<string, mixed>|null $payload The JSON body of a POST.
     * @return mixed The HTTP response.
     * @throws PayhereRejectedException      If PayHere refuses the token request.
     * @throws PayhereUnknownResultException If a request has no clear result.
     */
    protected function send(string $method, string $path, ?array $payload)
    {
        $token = $this->get_token();
        $url = $this->base_url() . $path;

        try {
            $request = Http::with_headers([
                PayhereConstant::HEADER_AUTHORIZATION => 'Bearer ' . $token,
                PayhereConstant::HEADER_USER_AGENT => PayhereConstant::USER_AGENT,
            ])->timeout(PayhereConstant::TIMEOUT_SECONDS);

            return $method === 'GET' ? $request->get($url) : $request->as_json()->post($url, $payload ?? []);
        } catch (Throwable $e) {
            throw $this->unknown_result();
        }
    }

    /**
     * Get the access token, and ask PayHere for one on the first use.
     *
     * @return string
     * @throws PayhereRejectedException      If PayHere refuses the App ID or the App Secret.
     * @throws PayhereUnknownResultException If the request has no clear result.
     */
    protected function get_token(): string
    {
        if ($this->token !== null) {
            return $this->token;
        }

        try {
            $response = Http::as_form()
                ->with_headers([
                    PayhereConstant::HEADER_AUTHORIZATION => 'Basic ' . base64_encode($this->app_id . ':' . $this->app_secret),
                    PayhereConstant::HEADER_USER_AGENT => PayhereConstant::USER_AGENT,
                ])
                ->timeout(PayhereConstant::TIMEOUT_SECONDS)
                ->post($this->base_url() . PayhereConstant::TOKEN_PATH, ['grant_type' => 'client_credentials']);
        } catch (Throwable $e) {
            throw $this->unknown_result();
        }

        $status = (int) $response->status();
        $body = $response->json();

        if ($status >= 500 || !is_array($body)) {
            throw $this->unknown_result();
        }

        if ($status >= 200 && $status < 300 && is_string($body['access_token'] ?? null) && $body['access_token'] !== '') {
            return $this->token = $body['access_token'];
        }

        throw new PayhereRejectedException($this->token_error_message($body)); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Caught inside Payhere, which logs the message or wraps it with throw_anyway(); it never reaches output from here.
    }

    /**
     * Get the message for a refused token request. Only the short error code is used, because the
     * description can hold an identifier of the key.
     *
     * @param array<string, mixed> $body The decoded answer.
     * @return string
     */
    protected function token_error_message(array $body): string
    {
        $message = __('PayHere refused the App ID and the App Secret. Check them and Sandbox Mode.', 'kirki-ecommerce-payhere');
        $code = is_string($body['error'] ?? null) ? $body['error'] : '';

        return preg_match('/^[a-z_]{1,40}$/', $code) ? $message . ' (' . $code . ')' : $message;
    }

    /**
     * Determine whether PayHere says that the access token is expired or unknown.
     *
     * @param mixed $response The HTTP response.
     * @return bool
     */
    protected function is_invalid_token($response): bool
    {
        $body = $response->json();

        return is_array($body) && ($body['error'] ?? null) === PayhereConstant::ERROR_INVALID_TOKEN;
    }

    /**
     * Get the decoded body of an answer, or throw for a refusal or an unclear result.
     *
     * PayHere sends `status` -1 for "no payments found" and, with HTTP 401, for "access denied", so the
     * HTTP status is read first. The HTTP status of its other error bodies is not documented, so the
     * body decides for them.
     *
     * @param mixed $response    The HTTP response.
     * @param bool  $allow_empty Whether `status` 0 (pending) and -1 (no payments found) mean an empty search.
     * @return array<string, mixed>
     * @throws PayhereRejectedException      If PayHere refuses the request.
     * @throws PayhereUnknownResultException If the answer has no clear result.
     */
    protected function decode($response, bool $allow_empty): array
    {
        $http_status = (int) $response->status();
        $body = $response->json();

        if ($http_status === PayhereConstant::ACCESS_DENIED_STATUS) {
            throw new PayhereRejectedException(__('PayHere denied access. Check that the API key allows this store domain, and that PayHere allow-listed the IP address of this server for the live API.', 'kirki-ecommerce-payhere')); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Caught inside Payhere, which logs the message or wraps it with throw_anyway(); it never reaches output from here.
        }

        if ($http_status >= 500 || !is_array($body) || !is_numeric($body['status'] ?? null)) {
            throw $this->unknown_result();
        }

        $api_status = (int) $body['status'];

        if ($api_status === PayhereConstant::API_STATUS_SUCCESS) {
            return $body;
        }

        if ($allow_empty && in_array($api_status, PayhereConstant::SEARCH_EMPTY_STATUSES, true)) {
            return ['status' => $api_status, 'data' => []];
        }

        throw new PayhereRejectedException($this->error_message($body)); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Caught inside Payhere, which logs the message or wraps it with throw_anyway(); it never reaches output from here.
    }

    /**
     * Get the message of a refusal.
     *
     * @param array<string, mixed> $body The decoded answer.
     * @return string
     */
    protected function error_message(array $body): string
    {
        $message = is_string($body['msg'] ?? null) ? trim($body['msg']) : '';

        return $message !== '' ? $message : __('PayHere refused the request.', 'kirki-ecommerce-payhere');
    }

    /**
     * Get the API host of the selected mode.
     *
     * @return string
     */
    protected function base_url(): string
    {
        return $this->sandbox ? PayhereConstant::SANDBOX_BASE_URL : PayhereConstant::LIVE_BASE_URL;
    }

    /**
     * Create the exception for a request with no clear result.
     *
     * @return PayhereUnknownResultException
     */
    protected function unknown_result(): PayhereUnknownResultException
    {
        return new PayhereUnknownResultException(__('PayHere did not give a clear result.', 'kirki-ecommerce-payhere'));
    }
}
