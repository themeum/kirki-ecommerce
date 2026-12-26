<?php

namespace Kirki\Ecommerce\Payments;

use Exception;
use Kirki\Ecommerce\Framework\Supports\Facades\Cache;
use Kirki\Ecommerce\Framework\Supports\Facades\Http;
use Kirki\Ecommerce\Framework\Supports\Facades\Log;

use function Kirki\Ecommerce\Framework\throw_anyway;

defined('ABSPATH') || exit;

/**
 * Thin client for the Global Payments GP API. No message holds the App Key or a token.
 */
class GlobalpaymentsClient
{
    /** @var string */
    protected string $app_id;

    /** @var string */
    protected string $app_key;

    /** @var bool */
    protected bool $sandbox;

    /**
     * @param string $app_id
     * @param string $app_key
     * @param bool   $sandbox
     */
    public function __construct(string $app_id, string $app_key, bool $sandbox)
    {
        $this->app_id = $app_id;
        $this->app_key = $app_key;
        $this->sandbox = $sandbox;
    }

    /**
     * Create a hosted payment page link.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     * @throws GlobalpaymentsRejectedException      If Global Payments refuses the request.
     * @throws GlobalpaymentsUnknownResultException If the request has no clear result.
     */
    public function create_link(array $payload): array
    {
        return $this->post(GlobalpaymentsConstant::LINKS_PATH, $payload);
    }

    /**
     * Get the account for the payment page. Some apps have a separate account for it, and Global
     * Payments lists the accounts of an app only in the access token answer.
     *
     * @return string
     * @throws GlobalpaymentsRejectedException      If Global Payments refuses the credentials.
     * @throws GlobalpaymentsUnknownResultException If the request has no clear result.
     */
    public function payment_account_name(): string
    {
        $key = $this->token_key() . '_account';
        $name = Cache::get($key);

        if (is_string($name) && $name !== '') {
            return $name;
        }

        $names = array_column((array) ($this->request_token()['scope']['accounts'] ?? []), 'name');
        $name = in_array(GlobalpaymentsConstant::HOSTED_ACCOUNT_NAME, $names, true)
            ? GlobalpaymentsConstant::HOSTED_ACCOUNT_NAME
            : GlobalpaymentsConstant::DEFAULT_ACCOUNT_NAME;

        Cache::put($key, $name, GlobalpaymentsConstant::TOKEN_CACHE_SECONDS);

        return $name;
    }

    /**
     * @param string $transaction_id
     * @return array<string, mixed>
     * @throws GlobalpaymentsRejectedException      If Global Payments refuses the request.
     * @throws GlobalpaymentsUnknownResultException If the request has no clear result.
     */
    public function get_transaction(string $transaction_id): array
    {
        return $this->send('GET', GlobalpaymentsConstant::TRANSACTIONS_PATH . '/' . rawurlencode($transaction_id));
    }

    /**
     * Get the transactions with a merchant reference.
     *
     * @param string $reference
     * @return array<int, array<string, mixed>>
     * @throws GlobalpaymentsRejectedException      If Global Payments refuses the request.
     * @throws GlobalpaymentsUnknownResultException If the answer has no transaction list.
     */
    public function search_transactions(string $reference): array
    {
        $body = $this->send('GET', GlobalpaymentsConstant::TRANSACTIONS_PATH, ['reference' => $reference]);

        if (!is_array($body['transactions'] ?? null)) {
            throw $this->unknown_result();
        }

        return array_values(array_filter($body['transactions'], function ($transaction) use ($reference) {
            if (!is_array($transaction) || ($transaction['reference'] ?? '') !== $reference) {
                return false;
            }

            $type = $transaction['type'] ?? null;

            return strpos((string) ($transaction['id'] ?? ''), 'TRN_') === 0
                && $type !== 'REFUND'
                && !($type === '' && ($transaction['status'] ?? '') === 'INITIATED');
        }));
    }

    /**
     * Check if a card is enrolled in 3-D Secure.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     * @throws GlobalpaymentsRejectedException      If Global Payments refuses the request.
     * @throws GlobalpaymentsUnknownResultException If the request has no clear result.
     */
    public function check_enrollment(array $payload): array
    {
        return $this->post(GlobalpaymentsConstant::AUTHENTICATIONS_PATH, $payload);
    }

    /**
     * @param string               $authentication_id
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     * @throws GlobalpaymentsRejectedException      If Global Payments refuses the request.
     * @throws GlobalpaymentsUnknownResultException If the request has no clear result.
     */
    public function initiate_authentication(string $authentication_id, array $payload): array
    {
        return $this->post(GlobalpaymentsConstant::AUTHENTICATIONS_PATH . '/' . rawurlencode($authentication_id) . '/initiate', $payload);
    }

    /**
     * @param string $authentication_id
     * @return array<string, mixed>
     * @throws GlobalpaymentsRejectedException      If Global Payments refuses the request.
     * @throws GlobalpaymentsUnknownResultException If the request has no clear result.
     */
    public function authentication_result(string $authentication_id): array
    {
        return $this->send('GET', GlobalpaymentsConstant::AUTHENTICATIONS_PATH . '/' . rawurlencode($authentication_id) . '/result');
    }

    /**
     * Charge a tokenized card.
     *
     * @param array<string, mixed> $payload
     * @param string               $idempotency_key
     * @return array<string, mixed>
     * @throws GlobalpaymentsRejectedException      If the card is declined or the request is refused.
     * @throws GlobalpaymentsUnknownResultException If the request has no clear result.
     */
    public function sale(array $payload, string $idempotency_key): array
    {
        return $this->post(GlobalpaymentsConstant::TRANSACTIONS_PATH, $payload, $idempotency_key);
    }

    /**
     * @param string               $transaction_id
     * @param array<string, mixed> $payload
     * @param string               $idempotency_key
     * @return array<string, mixed>
     * @throws GlobalpaymentsRejectedException      If Global Payments refuses the refund.
     * @throws GlobalpaymentsUnknownResultException If the request has no clear result.
     */
    public function refund(string $transaction_id, array $payload, string $idempotency_key): array
    {
        return $this->post(GlobalpaymentsConstant::TRANSACTIONS_PATH . '/' . rawurlencode($transaction_id) . '/refund', $payload, $idempotency_key);
    }

    /**
     * Get a new short-lived token that can only tokenize a card. It goes to the browser, so it
     * is never cached or shared.
     *
     * @return string
     * @throws GlobalpaymentsRejectedException      If Global Payments refuses the request.
     * @throws GlobalpaymentsUnknownResultException If the request has no clear result.
     */
    public function browser_token(): string
    {
        $body = $this->request_token([
            'interval_to_expire' => GlobalpaymentsConstant::BROWSER_TOKEN_INTERVAL,
            'restricted_token' => 'YES',
            'permissions' => [GlobalpaymentsConstant::BROWSER_TOKEN_PERMISSION],
        ]);

        return (string) $body['token'];
    }

    /**
     * Send a POST that changes something. HTTP 200 with a declined or error result is a refusal.
     *
     * @param string               $path
     * @param array<string, mixed> $payload
     * @param string               $idempotency_key
     * @return array<string, mixed>
     * @throws GlobalpaymentsRejectedException      If Global Payments refuses the request.
     * @throws GlobalpaymentsUnknownResultException If the request has no clear result.
     */
    protected function post(string $path, array $payload, string $idempotency_key = ''): array
    {
        $body = $this->send('POST', $path, $payload, $idempotency_key);

        if (in_array($body['action']['result_code'] ?? '', GlobalpaymentsConstant::DECLINED_RESULTS, true)) {
            throw_anyway($this->error_message($body), GlobalpaymentsRejectedException::class);
        }

        return $body;
    }

    /**
     * Send an authorized request and classify the answer.
     *
     * @param string               $method          GET or POST.
     * @param string               $path
     * @param array<string, mixed> $data            The query or the body.
     * @param string               $idempotency_key
     * @return array<string, mixed>
     * @throws GlobalpaymentsRejectedException      If Global Payments refuses the request.
     * @throws GlobalpaymentsUnknownResultException If the request has no clear result.
     */
    protected function send(string $method, string $path, array $data = [], string $idempotency_key = ''): array
    {
        $headers = $this->headers() + ['Authorization' => 'Bearer ' . $this->get_token()];

        if ($idempotency_key !== '') {
            $headers[GlobalpaymentsConstant::HEADER_IDEMPOTENCY] = $idempotency_key;
        }

        $request = Http::with_headers($headers)->timeout(GlobalpaymentsConstant::TIMEOUT_SECONDS);
        $response = $method === 'GET'
            ? $request->get($this->base_url() . $path, $data)
            : $request->as_json()->post($this->base_url() . $path, $data);

        if ($response->status() === 401) {
            Cache::forget($this->token_key());
            Cache::forget($this->token_key() . '_account');
        }

        return $this->read($response);
    }

    /**
     * @param mixed $response The framework HTTP response.
     * @return array<string, mixed>
     * @throws GlobalpaymentsRejectedException      If Global Payments refuses the request.
     * @throws GlobalpaymentsUnknownResultException If the request has no clear result.
     */
    protected function read($response): array
    {
        $status = (int) $response->status();
        $body = $response->json();

        $refused = is_array($body) && (string) ($body['detailed_error_code'] ?? '') === GlobalpaymentsConstant::REFUSED_CURRENCY_ERROR;

        if ($status < 200 || ($status >= 500 && !$refused) || !is_array($body)) {
            if ($status >= 500 && is_array($body)) {
                Log::warning(sprintf('Global Payments answered HTTP %d: %s', $status, $this->error_message($body)));
            }

            throw $this->unknown_result();
        }

        if ($status >= 300) {
            if (($body['error_code'] ?? '') === GlobalpaymentsConstant::DUPLICATE_ERROR) {
                throw $this->unknown_result();
            }

            throw_anyway($this->error_message($body), GlobalpaymentsRejectedException::class);
        }

        return $body;
    }

    /**
     * Get the cached server token, and renew it under a lock when it is due.
     *
     * @return string
     * @throws Exception If no token exists and the renewal fails or is already running.
     */
    protected function get_token(): string
    {
        $token = Cache::get($this->token_key());

        if (is_string($token) && $token !== '') {
            return $token;
        }

        $token = Cache::lock($this->token_key() . '_lock', GlobalpaymentsConstant::TOKEN_LOCK_SECONDS)->get(function () {
            $body = $this->request_token();
            $lifetime = (int) ($body['seconds_to_expire'] ?? 0);
            $seconds = $lifetime > 0 ? min(GlobalpaymentsConstant::TOKEN_CACHE_SECONDS, $lifetime) : GlobalpaymentsConstant::TOKEN_CACHE_SECONDS;

            Cache::put($this->token_key(), (string) $body['token'], $seconds);

            return (string) $body['token'];
        });

        // Another request holds the lock. A second token is valid, so ask for one.
        return is_string($token) ? $token : (string) $this->request_token()['token'];
    }

    /**
     * @param array<string, mixed> $extra Extra body fields.
     * @return array<string, mixed>
     * @throws GlobalpaymentsRejectedException      If Global Payments refuses the credentials.
     * @throws GlobalpaymentsUnknownResultException If the request has no clear result.
     */
    protected function request_token(array $extra = []): array
    {
        $nonce = gmdate('Y-m-d\TH:i:s.000\Z') . '-' . bin2hex(random_bytes(4));

        $response = Http::with_headers($this->headers())
            ->timeout(GlobalpaymentsConstant::TIMEOUT_SECONDS)
            ->as_json()
            ->post($this->base_url() . GlobalpaymentsConstant::TOKEN_PATH, array_merge([
                'app_id' => $this->app_id,
                'nonce' => $nonce,
                'secret' => hash('sha512', $nonce . $this->app_key),
                'grant_type' => 'client_credentials',
            ], $extra));

        $body = $this->read($response);

        if (empty($body['token'])) {
            throw $this->unknown_result();
        }

        return $body;
    }

    /**
     * @return array<string, string>
     */
    protected function headers(): array
    {
        return [
            'X-GP-Version' => GlobalpaymentsConstant::API_VERSION,
            'User-Agent' => GlobalpaymentsConstant::USER_AGENT,
            'Accept' => 'application/json',
        ];
    }

    /**
     * @return string
     */
    protected function token_key(): string
    {
        return 'globalpayments_token_' . md5(($this->sandbox ? 'sandbox' : 'live') . '|' . $this->app_id . '|' . $this->app_key);
    }

    /**
     * @return string
     */
    protected function base_url(): string
    {
        return $this->sandbox ? GlobalpaymentsConstant::SANDBOX_BASE_URL : GlobalpaymentsConstant::LIVE_BASE_URL;
    }

    /**
     * @param array<string, mixed> $body
     * @return string
     */
    protected function error_message(array $body): string
    {
        $message = $body['detailed_error_description'] ?? $body['payment_method']['message'] ?? '';

        return is_string($message) && $message !== ''
            ? $message
            : __('Global Payments refused the request.', 'kirki-ecommerce-global-payments');
    }

    /**
     * @return GlobalpaymentsUnknownResultException
     */
    protected function unknown_result(): GlobalpaymentsUnknownResultException
    {
        return new GlobalpaymentsUnknownResultException(__('Global Payments did not give a clear result.', 'kirki-ecommerce-global-payments'));
    }
}
