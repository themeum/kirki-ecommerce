<?php

namespace Kirki\Ecommerce\Payments;

use Kirki\Ecommerce\Framework\Supports\Facades\Http;
use Throwable;

defined('ABSPATH') || exit;

/**
 * Thin client for the Flutterwave v3 API.
 *
 * Every request carries the secret key in the Authorization header. No message from this class
 * holds a URL, a header, or a request body, so a log entry can never hold the key.
 */
class FlutterwaveClient
{
    /** @var string */
    protected string $secret_key;

    /**
     * @param string $secret_key The secret key.
     */
    public function __construct(string $secret_key)
    {
        $this->secret_key = $secret_key;
    }

    /**
     * Create a hosted payment. The answer holds the payment page URL in `link`.
     *
     * @param array<string, mixed> $payload The payload from FlutterwaveTransactionBuilder.
     * @return array<string, mixed>
     * @throws FlutterwaveRejectedException      If Flutterwave refuses the request.
     * @throws FlutterwaveUnknownResultException If the request has no clear result.
     */
    public function create_payment(array $payload): array
    {
        return $this->send(FlutterwaveConstant::PAYMENTS_PATH, $payload);
    }

    /**
     * Get one transaction by its Flutterwave ID.
     *
     * @param string $transaction_id The transaction ID.
     * @return array<string, mixed>
     * @throws FlutterwaveRejectedException      If Flutterwave refuses the request.
     * @throws FlutterwaveUnknownResultException If the request has no clear result.
     */
    public function verify_transaction(string $transaction_id): array
    {
        return $this->send(FlutterwaveConstant::TRANSACTIONS_PATH . rawurlencode($transaction_id) . FlutterwaveConstant::VERIFY_PATH_SUFFIX);
    }

    /**
     * Get the transaction of a payment reference.
     *
     * @param string $reference The tx_ref of the payment.
     * @return array<string, mixed>
     * @throws FlutterwaveRejectedException      If Flutterwave has no transaction or refuses the request.
     * @throws FlutterwaveUnknownResultException If the request has no clear result.
     */
    public function verify_by_reference(string $reference): array
    {
        return $this->send(FlutterwaveConstant::VERIFY_BY_REFERENCE_PATH . rawurlencode($reference));
    }

    /**
     * Refund a transaction, in full or in part.
     *
     * @param string $transaction_id The transaction ID.
     * @param string $amount         The amount, in major units of the transaction currency.
     * @return array<string, mixed>
     * @throws FlutterwaveRejectedException      If Flutterwave refuses the refund.
     * @throws FlutterwaveUnknownResultException If the request has no clear result.
     */
    public function refund_transaction(string $transaction_id, string $amount): array
    {
        return $this->send(
            FlutterwaveConstant::TRANSACTIONS_PATH . rawurlencode($transaction_id) . FlutterwaveConstant::REFUND_PATH_SUFFIX,
            ['amount' => $amount]
        );
    }

    /**
     * Send one request: a POST when there is a payload, otherwise a GET.
     *
     * @param string                    $path    The path.
     * @param array<string, mixed>|null $payload The JSON body of a POST.
     * @return array<string, mixed> The `data` object of the answer.
     * @throws FlutterwaveRejectedException      If Flutterwave refuses the request.
     * @throws FlutterwaveUnknownResultException If the request has no clear result.
     */
    protected function send(string $path, ?array $payload = null): array
    {
        $url = FlutterwaveConstant::BASE_URL . $path;

        // with_body() sets the Content-Type header, so the header list leaves it out.
        try {
            $request = Http::with_headers([
                'Authorization' => 'Bearer ' . $this->secret_key,
                'User-Agent' => FlutterwaveConstant::USER_AGENT,
            ])->timeout(FlutterwaveConstant::TIMEOUT_SECONDS);

            if ($payload === null) {
                $response = $request->get($url);
            } else {
                $body = (string) wp_json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                $response = $request->with_body($body, FlutterwaveConstant::CONTENT_TYPE)->post($url);
            }
        } catch (Throwable $e) {
            throw $this->unknown_result();
        }

        return $this->decode($response);
    }

    /**
     * Get the data of a successful answer, or throw for a refusal or an unclear result.
     *
     * @param mixed $response The HTTP response.
     * @return array<string, mixed>
     * @throws FlutterwaveRejectedException      If Flutterwave refuses the request.
     * @throws FlutterwaveUnknownResultException If the response has no clear result.
     */
    protected function decode($response): array
    {
        $status = (int) $response->status();
        $body = $response->json();

        if (!is_array($body)) {
            throw $this->unknown_result();
        }

        if ($status >= 200 && $status < 300 && ($body['status'] ?? '') === FlutterwaveConstant::API_SUCCESS && is_array($body['data'] ?? null)) {
            return $body['data'];
        }

        if ($status < 400 || $status >= 500 || in_array($status, FlutterwaveConstant::RETRYABLE_STATUSES, true)) {
            throw $this->unknown_result();
        }

        $message = is_string($body['message'] ?? null) && $body['message'] !== ''
            ? $body['message']
            : __('Flutterwave refused the request.', 'kirki-ecommerce-flutterwave');

        if (in_array($status, FlutterwaveConstant::AUTH_ERROR_STATUSES, true)) {
            $message .= ' ' . __('Check the secret key.', 'kirki-ecommerce-flutterwave');
        }

        throw new FlutterwaveRejectedException($message); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Caught inside Flutterwave, which logs the message or wraps it with throw_anyway(); it never reaches output from here.
    }

    /**
     * Create the exception for a request with no clear result.
     *
     * @return FlutterwaveUnknownResultException
     */
    protected function unknown_result(): FlutterwaveUnknownResultException
    {
        return new FlutterwaveUnknownResultException(__('Flutterwave did not give a clear result.', 'kirki-ecommerce-flutterwave'));
    }
}
