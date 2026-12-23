<?php

namespace Kirki\Ecommerce\Payments;

use Kirki\Ecommerce\Framework\Supports\Facades\Http;
use Throwable;

defined('ABSPATH') || exit;

/**
 * Thin client for the Zip US gateway.
 *
 * Every request carries an HMAC signature, and never the secret. No message from this class holds a
 * URL, a header, or a request body, so a log entry can never hold the secret.
 */
class ZipUsClient
{
    /** @var string */
    protected string $secret;

    /** @var bool */
    protected bool $sandbox;

    /**
     * @param string $secret  The shared secret that signs requests.
     * @param bool   $sandbox Whether to call the sandbox host.
     */
    public function __construct(string $secret, bool $sandbox)
    {
        $this->secret = $secret;
        $this->sandbox = $sandbox;
    }

    /**
     * Authorize an order. Zip answers with a redirect to its page, which this call reads and does not follow.
     *
     * @param array<string, mixed> $payload The payload from ZipUsPayload.
     * @return string The address of the Zip page.
     * @throws ZipRejectedException      If Zip refuses the order.
     * @throws ZipUnknownResultException If the request has no clear result.
     */
    public function authorize(array $payload): string
    {
        $response = $this->send('POST', ZipConstant::US_AUTHORIZE_PATH, $payload, null, true);
        $status = (int) $response->status();
        $location = (string) $response->header('location');

        if ($status >= 300 && $status < 400 && $location !== '') {
            return $location;
        }

        throw $this->refusal_or_unknown($status, $response->json()); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Caught inside Zip, which logs the message or wraps it with throw_anyway(); it never reaches output from here.
    }

    /**
     * Get the status of an order.
     *
     * @param string $order_id    The Zip order id.
     * @param string $merchant_id The merchant id.
     * @return array<string, mixed> The answer, with its keys in lower case.
     * @throws ZipRejectedException      If Zip refuses the request.
     * @throws ZipUnknownResultException If the request has no clear result.
     */
    public function status(string $order_id, string $merchant_id): array
    {
        $response = $this->send('GET', ZipConstant::US_ORDERS_PATH . rawurlencode($order_id) . ZipConstant::US_STATUS_SUFFIX, null, ['merchantId' => $merchant_id]);

        return $this->decode($response);
    }

    /**
     * Refund an order, and wait for the answer (`sync=true`).
     *
     * @param string               $order_id The Zip order id.
     * @param array<string, mixed> $payload  The refund payload.
     * @return array<string, mixed> The answer, with its keys in lower case.
     * @throws ZipRejectedException      If Zip refuses the refund.
     * @throws ZipUnknownResultException If the request has no clear result.
     */
    public function refund(string $order_id, array $payload): array
    {
        $response = $this->send('POST', ZipConstant::US_ORDERS_PATH . rawurlencode($order_id) . ZipConstant::US_REFUND_SUFFIX, $payload);

        return $this->decode($response);
    }

    /**
     * Send one signed request.
     *
     * @param string                    $method         GET or POST.
     * @param string                    $path           The path, with the query for a POST.
     * @param array<string, mixed>|null $payload        The JSON body of a POST.
     * @param array<string, string>|null $query         The query values of a GET. They are signed.
     * @param bool                      $keep_redirect  Whether to return a redirect instead of following it.
     * @return mixed The HTTP response.
     * @throws ZipUnknownResultException If the request cannot be sent.
     */
    protected function send(string $method, string $path, ?array $payload = null, ?array $query = null, bool $keep_redirect = false)
    {
        $headers = [
            ZipConstant::US_HEADER_TERRITORY => ZipConstant::US_TERRITORY,
            ZipConstant::HEADER_USER_AGENT => ZipConstant::USER_AGENT,
        ];
        $url = ($this->sandbox ? ZipConstant::US_SANDBOX_BASE_URL : ZipConstant::US_LIVE_BASE_URL) . $path;
        $body = '';

        if ($method === 'GET') {
            $query = $query ?? [];
            $query[ZipConstant::US_HEADER_SIGNATURE] = ZipUsSigner::sign(ZipUsSigner::pairs_string($query), $this->secret);
            $url .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        } else {
            $body = (string) wp_json_encode($payload ?? [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $headers[ZipConstant::US_HEADER_SIGNATURE] = ZipUsSigner::sign($body, $this->secret);
        }

        try {
            $request = Http::with_headers($headers)->timeout(ZipConstant::TIMEOUT_SECONDS);

            if ($keep_redirect) {
                $request = $request->with_options(['redirection' => 0]);
            }

            return $method === 'GET'
                ? $request->get($url)
                : $request->with_body($body, ZipConstant::CONTENT_TYPE)->post($url);
        } catch (Throwable $e) {
            throw $this->unknown_result();
        }
    }

    /**
     * Get the decoded JSON body of a successful response.
     *
     * @param mixed $response The HTTP response.
     * @return array<string, mixed> The body with its keys in lower case.
     * @throws ZipRejectedException      If Zip refuses the request.
     * @throws ZipUnknownResultException If the response has no clear result.
     */
    protected function decode($response): array
    {
        $status = (int) $response->status();
        $body = $response->json();

        if ($status >= 200 && $status < 300 && is_array($body)) {
            return array_change_key_case($body, CASE_LOWER);
        }

        throw $this->refusal_or_unknown($status, $body); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Caught inside Zip, which logs the message or wraps it with throw_anyway(); it never reaches output from here.
    }

    /**
     * Create the exception for an answer that is not a success.
     *
     * @param int   $status The HTTP status.
     * @param mixed $body   The decoded body, or null.
     * @return ZipRejectedException|ZipUnknownResultException
     */
    protected function refusal_or_unknown(int $status, $body)
    {
        if (!in_array($status, ZipConstant::US_REJECTED_STATUSES, true)) {
            return $this->unknown_result();
        }

        $message = '';

        if (is_array($body)) {
            $body = array_change_key_case($body, CASE_LOWER);
            $message = (string) ($body['message'] ?? (is_string($body['error'] ?? null) ? $body['error'] : ''));
        }

        if (in_array($status, ZipConstant::KEY_HINT_STATUSES, true)) {
            $message = __('Zip refused the credentials. Check the merchant id, the secret key and the sandbox switch.', 'kirki-ecommerce-zip');
        }

        return new ZipRejectedException($message !== '' ? $message : __('Zip refused the request.', 'kirki-ecommerce-zip')); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Caught inside Zip, which logs the message or wraps it with throw_anyway(); it never reaches output from here.
    }

    /**
     * Create the exception for a request with no clear result.
     *
     * @return ZipUnknownResultException
     */
    protected function unknown_result(): ZipUnknownResultException
    {
        return new ZipUnknownResultException(__('Zip did not give a clear result.', 'kirki-ecommerce-zip'));
    }
}
