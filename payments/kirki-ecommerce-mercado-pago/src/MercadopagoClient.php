<?php

namespace Kirki\Ecommerce\Payments;

use Kirki\Ecommerce\Framework\Supports\Facades\Http;
use Throwable;

defined('ABSPATH') || exit;

/**
 * Thin client for the Mercado Pago API.
 *
 * Every request carries the Access Token in the Authorization header. No message from this class
 * holds a URL, a header, or a request body, so a log entry can never hold the token.
 */
class MercadopagoClient
{
    /** @var string */
    protected string $access_token;

    /**
     * @param string $access_token The Mercado Pago Access Token.
     */
    public function __construct(string $access_token)
    {
        $this->access_token = $access_token;
    }

    /**
     * Create a Checkout Pro preference.
     *
     * @param array<string, mixed> $payload         The payload from MercadopagoTransactionBuilder.
     * @param string               $idempotency_key The idempotency key.
     * @return array<string, mixed>
     * @throws MercadopagoRejectedException      If Mercado Pago refuses the request.
     * @throws MercadopagoUnknownResultException If the request has no clear result.
     */
    public function create_preference(array $payload, string $idempotency_key): array
    {
        return $this->send('POST', MercadopagoConstant::PREFERENCES_PATH, $payload, $idempotency_key);
    }

    /**
     * Get one payment.
     *
     * @param string $payment_id The Mercado Pago payment ID.
     * @return array<string, mixed>
     * @throws MercadopagoRejectedException      If Mercado Pago refuses the request.
     * @throws MercadopagoUnknownResultException If the request has no clear result.
     */
    public function get_payment(string $payment_id): array
    {
        return $this->send('GET', MercadopagoConstant::PAYMENTS_PATH . rawurlencode($payment_id));
    }

    /**
     * Get the payments of one attempt reference, the newest first.
     *
     * @param string $external_reference The attempt reference.
     * @return array<int, array<string, mixed>>
     * @throws MercadopagoRejectedException      If Mercado Pago refuses the request.
     * @throws MercadopagoUnknownResultException If the request has no clear result.
     */
    public function search_payments(string $external_reference): array
    {
        $query = http_build_query([
            'external_reference' => $external_reference,
            'sort' => 'date_created',
            'criteria' => 'desc',
        ]);

        $body = $this->send('GET', MercadopagoConstant::PAYMENT_SEARCH_PATH . '?' . $query);

        if (!is_array($body['results'] ?? null)) {
            throw $this->unknown_result();
        }

        return array_values(array_filter($body['results'], 'is_array'));
    }

    /**
     * Refund a payment. With no amount, Mercado Pago refunds the whole payment.
     *
     * @param string      $payment_id      The Mercado Pago payment ID.
     * @param string|null $amount          The decimal amount, or null for a full refund.
     * @param string      $idempotency_key The idempotency key.
     * @return array<string, mixed>
     * @throws MercadopagoRejectedException      If Mercado Pago refuses the refund.
     * @throws MercadopagoUnknownResultException If the request has no clear result.
     */
    public function create_refund(string $payment_id, ?string $amount, string $idempotency_key): array
    {
        $payload = $amount === null ? [] : ['amount' => MercadopagoTransactionBuilder::to_number($amount)];

        return $this->send('POST', MercadopagoConstant::PAYMENTS_PATH . rawurlencode($payment_id) . MercadopagoConstant::REFUNDS_PATH, $payload, $idempotency_key);
    }

    /**
     * Get every refund of a payment.
     *
     * @param string $payment_id The Mercado Pago payment ID.
     * @return array<int, array<string, mixed>>
     * @throws MercadopagoRejectedException      If Mercado Pago refuses the request.
     * @throws MercadopagoUnknownResultException If the request has no clear result.
     */
    public function get_refunds(string $payment_id): array
    {
        return array_values(array_filter($this->send('GET', MercadopagoConstant::PAYMENTS_PATH . rawurlencode($payment_id) . MercadopagoConstant::REFUNDS_PATH), 'is_array'));
    }

    /**
     * Get one refund of a payment.
     *
     * @param string $payment_id The Mercado Pago payment ID.
     * @param string $refund_id  The Mercado Pago refund ID.
     * @return array<string, mixed>
     * @throws MercadopagoRejectedException      If Mercado Pago refuses the request.
     * @throws MercadopagoUnknownResultException If the request has no clear result.
     */
    public function get_refund(string $payment_id, string $refund_id): array
    {
        return $this->send('GET', MercadopagoConstant::PAYMENTS_PATH . rawurlencode($payment_id) . MercadopagoConstant::REFUNDS_PATH . '/' . rawurlencode($refund_id));
    }

    /**
     * Send one request.
     *
     * @param string                    $method          GET or POST.
     * @param string                    $path            The path, with the query for a GET.
     * @param array<string, mixed>|null $payload         The JSON body of a POST.
     * @param string                    $idempotency_key The idempotency key, or an empty string.
     * @return array<string, mixed>
     * @throws MercadopagoRejectedException      If Mercado Pago refuses the request.
     * @throws MercadopagoUnknownResultException If the request has no clear result.
     */
    protected function send(string $method, string $path, ?array $payload = null, string $idempotency_key = ''): array
    {
        $headers = [MercadopagoConstant::HEADER_AUTHORIZATION => 'Bearer ' . $this->access_token];

        if ($idempotency_key !== '') {
            $headers[MercadopagoConstant::HEADER_IDEMPOTENCY_KEY] = $idempotency_key;
        }

        try {
            $request = Http::with_headers($headers)->timeout(MercadopagoConstant::TIMEOUT_SECONDS);
            $url = MercadopagoConstant::API_BASE_URL . $path;
            $response = $method === 'GET'
                ? $request->get($url)
                : $request->with_body((string) wp_json_encode((object) ($payload ?? []), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), MercadopagoConstant::CONTENT_TYPE)->post($url);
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
     * @throws MercadopagoRejectedException      If Mercado Pago refuses the request.
     * @throws MercadopagoUnknownResultException If the response has no clear result.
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

        if (!in_array($status, MercadopagoConstant::REJECTED_STATUSES, true)) {
            throw $this->unknown_result();
        }

        throw new MercadopagoRejectedException($this->error_message($status, $body)); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Caught inside Mercadopago, which logs the message or wraps it with throw_anyway(); it never reaches output from here.
    }

    /**
     * Get the error message of a refusal: Mercado Pago's message and its first cause.
     *
     * @param int                  $status The HTTP status.
     * @param array<string, mixed> $body   The decoded response body.
     * @return string
     */
    protected function error_message(int $status, array $body): string
    {
        $parts = [];

        if (is_string($body['message'] ?? null) && $body['message'] !== '') {
            $parts[] = $body['message'];
        }

        $cause = is_array($body['cause'] ?? null) ? reset($body['cause']) : null;

        if (is_array($cause) && is_string($cause['description'] ?? null) && $cause['description'] !== '' && !in_array($cause['description'], $parts, true)) {
            $parts[] = $cause['description'];
        }

        if ($status === MercadopagoConstant::UNAUTHORIZED_STATUS) {
            $parts[] = __('Check the Access Token.', 'kirki-ecommerce-mercado-pago');
        }

        return $parts ? implode(' ', $parts) : __('Mercado Pago refused the request.', 'kirki-ecommerce-mercado-pago');
    }

    /**
     * Create the exception for a request with no clear result.
     *
     * @return MercadopagoUnknownResultException
     */
    protected function unknown_result(): MercadopagoUnknownResultException
    {
        return new MercadopagoUnknownResultException(__('Mercado Pago did not give a clear result.', 'kirki-ecommerce-mercado-pago'));
    }
}
