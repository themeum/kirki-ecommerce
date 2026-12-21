<?php

namespace Kirki\Ecommerce\Payments;

use Kirki\Ecommerce\Framework\Supports\Facades\Http;
use Throwable;

defined('ABSPATH') || exit;

/**
 * Thin client for the Zip Merchant API.
 *
 * Every request carries the API key in the Authorization header. No message from this class holds
 * a URL, a header, or a request body, so a log entry can never hold the key.
 */
class ZipMerchantClient
{
    /** @var string */
    protected string $api_key;

    /** @var bool */
    protected bool $sandbox;

    /**
     * @param string $api_key The Zip API key (the private key of the merchant).
     * @param bool   $sandbox Whether to call the sandbox host.
     */
    public function __construct(string $api_key, bool $sandbox)
    {
        $this->api_key = $api_key;
        $this->sandbox = $sandbox;
    }

    /**
     * Create a checkout. Zip lets a repeat create a second checkout, so no idempotency key is sent.
     *
     * @param array<string, mixed> $payload The payload from ZipMerchantPayload.
     * @return array<string, mixed>
     * @throws ZipRejectedException      If Zip refuses the checkout.
     * @throws ZipUnknownResultException If the request has no clear result.
     */
    public function create_checkout(array $payload): array
    {
        return $this->send('POST', ZipConstant::CHECKOUTS_PATH, $payload);
    }

    /**
     * Get one checkout.
     *
     * @param string $checkout_id The Zip checkout id.
     * @return array<string, mixed>
     * @throws ZipRejectedException      If Zip refuses the request.
     * @throws ZipUnknownResultException If the request has no clear result.
     */
    public function get_checkout(string $checkout_id): array
    {
        return $this->send('GET', ZipConstant::CHECKOUTS_PATH . '/' . rawurlencode($checkout_id));
    }

    /**
     * Charge an approved checkout. A repeat with the same key returns the first answer.
     *
     * @param array<string, mixed> $payload         The charge payload.
     * @param string               $idempotency_key The idempotency key.
     * @return array<string, mixed>
     * @throws ZipRejectedException      If Zip refuses the charge.
     * @throws ZipUnknownResultException If the request has no clear result.
     */
    public function create_charge(array $payload, string $idempotency_key): array
    {
        return $this->send('POST', ZipConstant::CHARGES_PATH, $payload, $idempotency_key);
    }

    /**
     * Refund a charge.
     *
     * @param array<string, mixed> $payload         The refund payload.
     * @param string               $idempotency_key The idempotency key.
     * @return array<string, mixed>
     * @throws ZipRejectedException      If Zip refuses the refund.
     * @throws ZipUnknownResultException If the request has no clear result.
     */
    public function create_refund(array $payload, string $idempotency_key): array
    {
        return $this->send('POST', ZipConstant::REFUNDS_PATH, $payload, $idempotency_key);
    }

    /**
     * Send one request.
     *
     * @param string                    $method          GET or POST.
     * @param string                    $path            The path.
     * @param array<string, mixed>|null $payload         The JSON body of a POST.
     * @param string                    $idempotency_key The idempotency key, or an empty string.
     * @return array<string, mixed>
     * @throws ZipRejectedException      If Zip refuses the request.
     * @throws ZipUnknownResultException If the request has no clear result.
     */
    protected function send(string $method, string $path, ?array $payload = null, string $idempotency_key = ''): array
    {
        $headers = [
            ZipConstant::HEADER_AUTHORIZATION => 'Bearer ' . $this->api_key,
            ZipConstant::HEADER_VERSION => ZipConstant::API_VERSION,
            ZipConstant::HEADER_USER_AGENT => ZipConstant::USER_AGENT,
        ];

        if ($idempotency_key !== '') {
            $headers[ZipConstant::HEADER_IDEMPOTENCY_KEY] = $idempotency_key;
        }

        try {
            $request = Http::with_headers($headers)->timeout(ZipConstant::TIMEOUT_SECONDS);
            $url = ($this->sandbox ? ZipConstant::SANDBOX_BASE_URL : ZipConstant::LIVE_BASE_URL) . $path;
            $response = $method === 'GET'
                ? $request->get($url)
                : $request->with_body((string) wp_json_encode($payload ?? [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), ZipConstant::CONTENT_TYPE)->post($url);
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
     * @throws ZipRejectedException      If Zip refuses the request.
     * @throws ZipUnknownResultException If the response has no clear result.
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

        if (!in_array($status, ZipConstant::REJECTED_STATUSES, true)) {
            throw $this->unknown_result();
        }

        throw new ZipRejectedException($this->error_message($status, $body)); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Caught inside Zip, which logs the message or wraps it with throw_anyway(); it never reaches output from here.
    }

    /**
     * Get the error message of a refusal.
     *
     * Zip answers `{"error": {"code", "message", "details": [...]}}`. For a validation error the first
     * detail repeats "There are multiple errors", and the next details name the fields, so the message
     * holds the field details. A gateway-level refusal answers `{"message": "Forbidden"}`.
     *
     * @param int                  $status The HTTP status.
     * @param array<string, mixed> $body   The decoded response body.
     * @return string
     */
    protected function error_message(int $status, array $body): string
    {
        $error = is_array($body['error'] ?? null) ? $body['error'] : [];
        $parts = [];

        foreach (is_array($error['details'] ?? null) ? $error['details'] : [] as $detail) {
            if (is_array($detail) && is_string($detail['message'] ?? null) && $detail['message'] !== '' && ($detail['code'] ?? '') !== 'request_invalid') {
                $parts[] = $detail['message'];
            }
        }

        $parts = array_slice(array_values(array_unique($parts)), 0, 3);

        if (!$parts) {
            $message = $error['message'] ?? $body['message'] ?? '';

            if (is_string($message) && $message !== '') {
                $parts[] = $message;
            }
        }

        $message = $parts ? implode(' ', $parts) : __('Zip refused the request.', 'kirki-ecommerce-zip');

        if (in_array($status, ZipConstant::KEY_HINT_STATUSES, true)) {
            $message = rtrim($message, '. ') . '. ' . __('Check the API key and the sandbox switch.', 'kirki-ecommerce-zip');
        }

        return $message;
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
