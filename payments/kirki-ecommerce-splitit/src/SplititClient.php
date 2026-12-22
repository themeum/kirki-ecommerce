<?php

namespace Kirki\Ecommerce\Payments;

use Kirki\Ecommerce\Framework\Supports\Facades\Cache;
use Kirki\Ecommerce\Framework\Supports\Facades\Http;
use Throwable;

defined('ABSPATH') || exit;

/**
 * Thin client for the Splitit v4 payment-link, plan and refund APIs.
 *
 * Every API request carries an OAuth access token and the terminal API key. No message from this
 * class holds a URL, a header, or a request body, so a log entry can never hold a secret.
 */
class SplititClient
{
    /** @var string */
    protected string $client_id;

    /** @var string */
    protected string $client_secret;

    /** @var string */
    protected string $api_key;

    /** @var bool */
    protected bool $sandbox;

    /**
     * @param string $client_id     The API client ID (the API username in the Splitit Merchant Hub).
     * @param string $client_secret The API client secret.
     * @param string $api_key       The terminal API key.
     * @param bool   $sandbox       Whether to use the Splitit sandbox hosts.
     */
    public function __construct(string $client_id, string $client_secret, string $api_key, bool $sandbox = true)
    {
        $this->client_id = $client_id;
        $this->client_secret = $client_secret;
        $this->api_key = $api_key;
        $this->sandbox = $sandbox;
    }

    /**
     * Change the keys of a decoded Splitit answer to start with a lower-case letter, at every depth.
     * Splitit documents its bodies with upper-case first letters. One form lets the code read both.
     *
     * @param mixed $value The decoded value.
     * @return mixed
     */
    public static function camel_keys($value)
    {
        if (!is_array($value)) {
            return $value;
        }

        $result = [];

        foreach ($value as $key => $item) {
            $result[is_string($key) ? lcfirst($key) : $key] = static::camel_keys($item);
        }

        return $result;
    }

    /**
     * Create a payment-link plan: an installment plan that the shopper completes on the Splitit page.
     *
     * @param array<string, mixed> $payload         The payload from SplititTransactionBuilder.
     * @param string               $idempotency_key The key that makes a repeat of this request safe.
     * @return array<string, mixed> The answer, with keys that start with a lower-case letter.
     * @throws SplititRejectedException      If Splitit refuses the request.
     * @throws SplititUnknownResultException If the request has no clear result.
     */
    public function create_payment_link(array $payload, string $idempotency_key): array
    {
        return $this->send('POST', SplititConstant::PAYMENT_LINK_PATH, $payload, $idempotency_key);
    }

    /**
     * Get one installment plan.
     *
     * @param string $plan_number The installment plan number.
     * @return array<string, mixed> The plan, with keys that start with a lower-case letter.
     * @throws SplititRejectedException      If Splitit refuses the request.
     * @throws SplititUnknownResultException If the request has no clear result.
     */
    public function get_plan(string $plan_number): array
    {
        return $this->send('GET', $this->plan_path(SplititConstant::PLAN_PATH, $plan_number));
    }

    /**
     * Refund part or all of an installment plan.
     *
     * @param string               $plan_number     The installment plan number.
     * @param array<string, mixed> $payload         The amount and the reference.
     * @param string               $idempotency_key The key that makes a repeat of this refund safe.
     * @return array<string, mixed> The answer, with keys that start with a lower-case letter.
     * @throws SplititRejectedException      If Splitit refuses the refund.
     * @throws SplititUnknownResultException If the request has no clear result.
     */
    public function create_refund(string $plan_number, array $payload, string $idempotency_key): array
    {
        return $this->send('POST', $this->plan_path(SplititConstant::REFUND_PATH, $plan_number), $payload, $idempotency_key);
    }

    /**
     * Fill the plan number into a path.
     *
     * @param string $path        The path with the {ipn} marker.
     * @param string $plan_number The installment plan number.
     * @return string
     */
    protected function plan_path(string $path, string $plan_number): string
    {
        return str_replace('{ipn}', rawurlencode($plan_number), $path);
    }

    /**
     * Send one API request. A 401 drops the stored token and tries once more with a new token.
     *
     * @param string                    $method          GET or POST.
     * @param string                    $path            The path.
     * @param array<string, mixed>|null $payload         The JSON body of a POST.
     * @param string                    $idempotency_key The idempotency key of a POST.
     * @param bool                      $is_retry        Whether this is the second try.
     * @return array<string, mixed>
     * @throws SplititRejectedException      If Splitit refuses the request.
     * @throws SplititUnknownResultException If the request has no clear result.
     */
    protected function send(string $method, string $path, ?array $payload = null, string $idempotency_key = '', bool $is_retry = false): array
    {
        $headers = [
            SplititConstant::HEADER_AUTHORIZATION => 'Bearer ' . $this->get_token(),
            SplititConstant::HEADER_API_KEY => $this->api_key,
            SplititConstant::HEADER_TOUCH_POINT => SplititConstant::TOUCH_POINT,
            SplititConstant::HEADER_USER_AGENT => SplititConstant::USER_AGENT,
        ];

        if ($idempotency_key !== '') {
            $headers[SplititConstant::HEADER_IDEMPOTENCY_KEY] = $idempotency_key;
        }

        $url = $this->api_host() . $path;

        // with_body() sets the Content-Type header, so the header list leaves it out.
        try {
            $request = Http::with_headers($headers)->timeout(SplititConstant::TIMEOUT_SECONDS);

            if ($method === 'GET') {
                $response = $request->get($url);
            } else {
                $body = (string) wp_json_encode((object) ($payload ?? []), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                $response = $request->with_body($body, SplititConstant::CONTENT_TYPE)->post($url);
            }
        } catch (Throwable $e) {
            throw $this->unknown_result();
        }

        if ((int) $response->status() === 401 && !$is_retry) {
            Cache::forget($this->token_key());

            return $this->send($method, $path, $payload, $idempotency_key, true);
        }

        return $this->decode($response);
    }

    /**
     * Get an access token. A stored token is reused until shortly before it expires. Two requests
     * that renew at the same time get two valid tokens, which does no harm.
     *
     * @return string
     * @throws SplititRejectedException      If Splitit refuses the credentials.
     * @throws SplititUnknownResultException If the token request has no clear result.
     */
    protected function get_token(): string
    {
        $stored = Cache::get($this->token_key());

        if (is_string($stored) && $stored !== '') {
            return $stored;
        }

        try {
            $response = Http::as_form()
                ->with_headers([SplititConstant::HEADER_USER_AGENT => SplititConstant::USER_AGENT])
                ->timeout(SplititConstant::TIMEOUT_SECONDS)
                ->post($this->token_url(), [
                    'grant_type' => SplititConstant::OAUTH_GRANT_TYPE,
                    'client_id' => $this->client_id,
                    'client_secret' => $this->client_secret,
                    'scope' => SplititConstant::OAUTH_SCOPE,
                ]);
        } catch (Throwable $e) {
            throw $this->unknown_result();
        }

        $body = $this->decode($response);
        $token = is_string($body['access_token'] ?? null) ? $body['access_token'] : '';

        if ($token === '') {
            // A success answer with no token is no clear result.
            throw $this->unknown_result();
        }

        $lifetime = is_numeric($body['expires_in'] ?? null) ? (int) $body['expires_in'] : 0;

        if ($lifetime > SplititConstant::TOKEN_SAFETY_SECONDS) {
            Cache::put($this->token_key(), $token, $lifetime - SplititConstant::TOKEN_SAFETY_SECONDS);
        }

        return $token;
    }

    /**
     * Get the cache key of the token. It differs for the sandbox and live environments and for each
     * client ID, and it holds no part of a secret.
     *
     * @return string
     */
    protected function token_key(): string
    {
        return SplititConstant::TOKEN_CACHE_PREFIX . hash('sha256', ($this->sandbox ? 'sandbox' : 'live') . '|' . $this->client_id);
    }

    /**
     * Get the API host of the environment.
     *
     * @return string
     */
    protected function api_host(): string
    {
        return $this->sandbox ? SplititConstant::API_HOST_SANDBOX : SplititConstant::API_HOST_LIVE;
    }

    /**
     * Get the token URL of the environment.
     *
     * @return string
     */
    protected function token_url(): string
    {
        return $this->sandbox ? SplititConstant::TOKEN_URL_SANDBOX : SplititConstant::TOKEN_URL_LIVE;
    }

    /**
     * Get the decoded body of a response, or throw for a refusal or an unclear result.
     *
     * @param mixed $response The HTTP response.
     * @return array<string, mixed> The body, with keys that start with a lower-case letter.
     * @throws SplititRejectedException      If Splitit refuses the request.
     * @throws SplititUnknownResultException If the response has no clear result.
     */
    protected function decode($response): array
    {
        $status = (int) $response->status();
        $body = $response->json();

        if (!is_array($body)) {
            throw $this->unknown_result();
        }

        $body = static::camel_keys($body);

        if ($status >= 200 && $status < 300) {
            return $body;
        }

        if (!in_array($status, SplititConstant::REJECTED_STATUSES, true)) {
            throw $this->unknown_result();
        }

        throw new SplititRejectedException($this->error_message($status, $body)); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Caught inside Splitit, which logs the message or wraps it with throw_anyway(); it never reaches output from here.
    }

    /**
     * Get the error message of a refusal: Splitit's message, or its error code when it sends none.
     *
     * @param int                  $status The HTTP status.
     * @param array<string, mixed> $body   The decoded response body.
     * @return string
     */
    protected function error_message(int $status, array $body): string
    {
        $error = is_array($body['error'] ?? null) ? $body['error'] : [];

        if (is_string($error['message'] ?? null) && $error['message'] !== '') {
            $message = $error['message'];
        } elseif (is_string($body['message'] ?? null) && $body['message'] !== '') {
            // A refund refusal has no error object: {"Message":"Plan initializing"}.
            $message = $body['message'];
        } elseif (is_string($body['error_description'] ?? null) && $body['error_description'] !== '') {
            $message = $body['error_description'];
        } elseif (is_string($body['error'] ?? null) && $body['error'] !== '') {
            $message = $body['error'];
        } elseif (is_scalar($error['code'] ?? null) && (string) $error['code'] !== '') {
            /* translators: %s: Splitit error code. */
            $message = sprintf(__('Splitit error code %s.', 'kirki-ecommerce-splitit'), (string) $error['code']);
        } else {
            $message = __('Splitit refused the request.', 'kirki-ecommerce-splitit');
        }

        if (in_array($status, SplititConstant::AUTH_ERROR_STATUSES, true)) {
            $message .= ' ' . __('Check the client ID, the client secret and the API key.', 'kirki-ecommerce-splitit');
        }

        return $message;
    }

    /**
     * Create the exception for a request with no clear result.
     *
     * @return SplititUnknownResultException
     */
    protected function unknown_result(): SplititUnknownResultException
    {
        return new SplititUnknownResultException(__('Splitit did not give a clear result.', 'kirki-ecommerce-splitit'));
    }
}
