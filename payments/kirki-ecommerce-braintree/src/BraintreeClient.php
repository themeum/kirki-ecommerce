<?php

namespace Kirki\Ecommerce\Payments;

use Kirki\Ecommerce\Framework\Supports\Facades\Http;
use Throwable;

defined('ABSPATH') || exit;

/**
 * Thin client for the Braintree GraphQL API.
 *
 * Every answer becomes data, a BraintreeRejectedException (Braintree made no change), or a
 * BraintreeUnknownResultException (the change may or may not have happened). No message from this
 * class holds a key, a header, a payment token or a request body.
 */
class BraintreeClient
{
    /** @var string */
    protected string $public_key;

    /** @var string */
    protected string $private_key;

    /** @var bool */
    protected bool $sandbox;

    /**
     * @param string $public_key  The API public key.
     * @param string $private_key The API private key.
     * @param bool   $sandbox     Whether to use the sandbox environment.
     */
    public function __construct(string $public_key, string $private_key, bool $sandbox)
    {
        $this->public_key = $public_key;
        $this->private_key = $private_key;
        $this->sandbox = $sandbox;
    }

    /**
     * Get the merchant accounts of the Braintree account.
     *
     * @return array<int, array<string, mixed>> Each with id, currencyCode, isDefault and status.
     * @throws BraintreeRejectedException      If Braintree refuses the request.
     * @throws BraintreeUnknownResultException If the request has no clear result.
     */
    public function merchant_accounts(): array
    {
        $data = $this->send(BraintreeQuery::MERCHANT_ACCOUNTS);
        $edges = $data['viewer']['merchant']['merchantAccounts']['edges'] ?? null;

        if (!is_array($edges)) {
            throw $this->unknown_result();
        }

        return $this->edge_nodes($edges);
    }

    /**
     * Create a client token for the browser SDK.
     *
     * @param string $merchant_account_id The merchant account of the order currency, or empty for the default account.
     * @return string
     * @throws BraintreeRejectedException      If Braintree refuses the request.
     * @throws BraintreeUnknownResultException If the request has no clear result.
     */
    public function create_client_token(string $merchant_account_id): string
    {
        $client_token = $merchant_account_id === '' ? (object) [] : ['merchantAccountId' => $merchant_account_id];
        $data = $this->send(BraintreeQuery::CREATE_CLIENT_TOKEN, ['input' => ['clientToken' => $client_token]]);
        $token = $data['createClientToken']['clientToken'] ?? null;

        if (!is_string($token) || $token === '') {
            throw $this->unknown_result();
        }

        return $token;
    }

    /**
     * Charge a card nonce, with capture.
     *
     * @param array<string, mixed> $input The ChargeCreditCardInput.
     * @return array<string, mixed> The transaction.
     * @throws BraintreeRejectedException      If Braintree refuses the request.
     * @throws BraintreeUnknownResultException If the request has no clear result.
     */
    public function charge_credit_card(array $input): array
    {
        return $this->transaction_from($this->send(BraintreeQuery::CHARGE_CREDIT_CARD, ['input' => $input]), 'chargeCreditCard');
    }

    /**
     * Charge any single-use payment method nonce (PayPal, Venmo, Apple Pay, Google Pay, local
     * payment), with capture.
     *
     * @param array<string, mixed> $input The ChargePaymentMethodInput.
     * @return array<string, mixed> The transaction.
     * @throws BraintreeRejectedException      If Braintree refuses the request.
     * @throws BraintreeUnknownResultException If the request has no clear result.
     */
    public function charge_payment_method(array $input): array
    {
        return $this->transaction_from($this->send(BraintreeQuery::CHARGE_PAYMENT_METHOD, ['input' => $input]), 'chargePaymentMethod');
    }

    /**
     * Vault a US bank account nonce and verify the account.
     *
     * @param array<string, mixed> $input The VaultUsBankAccountInput.
     * @return array<string, mixed> The payload: paymentMethod and verification.
     * @throws BraintreeRejectedException      If Braintree refuses the request.
     * @throws BraintreeUnknownResultException If the request has no clear result.
     */
    public function vault_us_bank_account(array $input): array
    {
        $data = $this->send(BraintreeQuery::VAULT_US_BANK_ACCOUNT, ['input' => $input]);
        $payload = $data['vaultUsBankAccount'] ?? null;

        if (!is_array($payload) || !is_array($payload['paymentMethod'] ?? null)) {
            throw $this->unknown_result();
        }

        return $payload;
    }

    /**
     * Charge a vaulted and verified US bank account.
     *
     * @param array<string, mixed> $input The ChargeUsBankAccountInput.
     * @return array<string, mixed> The transaction.
     * @throws BraintreeRejectedException      If Braintree refuses the request.
     * @throws BraintreeUnknownResultException If the request has no clear result.
     */
    public function charge_us_bank_account(array $input): array
    {
        return $this->transaction_from($this->send(BraintreeQuery::CHARGE_US_BANK_ACCOUNT, ['input' => $input]), 'chargeUsBankAccount');
    }

    /**
     * Find the transactions that carry an order ID (the payment attempt).
     *
     * @param string $order_id
     * @return array<int, array<string, mixed>>
     * @throws BraintreeRejectedException      If Braintree refuses the request.
     * @throws BraintreeUnknownResultException If the request has no clear result.
     */
    public function find_transactions_by_order_id(string $order_id): array
    {
        $data = $this->send(BraintreeQuery::FIND_TRANSACTIONS, [
            'input' => ['orderId' => ['is' => $order_id]],
            'first' => BraintreeConstant::SEARCH_PAGE_SIZE,
        ]);
        $edges = $data['transactions']['edges'] ?? null;

        if (!is_array($edges)) {
            throw $this->unknown_result();
        }

        return $this->edge_nodes($edges);
    }

    /**
     * Get a transaction (with its refunds) or a refund by its global ID.
     *
     * @param string $id
     * @return array<string, mixed>|null Null when Braintree has no object with this ID.
     * @throws BraintreeRejectedException      If Braintree refuses the request.
     * @throws BraintreeUnknownResultException If the request has no clear result.
     */
    public function get_node(string $id): ?array
    {
        $data = $this->send(BraintreeQuery::NODE, ['id' => $id]);

        if (!array_key_exists('node', $data)) {
            throw $this->unknown_result();
        }

        return is_array($data['node']) ? $data['node'] : null;
    }

    /**
     * Refund a settled transaction, in full or in part.
     *
     * @param array<string, mixed> $input The RefundTransactionInput.
     * @return array<string, mixed> The refund.
     * @throws BraintreeRejectedException      If Braintree refuses the request.
     * @throws BraintreeUnknownResultException If the request has no clear result.
     */
    public function refund_transaction(array $input): array
    {
        $data = $this->send(BraintreeQuery::REFUND_TRANSACTION, ['input' => $input]);
        $refund = $data['refundTransaction']['refund'] ?? null;

        if (!is_array($refund) || empty($refund['id'])) {
            throw $this->unknown_result();
        }

        return $refund;
    }

    /**
     * Reverse a transaction in full: a void before settlement, a refund after.
     *
     * @param array<string, mixed> $input The ReverseTransactionInput.
     * @return array<string, mixed> The reversal: a Refund, or the voided Transaction.
     * @throws BraintreeRejectedException      If Braintree refuses the request.
     * @throws BraintreeUnknownResultException If the request has no clear result.
     */
    public function reverse_transaction(array $input): array
    {
        $data = $this->send(BraintreeQuery::REVERSE_TRANSACTION, ['input' => $input]);
        $reversal = $data['reverseTransaction']['reversal'] ?? null;

        if (!is_array($reversal) || empty($reversal['id'])) {
            throw $this->unknown_result();
        }

        return $reversal;
    }

    /**
     * Send one GraphQL document, and get its data.
     *
     * @param string               $document  The GraphQL document, without fragments.
     * @param array<string, mixed> $variables
     * @return array<string, mixed>
     * @throws BraintreeRejectedException      If Braintree refuses the request.
     * @throws BraintreeUnknownResultException If the request has no clear result.
     */
    protected function send(string $document, array $variables = []): array
    {
        $body = (string) wp_json_encode([
            'query' => $this->with_fragments($document),
            'variables' => (object) $variables,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        // with_body() sets the Content-Type header. A second one from with_headers() would be
        // sent as a duplicate, so the header list leaves it out.
        try {
            $response = Http::with_headers([
                BraintreeConstant::HEADER_AUTHORIZATION => 'Basic ' . base64_encode($this->public_key . ':' . $this->private_key),
                BraintreeConstant::HEADER_VERSION => BraintreeConstant::API_VERSION,
                BraintreeConstant::HEADER_USER_AGENT => BraintreeConstant::USER_AGENT,
            ])
                ->timeout(BraintreeConstant::TIMEOUT_SECONDS)
                ->with_body($body, BraintreeConstant::CONTENT_TYPE)
                ->post($this->api_url());
        } catch (Throwable $e) {
            throw $this->unknown_result();
        }

        return $this->decode($response);
    }

    /**
     * Get the data of a response, or throw for a refusal or an unclear result.
     *
     * The docs say Braintree answers HTTP 200 also for errors, so any other status is unclear.
     *
     * @param mixed $response The HTTP response.
     * @return array<string, mixed>
     * @throws BraintreeRejectedException      If Braintree refuses the request.
     * @throws BraintreeUnknownResultException If the response has no clear result.
     */
    protected function decode($response): array
    {
        $body = $response->json();

        if ((int) $response->status() !== BraintreeConstant::SUCCESS_STATUS || !is_array($body)) {
            throw $this->unknown_result();
        }

        $errors = $body['errors'] ?? null;

        if (is_array($errors) && $errors !== []) {
            throw $this->error_exception($errors); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Caught inside Braintree, which logs the message or wraps it with throw_anyway(); it never reaches output from here.
        }

        if (!is_array($body['data'] ?? null)) {
            throw $this->unknown_result();
        }

        return $body['data'];
    }

    /**
     * Get the exception for a list of GraphQL errors. It is a refusal only when every error has a
     * class that means "no change".
     *
     * @param array<int, mixed> $errors
     * @return BraintreeRejectedException|BraintreeUnknownResultException
     */
    protected function error_exception(array $errors)
    {
        foreach ($errors as $error) {
            $error_class = is_array($error) ? (string) ($error['extensions']['errorClass'] ?? '') : '';

            if (!in_array($error_class, BraintreeConstant::REJECTED_ERROR_CLASSES, true)) {
                return $this->unknown_result();
            }
        }

        $first = $errors[0];
        $message = is_string($first['message'] ?? null) && $first['message'] !== '' ? $first['message'] : $first['extensions']['errorClass'];

        return BraintreeRejectedException::with_error(
            $message,
            (string) $first['extensions']['errorClass'],
            (string) ($first['extensions']['legacyCode'] ?? '')
        );
    }

    /**
     * Read the transaction of a charge payload.
     *
     * @param array<string, mixed> $data     The response data.
     * @param string               $mutation The mutation field name.
     * @return array<string, mixed>
     * @throws BraintreeUnknownResultException If the answer has no transaction.
     */
    protected function transaction_from(array $data, string $mutation): array
    {
        $transaction = $data[$mutation]['transaction'] ?? null;

        if (!is_array($transaction) || empty($transaction['id'])) {
            throw $this->unknown_result();
        }

        return $transaction;
    }

    /**
     * Get the nodes of a GraphQL connection.
     *
     * @param array<int, mixed> $edges
     * @return array<int, array<string, mixed>>
     */
    protected function edge_nodes(array $edges): array
    {
        $nodes = [];

        foreach ($edges as $edge) {
            if (is_array($edge) && is_array($edge['node'] ?? null)) {
                $nodes[] = $edge['node'];
            }
        }

        return $nodes;
    }

    /**
     * Add the fragment definitions that a document uses. GraphQL refuses a document that defines a
     * fragment it does not use, so each fragment is added only when it is spread.
     *
     * @param string $document
     * @return string
     */
    protected function with_fragments(string $document): string
    {
        $fragments = [
            '...KirkiBraintreeTransaction' => BraintreeQuery::TRANSACTION_FIELDS,
            '...KirkiBraintreeRefund' => BraintreeQuery::REFUND_FIELDS,
        ];

        foreach ($fragments as $spread => $definition) {
            if (strpos($document, $spread) !== false) {
                $document .= "\n" . $definition;
            }
        }

        return $document;
    }

    /**
     * Get the GraphQL endpoint of the environment.
     *
     * @return string
     */
    protected function api_url(): string
    {
        return $this->sandbox ? BraintreeConstant::SANDBOX_API_URL : BraintreeConstant::LIVE_API_URL;
    }

    /**
     * Get the exception for an unclear result. Its message never holds the URL, a header or the body.
     *
     * @return BraintreeUnknownResultException
     */
    protected function unknown_result(): BraintreeUnknownResultException
    {
        return new BraintreeUnknownResultException(__('Braintree gave no clear answer.', 'kirki-ecommerce-braintree'));
    }
}
