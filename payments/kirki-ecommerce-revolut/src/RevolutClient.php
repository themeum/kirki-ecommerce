<?php

namespace Kirki\Ecommerce\Payments;

use Kirki\Ecommerce\Framework\Supports\Facades\Http;
use Throwable;

defined('ABSPATH') || exit;

/**
 * Thin client for the Revolut Merchant API.
 *
 * Every request carries the secret key in the Authorization header. No message from this class
 * holds a URL, a header, or a request body, so a log entry can never hold the key.
 */
class RevolutClient
{
    /** @var string */
    protected string $secret_key;

    /** @var bool */
    protected bool $sandbox;

    /**
     * @param string $secret_key The Merchant API secret key.
     * @param bool   $sandbox    Whether to call the sandbox host.
     */
    public function __construct(string $secret_key, bool $sandbox)
    {
        $this->secret_key = $secret_key;
        $this->sandbox = $sandbox;
    }

    /**
     * Create a Revolut order.
     *
     * @param array<string, mixed> $payload The payload from RevolutTransactionBuilder.
     * @return array<string, mixed>
     * @throws RevolutRejectedException      If Revolut refuses the request.
     * @throws RevolutUnknownResultException If the request has no clear result.
     */
    public function create_order(array $payload): array
    {
        return $this->send('POST', RevolutConstant::ORDERS_PATH, $payload);
    }

    /**
     * Get one Revolut order: a payment order or a refund order.
     *
     * @param string $order_id The Revolut order ID.
     * @return array<string, mixed>
     * @throws RevolutRejectedException      If Revolut refuses the request.
     * @throws RevolutUnknownResultException If the request has no clear result.
     */
    public function get_order(string $order_id): array
    {
        return $this->send('GET', RevolutConstant::ORDERS_PATH . '/' . rawurlencode($order_id));
    }

    /**
     * Refund a completed Revolut order. Revolut creates a refund order and answers with it.
     *
     * @param string               $order_id        The Revolut order ID of the payment.
     * @param array<string, mixed> $payload         The refund amount, currency, description and reference.
     * @param string               $idempotency_key The idempotency key.
     * @return array<string, mixed>
     * @throws RevolutRejectedException      If Revolut refuses the refund.
     * @throws RevolutUnknownResultException If the request has no clear result.
     */
    public function create_refund(string $order_id, array $payload, string $idempotency_key): array
    {
        return $this->send('POST', RevolutConstant::ORDERS_PATH . '/' . rawurlencode($order_id) . RevolutConstant::REFUND_PATH_SUFFIX, $payload, $idempotency_key);
    }

    /**
     * Get the webhooks of the account.
     *
     * @return array<int, array<string, mixed>>
     * @throws RevolutRejectedException      If Revolut refuses the request.
     * @throws RevolutUnknownResultException If the request has no clear result.
     */
    public function list_webhooks(): array
    {
        $answer = $this->send('GET', RevolutConstant::WEBHOOKS_PATH);
        $webhooks = is_array($answer['webhooks'] ?? null) ? $answer['webhooks'] : [];

        return array_values(array_filter($webhooks, 'is_array'));
    }

    /**
     * Register a webhook. The answer holds its ID and signing secret.
     *
     * @param string   $url    The webhook URL.
     * @param string[] $events The event types to send.
     * @return array<string, mixed>
     * @throws RevolutRejectedException      If Revolut refuses the request.
     * @throws RevolutUnknownResultException If the request has no clear result.
     */
    public function create_webhook(string $url, array $events): array
    {
        return $this->send('POST', RevolutConstant::WEBHOOKS_PATH, ['url' => $url, 'events' => $events]);
    }

    /**
     * Delete a webhook.
     *
     * @param string $webhook_id The webhook ID.
     * @return void
     * @throws RevolutRejectedException      If Revolut refuses the request.
     * @throws RevolutUnknownResultException If the request has no clear result.
     */
    public function delete_webhook(string $webhook_id): void
    {
        $this->send('DELETE', RevolutConstant::WEBHOOKS_PATH . '/' . rawurlencode($webhook_id));
    }

    /**
     * Send one request.
     *
     * @param string                    $method          GET, POST or DELETE.
     * @param string                    $path            The path.
     * @param array<string, mixed>|null $payload         The JSON body of a POST.
     * @param string                    $idempotency_key The idempotency key, or an empty string.
     * @return array<mixed>
     * @throws RevolutRejectedException      If Revolut refuses the request.
     * @throws RevolutUnknownResultException If the request has no clear result.
     */
    protected function send(string $method, string $path, ?array $payload = null, string $idempotency_key = ''): array
    {
        $headers = [
            RevolutConstant::HEADER_AUTHORIZATION => 'Bearer ' . $this->secret_key,
            RevolutConstant::HEADER_API_VERSION => RevolutConstant::API_VERSION,
            RevolutConstant::HEADER_USER_AGENT => RevolutConstant::USER_AGENT,
        ];

        if ($idempotency_key !== '') {
            $headers[RevolutConstant::HEADER_IDEMPOTENCY_KEY] = $idempotency_key;
        }

        $url = $this->base_url() . $path;

        // with_body() sets the Content-Type header, so the header list leaves it out.
        try {
            $request = Http::with_headers($headers)->timeout(RevolutConstant::TIMEOUT_SECONDS);

            if ($method === 'GET') {
                $response = $request->get($url);
            } elseif ($method === 'DELETE') {
                $response = $request->delete($url);
            } else {
                $body = (string) wp_json_encode((object) ($payload ?? []), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                $response = $request->with_body($body, RevolutConstant::CONTENT_TYPE)->post($url);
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
     * @throws RevolutRejectedException      If Revolut refuses the request.
     * @throws RevolutUnknownResultException If the response has no clear result.
     */
    protected function decode($response): array
    {
        $status = (int) $response->status();

        if ($status === RevolutConstant::NO_CONTENT_STATUS) {
            return [];
        }

        $body = $response->json();

        if (!is_array($body)) {
            throw $this->unknown_result();
        }

        if ($status >= 200 && $status < 300) {
            return $body;
        }

        if (!in_array($status, RevolutConstant::REJECTED_STATUSES, true)) {
            throw $this->unknown_result();
        }

        throw new RevolutRejectedException($this->error_message($status, $body)); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Caught inside Revolut, which logs the message or wraps it with throw_anyway(); it never reaches output from here.
    }

    /**
     * Get the error message of a refusal: Revolut's message, or its error code when it sends none.
     *
     * @param int                  $status The HTTP status.
     * @param array<string, mixed> $body   The decoded response body.
     * @return string
     */
    protected function error_message(int $status, array $body): string
    {
        $message = '';

        if (is_string($body['message'] ?? null) && $body['message'] !== '') {
            $message = $body['message'];
        } elseif (is_scalar($body['code'] ?? null) && (string) $body['code'] !== '') {
            /* translators: %s: Revolut error code. */
            $message = sprintf(__('Revolut error code %s.', 'kirki-ecommerce-revolut'), (string) $body['code']);
        } else {
            $message = __('Revolut refused the request.', 'kirki-ecommerce-revolut');
        }

        if (in_array($status, RevolutConstant::AUTH_ERROR_STATUSES, true)) {
            $message .= ' ' . __('Check the secret key and Sandbox Mode. Keys with request signing are not supported.', 'kirki-ecommerce-revolut');
        }

        return $message;
    }

    /**
     * Get the API host of the selected mode.
     *
     * @return string
     */
    protected function base_url(): string
    {
        return $this->sandbox ? RevolutConstant::SANDBOX_BASE_URL : RevolutConstant::LIVE_BASE_URL;
    }

    /**
     * Create the exception for a request with no clear result.
     *
     * @return RevolutUnknownResultException
     */
    protected function unknown_result(): RevolutUnknownResultException
    {
        return new RevolutUnknownResultException(__('Revolut did not give a clear result.', 'kirki-ecommerce-revolut'));
    }
}
