<?php

namespace Kirki\Ecommerce\Payments;

use Kirki\Ecommerce\Framework\Supports\Facades\Http;
use Throwable;

defined('ABSPATH') || exit;

/**
 * Thin client for the PayTabs PT2 API.
 *
 * Every request carries the server key in the authorization header. No message from this class
 * holds a URL, a header, or a request body, so a log entry can never hold the key.
 */
class PaytabsClient
{
    /** @var string */
    protected string $region;

    /** @var int */
    protected int $profile_id;

    /** @var string */
    protected string $server_key;

    /**
     * @param string $region     One of the PaytabsConstant::HOSTS keys.
     * @param int    $profile_id The profile ID.
     * @param string $server_key The server key.
     */
    public function __construct(string $region, int $profile_id, string $server_key)
    {
        $this->region = $region;
        $this->profile_id = $profile_id;
        $this->server_key = $server_key;
    }

    /**
     * Create a transaction: a hosted payment page, or a refund.
     *
     * @param array<string, mixed> $payload The payload without the profile ID.
     * @return array<mixed>
     * @throws PaytabsRejectedException      If PayTabs refuses the request.
     * @throws PaytabsUnknownResultException If the request has no clear result.
     */
    public function request(array $payload): array
    {
        return $this->send(PaytabsConstant::REQUEST_PATH, $payload);
    }

    /**
     * Get one transaction.
     *
     * @param string $tran_ref The PayTabs transaction reference.
     * @return array<mixed>
     * @throws PaytabsRejectedException      If PayTabs refuses the request.
     * @throws PaytabsUnknownResultException If the request has no clear result.
     */
    public function query_transaction(string $tran_ref): array
    {
        return $this->send(PaytabsConstant::QUERY_PATH, ['tran_ref' => $tran_ref]);
    }

    /**
     * Get the transactions of a cart ID.
     *
     * @param string $cart_id The cart ID.
     * @return array<int, array<string, mixed>>
     * @throws PaytabsRejectedException      If PayTabs refuses the request.
     * @throws PaytabsUnknownResultException If the request has no clear result.
     */
    public function query_cart(string $cart_id): array
    {
        $answer = $this->send(PaytabsConstant::QUERY_PATH, ['cart_id' => $cart_id]);

        return array_values(array_filter($answer, 'is_array'));
    }

    /**
     * Send one request.
     *
     * @param string               $path    The path.
     * @param array<string, mixed> $payload The JSON body without the profile ID.
     * @return array<mixed>
     * @throws PaytabsRejectedException      If PayTabs refuses the request.
     * @throws PaytabsUnknownResultException If the request has no clear result.
     */
    protected function send(string $path, array $payload): array
    {
        $headers = [
            PaytabsConstant::HEADER_AUTHORIZATION => $this->server_key,
            PaytabsConstant::HEADER_USER_AGENT => PaytabsConstant::USER_AGENT,
        ];
        $body = (string) wp_json_encode(array_merge(['profile_id' => $this->profile_id], $payload), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        // with_body() sets the Content-Type header, so the header list leaves it out.
        try {
            $response = Http::with_headers($headers)
                ->timeout(PaytabsConstant::TIMEOUT_SECONDS)
                ->with_body($body, PaytabsConstant::CONTENT_TYPE)
                ->post(PaytabsConstant::HOSTS[$this->region] . $path);
        } catch (Throwable $e) {
            throw $this->unknown_result();
        }

        return $this->decode($response);
    }

    /**
     * Get the decoded body of a response, or throw for a refusal or an unclear result.
     *
     * PayTabs answers a refusal with a body that holds a code and a message.
     *
     * @param mixed $response The HTTP response.
     * @return array<mixed>
     * @throws PaytabsRejectedException      If PayTabs refuses the request.
     * @throws PaytabsUnknownResultException If the response has no clear result.
     */
    protected function decode($response): array
    {
        $status = (int) $response->status();
        $body = $response->json();

        if (!is_array($body) || $status >= 500 || $status === PaytabsConstant::RATE_LIMIT_STATUS) {
            throw $this->unknown_result();
        }

        if (isset($body['code'], $body['message']) && is_scalar($body['code']) && is_scalar($body['message'])) {
            throw new PaytabsRejectedException((string) $body['message'], (int) $body['code']); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Caught inside Paytabs, which logs the message or wraps it with throw_anyway(); it never reaches output from here.
        }

        if ($status < 200 || $status >= 300) {
            throw $this->unknown_result();
        }

        return $body;
    }

    /**
     * Create the exception for a request with no clear result.
     *
     * @return PaytabsUnknownResultException
     */
    protected function unknown_result(): PaytabsUnknownResultException
    {
        return new PaytabsUnknownResultException(__('PayTabs did not give a clear result.', 'kirki-ecommerce-paytabs'));
    }
}
