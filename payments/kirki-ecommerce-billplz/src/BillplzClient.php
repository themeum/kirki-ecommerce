<?php

namespace Kirki\Ecommerce\Payments;

use Kirki\Ecommerce\Framework\Supports\Facades\Http;
use Throwable;

defined('ABSPATH') || exit;

/**
 * Thin client for the Billplz Bill API (v3).
 *
 * Every request carries the secret key in the Authorization header. No message from this class
 * holds a URL, a header, or a request body, so a log entry can never hold the key.
 */
class BillplzClient
{
    /** @var string */
    protected string $secret_key;

    /** @var bool */
    protected bool $sandbox;

    /**
     * @param string $secret_key The Billplz API secret key.
     * @param bool   $sandbox    Whether to call the sandbox host.
     */
    public function __construct(string $secret_key, bool $sandbox)
    {
        $this->secret_key = $secret_key;
        $this->sandbox = $sandbox;
    }

    /**
     * Create a bill.
     *
     * @param array<string, mixed> $payload The payload from BillplzTransactionBuilder.
     * @return array<string, mixed>
     * @throws BillplzRejectedException      If Billplz refuses the request.
     * @throws BillplzUnknownResultException If the request has no clear result.
     */
    public function create_bill(array $payload): array
    {
        return $this->send('POST', BillplzConstant::BILLS_PATH, $payload);
    }

    /**
     * Get one bill.
     *
     * @param string $bill_id The Billplz bill ID.
     * @return array<string, mixed>
     * @throws BillplzRejectedException      If Billplz refuses the request.
     * @throws BillplzUnknownResultException If the request has no clear result.
     */
    public function get_bill(string $bill_id): array
    {
        if (!preg_match(BillplzConstant::BILL_ID_PATTERN, $bill_id)) {
            throw new BillplzRejectedException(__('The Billplz bill ID is not valid.', 'kirki-ecommerce-billplz')); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Caught inside Billplz, which logs the message; it never reaches output from here.
        }

        return $this->send('GET', BillplzConstant::BILLS_PATH . '/' . $bill_id);
    }

    /**
     * Send one request.
     *
     * @param string                    $method  GET or POST.
     * @param string                    $path    The path.
     * @param array<string, mixed>|null $payload The form body of a POST.
     * @return array<string, mixed>
     * @throws BillplzRejectedException      If Billplz refuses the request.
     * @throws BillplzUnknownResultException If the request has no clear result.
     */
    protected function send(string $method, string $path, ?array $payload = null): array
    {
        $url = $this->base_url() . $path;

        try {
            $request = Http::as_form()
                ->with_headers([
                    BillplzConstant::HEADER_AUTHORIZATION => 'Basic ' . base64_encode($this->secret_key . ':'),
                    BillplzConstant::HEADER_USER_AGENT => BillplzConstant::USER_AGENT,
                ])
                ->timeout(BillplzConstant::TIMEOUT_SECONDS);

            $response = $method === 'GET' ? $request->get($url) : $request->post($url, $payload ?? []);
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
     * @throws BillplzRejectedException      If Billplz refuses the request.
     * @throws BillplzUnknownResultException If the response has no clear result.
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

        if (!in_array($status, BillplzConstant::REJECTED_STATUSES, true)) {
            throw $this->unknown_result();
        }

        throw new BillplzRejectedException($this->error_message($status, $body)); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Caught inside Billplz, which logs the message or wraps it with throw_anyway(); it never reaches output from here.
    }

    /**
     * Get the error message of a refusal. Billplz sends `error.message` as a string or a list of strings.
     *
     * @param int                  $status The HTTP status.
     * @param array<string, mixed> $body   The decoded response body.
     * @return string
     */
    protected function error_message(int $status, array $body): string
    {
        $error = is_array($body['error'] ?? null) ? $body['error'] : [];
        $messages = is_array($error['message'] ?? null) ? $error['message'] : [$error['message'] ?? ''];
        $message = implode(' ', array_filter(array_map('strval', array_filter($messages, 'is_scalar'))));

        if ($message === '') {
            $message = __('Billplz refused the request.', 'kirki-ecommerce-billplz');
        }

        if ($status === BillplzConstant::AUTH_ERROR_STATUS) {
            $message .= ' ' . __('Check the secret key and Sandbox Mode.', 'kirki-ecommerce-billplz');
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
        return $this->sandbox ? BillplzConstant::SANDBOX_BASE_URL : BillplzConstant::LIVE_BASE_URL;
    }

    /**
     * Create the exception for a request with no clear result.
     *
     * @return BillplzUnknownResultException
     */
    protected function unknown_result(): BillplzUnknownResultException
    {
        return new BillplzUnknownResultException(__('Billplz did not give a clear result.', 'kirki-ecommerce-billplz'));
    }
}
