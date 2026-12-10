<?php

namespace Kirki\Ecommerce\Payments;

use Kirki\Ecommerce\Framework\Supports\Facades\Http;
use Throwable;

defined('ABSPATH') || exit;

/**
 * Thin client for the Omise API.
 *
 * No message from this class holds the secret key, a card token, or a request body, so a log
 * entry can never hold them.
 */
class OmiseClient
{
    /** @var string */
    protected string $secret_key;

    /**
     * @param string $secret_key The Omise secret key.
     */
    public function __construct(string $secret_key)
    {
        $this->secret_key = $secret_key;
    }

    /**
     * Get the account, which holds the supported currencies.
     *
     * @return array<string, mixed>
     * @throws OmiseRejectedException      If Omise refuses the request.
     * @throws OmiseUnknownResultException If the request has no clear result.
     */
    public function get_account(): array
    {
        return $this->send('GET', OmiseConstant::ACCOUNT_PATH);
    }

    /**
     * Create a charge. A charge that Omise declines at once is a refusal.
     *
     * @param array<string, mixed> $payload The charge fields.
     * @return array<string, mixed>
     * @throws OmiseRejectedException      If Omise refuses or declines the charge.
     * @throws OmiseUnknownResultException If the request has no clear result.
     */
    public function create_charge(array $payload): array
    {
        $charge = $this->send('POST', OmiseConstant::CHARGES_PATH, $payload);
        $failure_code = is_string($charge['failure_code'] ?? null) ? $charge['failure_code'] : '';

        if ($failure_code !== '') {
            $message = is_string($charge['failure_message'] ?? null) && $charge['failure_message'] !== ''
                ? $failure_code . ': ' . $charge['failure_message']
                : $failure_code;

            throw OmiseRejectedException::with_code($message, $failure_code); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Caught inside Omise, which logs the message or wraps it with throw_anyway(); it never reaches output from here.
        }

        return $charge;
    }

    /**
     * Get a charge.
     *
     * @param string $charge_id The charge ID.
     * @return array<string, mixed>
     * @throws OmiseRejectedException      If Omise refuses the request.
     * @throws OmiseUnknownResultException If the request has no clear result.
     */
    public function get_charge(string $charge_id): array
    {
        return $this->send('GET', OmiseConstant::CHARGES_PATH . '/' . rawurlencode($charge_id));
    }

    /**
     * Get a payment source, which holds its type, amount, and currency.
     *
     * @param string $source_id The source ID.
     * @return array<string, mixed>
     * @throws OmiseRejectedException      If Omise refuses the request.
     * @throws OmiseUnknownResultException If the request has no clear result.
     */
    public function get_source(string $source_id): array
    {
        return $this->send('GET', OmiseConstant::SOURCES_PATH . '/' . rawurlencode($source_id));
    }

    /**
     * Create a refund.
     *
     * @param string               $charge_id The charge ID.
     * @param array<string, mixed> $payload   The amount and the metadata.
     * @return array<string, mixed>
     * @throws OmiseRejectedException      If Omise refuses the request.
     * @throws OmiseUnknownResultException If the request has no clear result.
     */
    public function create_refund(string $charge_id, array $payload): array
    {
        return $this->send('POST', $this->refunds_path($charge_id), $payload);
    }

    /**
     * Get a refund.
     *
     * @param string $charge_id The charge ID.
     * @param string $refund_id The refund ID.
     * @return array<string, mixed>
     * @throws OmiseRejectedException      If Omise refuses the request.
     * @throws OmiseUnknownResultException If the request has no clear result.
     */
    public function get_refund(string $charge_id, string $refund_id): array
    {
        return $this->send('GET', $this->refunds_path($charge_id) . '/' . rawurlencode($refund_id));
    }

    /**
     * List the refunds of a charge.
     *
     * @param string $charge_id The charge ID.
     * @return array<string, mixed>
     * @throws OmiseRejectedException      If Omise refuses the request.
     * @throws OmiseUnknownResultException If the request has no clear result.
     */
    public function list_refunds(string $charge_id): array
    {
        return $this->send('GET', $this->refunds_path($charge_id));
    }

    /**
     * Get the refunds path of a charge.
     *
     * @param string $charge_id The charge ID.
     * @return string
     */
    protected function refunds_path(string $charge_id): string
    {
        return OmiseConstant::CHARGES_PATH . '/' . rawurlencode($charge_id) . OmiseConstant::REFUNDS_SEGMENT;
    }

    /**
     * Send one request, and get the decoded body. A POST is JSON, because Omise answers a form-encoded
     * `webhook_endpoints[0]`, which WordPress produces for a list, with HTTP 500.
     *
     * @param string                    $method  GET or POST.
     * @param string                    $path    The path after the host.
     * @param array<string, mixed>|null $payload The fields of a POST.
     * @return array<string, mixed>
     * @throws OmiseRejectedException      If Omise refuses the request.
     * @throws OmiseUnknownResultException If the request has no clear result.
     */
    protected function send(string $method, string $path, ?array $payload = null): array
    {
        $url = OmiseConstant::API_HOST . $path;

        try {
            $request = Http::with_headers([
                'Authorization' => 'Basic ' . base64_encode($this->secret_key . ':'),
                OmiseConstant::HEADER_API_VERSION => OmiseConstant::API_VERSION,
            ])->accept_json()->timeout(OmiseConstant::TIMEOUT_SECONDS);

            $response = $method === 'GET' ? $request->get($url) : $request->as_json()->post($url, $payload ?? []);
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
     * @throws OmiseRejectedException      If Omise refuses the request.
     * @throws OmiseUnknownResultException If the response has no clear result.
     */
    protected function decode($response): array
    {
        $status = (int) $response->status();
        $body = $response->json();

        if ($status >= OmiseConstant::FIRST_SERVER_ERROR_STATUS || in_array($status, OmiseConstant::UNKNOWN_RESULT_STATUSES, true) || !is_array($body)) {
            throw $this->unknown_result();
        }

        if (($body['object'] ?? '') === OmiseConstant::OBJECT_ERROR) {
            $code = is_string($body['code'] ?? null) ? $body['code'] : '';
            $message = is_string($body['message'] ?? null) && $body['message'] !== '' ? $body['message'] : $code;

            if ($status === 401) {
                $message = __('The Omise keys are not valid. Check the Secret Key.', 'kirki-ecommerce-omise');
            }

            throw OmiseRejectedException::with_code($message, $code); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Caught inside Omise, which logs the message or wraps it with throw_anyway(); it never reaches output from here.
        }

        if ($status >= 200 && $status < 300) {
            return $body;
        }

        throw $this->unknown_result();
    }

    /**
     * Create the exception for a request with no clear result.
     *
     * @return OmiseUnknownResultException
     */
    protected function unknown_result(): OmiseUnknownResultException
    {
        return new OmiseUnknownResultException(__('Omise did not give a clear result.', 'kirki-ecommerce-omise'));
    }
}
