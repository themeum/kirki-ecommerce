<?php

namespace Kirki\Ecommerce\Payments;

defined('ABSPATH') || exit;

/**
 * Fixed values of the Braintree gateway: hosts, scripts, statuses, methods, limits and delays.
 */
class BraintreeConstant
{
    const PROVIDER_ID = 'braintree';

    const SANDBOX_API_URL = 'https://payments.sandbox.braintree-api.com/graphql';
    const LIVE_API_URL = 'https://payments.braintree-api.com/graphql';

    /**
     * The Braintree-Version header. It fixes the GraphQL schema behaviour to this date.
     */
    const API_VERSION = '2026-12-01';
    const CONTENT_TYPE = 'application/json';
    const HEADER_AUTHORIZATION = 'Authorization';
    const HEADER_VERSION = 'Braintree-Version';
    const HEADER_USER_AGENT = 'User-Agent';

    /**
     * The User-Agent of every API request. Braintree answers a request that has the default
     * WordPress User-Agent with a SERVICE_AVAILABILITY timeout error, so the add-on sends its own.
     */
    const USER_AGENT = 'Kirki eCommerce Braintree/1.0.0';
    const SUCCESS_STATUS = 200;

    /**
     * Seconds to wait for an answer. A timeout is an unknown result, which a payment check resolves.
     */
    const TIMEOUT_SECONDS = 30;

    /**
     * GraphQL error classes that mean Braintree made no change. Every other class is an unknown result.
     */
    const REJECTED_ERROR_CLASSES = ['VALIDATION', 'AUTHENTICATION', 'AUTHORIZATION', 'NOT_FOUND', 'RESOURCE_LIMIT', 'NOT_IMPLEMENTED'];

    const SCRIPT_VERSION = '3.148.0';
    const SCRIPT_BASE_URL = 'https://js.braintreegateway.com/web/' . self::SCRIPT_VERSION . '/js/';
    const GOOGLE_PAY_SCRIPT_URL = 'https://pay.google.com/gp/p/js/pay.js';

    /**
     * Subresource integrity hashes of the pinned braintree-web component files.
     */
    const SCRIPT_INTEGRITY = [
        'client' => 'sha384-3/7aAk7+TMUXNBFwQWWT8DOOXV1YYmhdCdd5+rJ4hs/2ICrMKhrlvXP81i+5B6s1',
        'hosted-fields' => 'sha384-FMBqa3D/HmPDJO5UbjrSvOsC23ear20P19x/h26TjT9optpaP3X7FX0E6bpkZsfJ',
        'data-collector' => 'sha384-Cv4BCFHvCWL5s7eFL5Pw3UKeVm4HKecPLbfj1SsT6Ue3QXznPYV951hkrtBb7PHf',
        'three-d-secure' => 'sha384-Y+xqz9SNs1fTts69SRWrSUN1wqRctHh+22J4IEyPBP8xPYqhE0PUNCtS/UaVgYeN',
        'paypal-checkout' => 'sha384-Hxp9YJ6wtCSOHYlRRW2zl2lWBUZk+Jy2fYx3OHryaiHyS5E+kVlRLhaD6RzKTUjj',
        'venmo' => 'sha384-3iJIHyLvPe8NI2MER201xAEuRuShVnqMseAk11aWPlTYURihrUopaOHMR9kqQd0a',
        'apple-pay' => 'sha384-Ayv+vseF6tvAeNvPt5INTGhrBv66/sYjYTLxlQeXRcuxk/44DAnqdrOUa2hWwpXv',
        'google-payment' => 'sha384-4pv5vJS2D4BkhureJbp3+F5pddBmWIvEwYhCLIBd/h+gYQWL0AWov6gfFnK+5ZT7',
        'local-payment' => 'sha384-xMYeapXns8VBR+jq/+yRS9v3OCEMd+oKhiVf9aYf08Xi0vVkIDmnekY7JSIyU947',
        'us-bank-account' => 'sha384-OMvskDva6yLJf4UVziqTRFyHlo2sbx+PesAB7JwmZXQWjVNUb5sZ1L8VbbblSZOV',
    ];

    const RETURN_ARGUMENT = 'braintree_return';
    const RETURN_CHARGE = 'charge';
    const RETURN_LOCAL_START = 'local_start';
    const RETURN_LOCAL_FALLBACK = 'local';

    const FIELD_ATTEMPT = 'attempt';
    const FIELD_METHOD = 'method';
    const FIELD_NONCE = 'nonce';
    const FIELD_DEVICE_DATA = 'device_data';
    const FIELD_PAYMENT_ID = 'payment_id';
    const FIELD_SIGNATURE = 'bt_signature';
    const FIELD_PAYLOAD = 'bt_payload';

    const ATTEMPT_PATTERN = '/^(\d+)-[a-f0-9]{12}$/';
    const ATTEMPT_RANDOM_BYTES = 6;
    const NONCE_PATTERN = '/^[A-Za-z0-9_-]{1,512}$/';
    const PAYMENT_ID_PATTERN = '/^[A-Za-z0-9-]{1,64}$/';
    const MAX_DEVICE_DATA_LENGTH = 4096;

    /**
     * Prefix of the provisional transaction ID that links a local payment to its order.
     */
    const LOCAL_PAYMENT_ID_PREFIX = 'lpm:';

    const METHOD_CARD = 'card';
    const METHOD_PAYPAL = 'paypal';
    const METHOD_VENMO = 'venmo';
    const METHOD_APPLE_PAY = 'apple_pay';
    const METHOD_GOOGLE_PAY = 'google_pay';
    const METHOD_LOCAL = 'local';
    const METHOD_ACH = 'ach';
    const METHODS = [self::METHOD_CARD, self::METHOD_PAYPAL, self::METHOD_VENMO, self::METHOD_APPLE_PAY, self::METHOD_GOOGLE_PAY, self::METHOD_LOCAL, self::METHOD_ACH];

    /**
     * Methods whose result comes later, so their checks run for days.
     */
    const DELAYED_METHODS = [self::METHOD_LOCAL, self::METHOD_ACH];

    /**
     * Local payment methods with documented client parameters: countries, currencies and the
     * lowest amount in minor units (0 = no documented minimum).
     */
    const LOCAL_METHODS = [
        'ideal' => ['countries' => ['NL'], 'currencies' => ['EUR'], 'minimum' => 0],
        'bancontact' => ['countries' => ['BE'], 'currencies' => ['EUR'], 'minimum' => 100],
        'blik' => ['countries' => ['PL'], 'currencies' => ['PLN'], 'minimum' => 100],
        'eps' => ['countries' => ['AT'], 'currencies' => ['EUR'], 'minimum' => 100],
        'p24' => ['countries' => ['PL'], 'currencies' => ['EUR', 'PLN'], 'minimum' => 0],
        'mybank' => ['countries' => ['IT'], 'currencies' => ['EUR'], 'minimum' => 0],
        'grabpay' => ['countries' => ['SG'], 'currencies' => ['SGD'], 'minimum' => 100],
    ];

    const USD = 'USD';
    const ACH_TYPE = 'STANDARD';
    const ACH_ENTRY_CLASS = 'WEB';
    const ACH_VERIFICATION_METHOD = 'NETWORK_CHECK';
    const ACH_VERIFIED_STATUS = 'VERIFIED';

    /**
     * Payment method snapshot types of a bank debit. A bank debit is paid only when it settles.
     */
    const BANK_DEBIT_SNAPSHOT_TYPES = ['UsBankAccountDetails', 'UsBankAccountTransactionDetails'];
    const PAYPAL_SNAPSHOT_TYPE = 'PayPalTransactionDetails';

    const STATUS_SETTLED = 'SETTLED';
    const STATUS_VOIDED = 'VOIDED';
    const STATUS_SETTLEMENT_DECLINED = 'SETTLEMENT_DECLINED';

    /**
     * Statuses of a transaction whose money is captured.
     */
    const CAPTURED_STATUSES = ['SUBMITTED_FOR_SETTLEMENT', 'SETTLING', 'SETTLED', 'SETTLEMENT_CONFIRMED', 'SETTLEMENT_PENDING'];

    /**
     * Statuses of a bank debit that Braintree accepted but that has not settled yet.
     */
    const BANK_DEBIT_PENDING_STATUSES = ['SUBMITTED_FOR_SETTLEMENT', 'SETTLING', 'SETTLEMENT_PENDING', 'SETTLEMENT_CONFIRMED'];

    /**
     * Statuses of a transaction that can still change, so a check asks again.
     */
    const OPEN_STATUSES = ['AUTHORIZED', 'AUTHORIZING'];

    const FAILED_STATUSES = ['FAILED', 'GATEWAY_REJECTED', 'PROCESSOR_DECLINED', 'SETTLEMENT_DECLINED', 'VOIDED', 'AUTHORIZATION_EXPIRED'];

    const REFUND_DONE_STATUSES = ['SETTLING', 'SETTLED'];
    const REFUND_FAILED_STATUSES = ['FAILED', 'GATEWAY_REJECTED', 'PROCESSOR_DECLINED', 'SETTLEMENT_DECLINED', 'VOIDED'];

    const RISK_DECISION_REVIEW = 'REVIEW';

    /**
     * The legacy error code of a refund of a transaction that has not settled yet.
     */
    const LEGACY_CODE_NOT_SETTLED = '91506';

    const MERCHANT_ACCOUNT_ACTIVE = 'ACTIVE';
    const CURRENCY_CACHE_SECONDS = 12 * HOUR_IN_SECONDS;
    const CURRENCY_FAILURE_CACHE_SECONDS = 5 * MINUTE_IN_SECONDS;
    const CURRENCY_CACHE_KEY_PREFIX = 'kirki_braintree_merchant_accounts_';

    const SEARCH_PAGE_SIZE = 10;

    const WEBHOOK_PAYLOAD_PATTERN = '/^[A-Za-z0-9+=\/\n]+$/';
    const WEBHOOK_KIND_CHECK = 'check';
    const WEBHOOK_LOCAL_COMPLETED = 'local_payment_completed';
    const WEBHOOK_LOCAL_FUNDED = 'local_payment_funded';
    const WEBHOOK_LOCAL_REVERSED = 'local_payment_reversed';
    const WEBHOOK_LOCAL_EXPIRED = 'local_payment_expired';
    const WEBHOOK_TRANSACTION_SETTLED = 'transaction_settled';
    const WEBHOOK_TRANSACTION_SETTLEMENT_DECLINED = 'transaction_settlement_declined';

    /**
     * Webhook kinds that carry a transaction with our attempt as its order ID.
     */
    const WEBHOOK_TRANSACTION_KINDS = [self::WEBHOOK_LOCAL_FUNDED, self::WEBHOOK_TRANSACTION_SETTLED, self::WEBHOOK_TRANSACTION_SETTLEMENT_DECLINED];

    /**
     * Webhook kinds that end a local payment without a charge.
     */
    const WEBHOOK_LOCAL_ENDED_KINDS = [self::WEBHOOK_LOCAL_REVERSED, self::WEBHOOK_LOCAL_EXPIRED];

    const FIELD_MAX_LENGTH = 255;
    const POSTAL_CODE_MAX_LENGTH = 9;
    const THREE_D_SECURE_NAME_MAX_LENGTH = 50;
    const PHONE_MAX_DIGITS = 25;
    const STORE_NAME_MAX_LENGTH = 50;

    /**
     * Seconds to wait before each payment check of an instant method, counted from the one before:
     * 5 minutes, 15 minutes, 1 hour, 6 hours and 24 hours after the start.
     */
    const PAYMENT_CHECK_DELAYS_SECONDS = [300, 600, 2700, 18000, 64800];

    /**
     * Seconds to wait before each payment check of an ACH or local payment, counted from the one
     * before: 1 hour, 6 hours, 1 day, 2 days, 4 days and 7 days after the start.
     */
    const DELAYED_PAYMENT_CHECK_DELAYS_SECONDS = [3600, 18000, 64800, 86400, 172800, 259200];

    /**
     * Seconds to wait before each refund check, counted from the one before: 1 hour, 6 hours,
     * 24 hours, 3 days and 7 days after the refund.
     */
    const REFUND_CHECK_DELAYS_SECONDS = [3600, 18000, 64800, 172800, 345600];

    const PAYMENT_CHECK_QUEUE = 'braintree-payment-checks';
    const REFUND_CHECK_QUEUE = 'braintree-refund-checks';

    /**
     * The exception code for a payment error. Core reads it as an HTTP status, so 0 keeps the default.
     */
    const DEFAULT_EXCEPTION_CODE = 0;

    const OUTCOME_PAID = 'paid';
    const OUTCOME_ALREADY_PAID = 'already_paid';
    const OUTCOME_PENDING = 'pending';
    const OUTCOME_HELD = 'held';
    const OUTCOME_HELD_CAPTURED = 'held_captured';
    const OUTCOME_ORDER_CANCELLED = 'order_cancelled';
    const OUTCOME_NOT_CONFIRMED = 'not_confirmed';
    const OUTCOME_UNKNOWN = 'unknown';
    const OUTCOME_FAILED = 'failed';

    /**
     * Outcomes that send the customer to the success page: the money moved, or it may have moved.
     */
    const SUCCESS_PAGE_OUTCOMES = [self::OUTCOME_PAID, self::OUTCOME_ALREADY_PAID, self::OUTCOME_PENDING, self::OUTCOME_HELD_CAPTURED, self::OUTCOME_UNKNOWN];

    /**
     * Outcomes after which a payment check has nothing more to do.
     */
    const FINAL_OUTCOMES = [self::OUTCOME_PAID, self::OUTCOME_ALREADY_PAID, self::OUTCOME_HELD, self::OUTCOME_HELD_CAPTURED, self::OUTCOME_ORDER_CANCELLED, self::OUTCOME_FAILED];
}
