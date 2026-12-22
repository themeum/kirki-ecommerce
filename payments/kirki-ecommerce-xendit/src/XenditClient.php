<?php

namespace Kirki\Ecommerce\Payments;

use Kirki\Ecommerce\Framework\Supports\Facades\Http;
use Throwable;

defined('ABSPATH') || exit;

/**
 * Thin client for the Xendit Payment Sessions and Refunds APIs.
 *
 * Every request carries the secret key in the Authorization header. No message from this class
 * holds a URL, a header, or a request body, so a log entry can never hold the key.
 */
class XenditClient
{
    /** @var string */
    protected string $secret_key;

    /**
     * @param string $secret_key The Xendit secret API key. Its mode (test or live) selects the data.
     */
    public function __construct(string $secret_key)
    {
        $this->secret_key = $secret_key;
    }

    /**
     * Create a payment session.
     *
     * @param array<string, mixed> $payload The payload from XenditTransactionBuilder.
     * @return array<string, mixed>
     * @throws XenditRejectedException      If Xendit refuses the request.
     * @throws XenditUnknownResultException If the request has no clear result.
     */
    public function create_session(array $payload): array
    {
        return $this->send('POST', XenditConstant::SESSIONS_PATH, $payload);
    }

    /**
     * Get one payment session.
     *
     * @param string $session_id The Xendit payment session ID.
     * @return array<string, mixed>
     * @throws XenditRejectedException      If Xendit refuses the request.
     * @throws XenditUnknownResultException If the request has no clear result.
     */
    public function get_session(string $session_id): array
    {
        return $this->send('GET', XenditConstant::SESSIONS_PATH . '/' . rawurlencode($session_id));
    }

    /**
     * Create a refund of a payment.
     *
     * @param array<string, mixed> $payload The reference, payment ID, amount and reason.
     * @return array<string, mixed>
     * @throws XenditRejectedException      If Xendit refuses the refund.
     * @throws XenditUnknownResultException If the request has no clear result.
     */
    public function create_refund(array $payload): array
    {
        return $this->send('POST', XenditConstant::REFUNDS_PATH, $payload, true);
    }

    /**
     * Get one refund.
     *
     * @param string $refund_id The Xendit refund ID.
     * @return array<string, mixed>
     * @throws XenditRejectedException      If Xendit refuses the request.
     * @throws XenditUnknownResultException If the request has no clear result.
     */
    public function get_refund(string $refund_id): array
    {
        return $this->send('GET', XenditConstant::REFUNDS_PATH . '/' . rawurlencode($refund_id), null, true);
    }

    /**
     * Send one request.
     *
     * @param string                    $method     GET or POST.
     * @param string                    $path       The path.
     * @param array<string, mixed>|null $payload    The JSON body of a POST.
     * @param bool                      $is_refund  Whether the call is a refund call, which needs the API version header.
     * @return array<mixed>
     * @throws XenditRejectedException      If Xendit refuses the request.
     * @throws XenditUnknownResultException If the request has no clear result.
     */
    protected function send(string $method, string $path, ?array $payload = null, bool $is_refund = false): array
    {
        $headers = [
            XenditConstant::HEADER_AUTHORIZATION => 'Basic ' . base64_encode($this->secret_key . ':'),
            XenditConstant::HEADER_USER_AGENT => XenditConstant::USER_AGENT,
        ];

        if ($is_refund) {
            $headers[XenditConstant::HEADER_API_VERSION] = XenditConstant::REFUND_API_VERSION;
        }

        $url = XenditConstant::BASE_URL . $path;

        // with_body() sets the Content-Type header, so the header list leaves it out.
        try {
            $request = Http::with_headers($headers)->timeout(XenditConstant::TIMEOUT_SECONDS);

            if ($method === 'GET') {
                $response = $request->get($url);
            } else {
                $body = (string) wp_json_encode((object) ($payload ?? []), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                $response = $request->with_body($body, XenditConstant::CONTENT_TYPE)->post($url);
            }
        } catch (Throwable $e) {
            throw $this->unknown_result();
        }

        return $this->decode($response);
    }

    /**
     * Get the decoded body of a response, or throw for a refusal or an unclear result.
     *
     * @param mixed $response The HTTP response.
     * @return array<mixed>
     * @throws XenditRejectedException      If Xendit refuses the request.
     * @throws XenditUnknownResultException If the response has no clear result.
     */
    protected function decode($response): array
    {
        $status = (int) $response->status();
        $body = $response->json();

        if (!is_array($body)) {
            throw $this->unknown_result();
        }

        if ($status >= 200 && $status < 300) {
            return $body;
        }

        if (!in_array($status, XenditConstant::REJECTED_STATUSES, true)) {
            throw $this->unknown_result();
        }

        throw new XenditRejectedException($this->error_message($status, $body)); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Caught inside Xendit, which logs the message or wraps it with throw_anyway(); it never reaches output from here.
    }

    /**
     * Get the error message of a refusal: Xendit's message, or its error code when it sends none.
     *
     * @param int                  $status The HTTP status.
     * @param array<string, mixed> $body   The decoded response body.
     * @return string
     */
    protected function error_message(int $status, array $body): string
    {
        if (is_string($body['message'] ?? null) && $body['message'] !== '') {
            $message = $body['message'];
        } elseif (is_scalar($body['error_code'] ?? null) && (string) $body['error_code'] !== '') {
            /* translators: %s: Xendit error code. */
            $message = sprintf(__('Xendit error code %s.', 'kirki-ecommerce-xendit'), (string) $body['error_code']);
        } else {
            $message = __('Xendit refused the request.', 'kirki-ecommerce-xendit');
        }

        if (in_array($status, XenditConstant::AUTH_ERROR_STATUSES, true)) {
            $message .= ' ' . __('Check the secret key.', 'kirki-ecommerce-xendit');
        }

        return $message;
    }

    /**
     * Create the exception for a request with no clear result.
     *
     * @return XenditUnknownResultException
     */
    protected function unknown_result(): XenditUnknownResultException
    {
        return new XenditUnknownResultException(__('Xendit did not give a clear result.', 'kirki-ecommerce-xendit'));
    }
}
