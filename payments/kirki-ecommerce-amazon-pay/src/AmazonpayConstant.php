<?php

namespace Kirki\Ecommerce\Payments;

defined('ABSPATH') || exit;

/**
 * Constants for the Amazon Pay API, version 2.
 */
class AmazonpayConstant
{
    const REGION_US = 'us';
    const REGION_UK = 'uk';
    const REGION_EU = 'eu';
    const REGION_JP = 'jp';
    const DEFAULT_REGION = self::REGION_US;

    /**
     * The API host, API region, ledger currency, script, and checkout languages of each region.
     * The first language is the default.
     */
    const REGIONS = [
        self::REGION_US => [
            'host' => 'pay-api.amazon.com',
            'api_region' => 'na',
            'ledger_currency' => 'USD',
            'script' => 'https://static-na.payments-amazon.com/checkout.js',
            'languages' => ['en_US'],
        ],
        self::REGION_UK => [
            'host' => 'pay-api.amazon.eu',
            'api_region' => 'eu',
            'ledger_currency' => 'GBP',
            'script' => 'https://static-eu.payments-amazon.com/checkout.js',
            'languages' => ['en_GB', 'de_DE', 'fr_FR', 'it_IT', 'es_ES'],
        ],
        self::REGION_EU => [
            'host' => 'pay-api.amazon.eu',
            'api_region' => 'eu',
            'ledger_currency' => 'EUR',
            'script' => 'https://static-eu.payments-amazon.com/checkout.js',
            'languages' => ['en_GB', 'de_DE', 'fr_FR', 'it_IT', 'es_ES'],
        ],
        self::REGION_JP => [
            'host' => 'pay-api.amazon.jp',
            'api_region' => 'jp',
            'ledger_currency' => 'JPY',
            'script' => 'https://static-fe.payments-amazon.com/checkout.js',
            'languages' => ['ja_JP'],
        ],
    ];

    /**
     * Regions that can charge in a currency other than the ledger currency.
     */
    const MULTI_CURRENCY_REGIONS = [self::REGION_UK, self::REGION_EU];
    const MULTI_CURRENCIES = ['AUD', 'GBP', 'DKK', 'EUR', 'HKD', 'JPY', 'NZD', 'NOK', 'ZAR', 'SEK', 'CHF', 'USD'];

    const API_VERSION = 'v2';
    const ENVIRONMENT_SANDBOX = 'sandbox';
    const ENVIRONMENT_LIVE = 'live';
    const KEY_PREFIX_SANDBOX = 'SANDBOX-';
    const KEY_PREFIX_LIVE = 'LIVE-';

    const CHECKOUT_SESSIONS_PATH = '/checkoutSessions/';
    const COMPLETE_PATH = '/complete';
    const CHARGES_PATH = '/charges/';
    const REFUNDS_PATH = '/refunds';

    const ALGORITHM = 'AMZN-PAY-RSASSA-PSS-V2';
    const HASH_ALGORITHM = 'sha256';
    const HASH_LENGTH = 32;
    const SALT_LENGTH = 32;
    const PEM_LINE_LENGTH = 64;
    const DATE_FORMAT = 'Ymd\THis\Z';
    const CONTENT_TYPE = 'application/json';

    const HEADER_ACCEPT = 'accept';
    const HEADER_CONTENT_TYPE = 'content-type';
    const HEADER_DATE = 'x-amz-pay-date';
    const HEADER_HOST = 'x-amz-pay-host';
    const HEADER_REGION = 'x-amz-pay-region';
    const HEADER_IDEMPOTENCY_KEY = 'x-amz-pay-idempotency-key';
    const HEADER_AUTHORIZATION = 'authorization';

    const TIMEOUT_SECONDS = 30;

    /**
     * HTTP statuses that give no clear result. Every 5xx status also gives no clear result.
     */
    const UNKNOWN_RESULT_STATUSES = [408, 429];
    const FIRST_SERVER_ERROR_STATUS = 500;

    const RETURN_ARGUMENT = 'amazon_pay_return';
    const RETURN_RESULT = 'result';
    const RETURN_CANCEL = 'cancel';
    const ORDER_ARGUMENT = 'order';
    const SESSION_ID_ARGUMENT = 'amazonCheckoutSessionId';
    const SESSION_ID_PATTERN = '/^[A-Za-z0-9-]{1,100}$/';

    const CHECKOUT_MODE = 'ProcessOrder';
    const PAYMENT_INTENT = 'AuthorizeWithCapture';
    const PRODUCT_TYPE = 'PayOnly';
    const PLACEMENT = 'Checkout';
    const BUTTON_COLOR = 'Gold';
    const SCOPES = ['name', 'email'];

    const SESSION_OPEN = 'Open';
    const SESSION_COMPLETED = 'Completed';
    const SESSION_CANCELED = 'Canceled';

    /**
     * Cancel reasons of a checkout session that mean the payment failed. Other reasons, such
     * as BuyerCanceled and Expired, leave the order as it is.
     */
    const SESSION_FAILED_REASONS = ['Declined', 'AmazonCanceled'];

    const CHARGE_CAPTURED = 'Captured';
    const CHARGE_PENDING_STATES = ['AuthorizationInitiated', 'Authorized', 'CaptureInitiated'];
    const CHARGE_FAILED_STATES = ['Declined', 'Canceled'];
    const REASON_ATYPICAL_AUTHORIZATION = 'StopShipmentAtypicalAuth';

    const REASON_AMOUNT_MISMATCH = 'AmountMismatch';

    /**
     * Complete Checkout Session errors after which the session state decides the outcome.
     */
    const SESSION_REREAD_REASONS = [
        'CheckoutSessionCanceled',
        'InvalidCheckoutSessionStatus',
        'HardDeclined',
        'AmazonRejected',
        'PaymentMethodNotAllowed',
        'MFANotCompleted',
        'TransactionTimedOut',
    ];

    const REFUND_INITIATED = 'RefundInitiated';
    const REFUND_REFUNDED = 'Refunded';
    const REFUND_DECLINED = 'Declined';

    const NOTIFICATION = 'Notification';
    const SUBSCRIPTION_CONFIRMATION = 'SubscriptionConfirmation';
    const UNSUBSCRIBE_CONFIRMATION = 'UnsubscribeConfirmation';
    const OBJECT_REFUND = 'REFUND';
    const OBJECT_CHARGEBACK = 'CHARGEBACK';

    /**
     * The fields of an AWS SNS message that its signature covers, in order. Subject is signed
     * only when the message has it.
     */
    const SNS_NOTIFICATION_FIELDS = ['Message', 'MessageId', 'Subject', 'Timestamp', 'TopicArn', 'Type'];
    const SNS_SUBSCRIPTION_FIELDS = ['Message', 'MessageId', 'SubscribeURL', 'Timestamp', 'Token', 'TopicArn', 'Type'];
    const SNS_OPTIONAL_FIELDS = ['Subject'];
    const SNS_CERT_HOST_PATTERN = '/^sns\.[a-z0-9-]+\.amazonaws\.com$/';
    const SNS_CERT_CACHE_SECONDS = DAY_IN_SECONDS;
    const SNS_SIGNATURE_ALGORITHMS = [
        '1' => OPENSSL_ALGO_SHA1,
        '2' => OPENSSL_ALGO_SHA256,
    ];

    const MAX_STORE_NAME_LENGTH = 50;
    const IDEMPOTENCY_KEY_LENGTH = 32;
    const ATTEMPT_TOKEN_BYTES = 16;

    /**
     * The PHP default for the code argument of an exception. The plugin does not read this
     * code.
     */
    const DEFAULT_EXCEPTION_CODE = 0;

    const OUTCOME_PAID = 'paid';
    const OUTCOME_ALREADY_PAID = 'already_paid';
    const OUTCOME_HELD = 'held';
    const OUTCOME_HELD_CAPTURED = 'held_captured';
    const OUTCOME_ORDER_CANCELLED = 'order_cancelled';
    const OUTCOME_CANCELLED = 'cancelled';
    const OUTCOME_NOT_CONFIRMED = 'not_confirmed';
    const OUTCOME_UNKNOWN = 'unknown';
    const OUTCOME_FAILED = 'failed';

    /**
     * Outcomes that send the customer to the checkout success page. An unknown result goes there
     * too, because the money may have moved and the failed page offers another payment.
     */
    const SUCCESS_PAGE_OUTCOMES = [self::OUTCOME_PAID, self::OUTCOME_ALREADY_PAID, self::OUTCOME_HELD_CAPTURED, self::OUTCOME_UNKNOWN];

    /**
     * The delay before each scheduled payment check: 5 minutes, 15 minutes, 1 hour, 6 hours,
     * and 24 hours after the first unclear result.
     */
    const PAYMENT_CHECK_DELAYS_SECONDS = [300, 600, 2700, 18000, 64800];

    /**
     * The delay before each refund check: 1 hour, 6 hours, 24 hours, 72 hours, and 168 hours
     * after the refund starts.
     */
    const REFUND_CHECK_DELAYS_SECONDS = [3600, 18000, 64800, 172800, 345600];
}
