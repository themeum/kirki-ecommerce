<?php

namespace Kirki\Ecommerce\Payments;

defined('ABSPATH') || exit;

/**
 * Constants for the Revolut Merchant API integration with the Hosted Checkout Page.
 */
class RevolutConstant
{
    /** The add-on version, sent in the User-Agent header. Keep it equal to the plugin header. */
    const VERSION = '1.0.0';

    // API.

    const LIVE_BASE_URL = 'https://merchant.revolut.com';
    const SANDBOX_BASE_URL = 'https://sandbox-merchant.revolut.com';

    /** The pinned Merchant API version, so a Revolut change cannot alter the response shapes. */
    const API_VERSION = '2026-10-06';

    const ORDERS_PATH = '/api/orders';
    const REFUND_PATH_SUFFIX = '/refund';
    const WEBHOOKS_PATH = '/api/webhooks';

    const HEADER_AUTHORIZATION = 'Authorization';
    const HEADER_API_VERSION = 'Revolut-Api-Version';
    const HEADER_USER_AGENT = 'User-Agent';
    const HEADER_IDEMPOTENCY_KEY = 'Idempotency-Key';
    const USER_AGENT = 'Kirki eCommerce Revolut/' . self::VERSION;
    const CONTENT_TYPE = 'application/json';

    const TIMEOUT_SECONDS = 30;

    /**
     * HTTP statuses whose answer is final. Any other status, a 5xx, or a body that is not JSON has
     * no clear result.
     */
    const REJECTED_STATUSES = [400, 401, 403, 404, 409, 422];
    const AUTH_ERROR_STATUSES = [401, 403];
    const NO_CONTENT_STATUS = 204;

    // Customer return.

    const RETURN_ARGUMENT = 'revolut_return';
    const REFERENCE_ARGUMENT = 'reference';

    // References.

    const RANDOM_REFERENCE_BYTES = 6;
    const REFERENCE_PATTERN = '/^(\d+)-[a-f0-9]{12}$/';
    const REFUND_REFERENCE_INFIX = '-r-';
    const REFUND_HASH_LENGTH = 24;
    const UUID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    // Webhooks.

    const EVENT_ORDER_COMPLETED = 'ORDER_COMPLETED';
    const EVENT_ORDER_CANCELLED = 'ORDER_CANCELLED';
    const EVENT_ORDER_FAILED = 'ORDER_FAILED';
    const WEBHOOK_EVENTS = [self::EVENT_ORDER_COMPLETED, self::EVENT_ORDER_CANCELLED, self::EVENT_ORDER_FAILED];

    const SIGNATURE_HEADER = 'HTTP_REVOLUT_SIGNATURE';
    const TIMESTAMP_HEADER = 'HTTP_REVOLUT_REQUEST_TIMESTAMP';
    const SIGNATURE_VERSION = 'v1';
    const SIGNATURE_ALGORITHM = 'sha256';

    /** Settings that the provider stores itself. The admin form never sends them. */
    const WEBHOOK_SETTING_KEYS = ['webhook_id', 'webhook_signing_secret', 'webhook_fingerprint'];

    // Orders and payments.

    const ORDER_TYPE_PAYMENT = 'payment';

    const STATE_PENDING = 'pending';
    const STATE_PROCESSING = 'processing';
    const STATE_AUTHORISED = 'authorised';
    const STATE_COMPLETED = 'completed';
    const STATE_CANCELLED = 'cancelled';
    const STATE_FAILED = 'failed';
    const OPEN_STATES = [self::STATE_PENDING, self::STATE_PROCESSING, self::STATE_AUTHORISED];
    const FAILED_STATES = [self::STATE_FAILED, self::STATE_CANCELLED];

    const PAYMENT_PAID_STATES = ['completed', 'captured'];
    const PAYMENT_DECLINED_STATES = ['declined', 'failed', 'cancelled'];

    /** An unpaid Revolut order fails after 12 hours, before the last payment check at 24 hours. */
    const EXPIRE_PENDING_AFTER = 'PT12H';

    /** The currencies of Revolut's own WooCommerce plugin. The Help Center list is not machine-readable. */
    const SUPPORTED_CURRENCIES = [
        'AED', 'AUD', 'BGN', 'CAD', 'CHF', 'CZK', 'DKK', 'EUR', 'GBP', 'HKD', 'HUF', 'ILS', 'ISK', 'JPY',
        'MXN', 'NOK', 'NZD', 'PLN', 'QAR', 'RON', 'SAR', 'SEK', 'SGD', 'THB', 'TRY', 'USD', 'ZAR',
    ];

    // Field limits.

    const MAX_NAME_LENGTH = 250;
    const MAX_ADDRESS_LENGTH = 100;
    const PHONE_PATTERN = '/^\+[1-9]\d{6,14}$/';

    const LINE_TYPE_PHYSICAL = 'physical';
    const LINE_TYPE_SERVICE = 'service';

    /**
     * The PHP default for the code argument of an exception. The plugin does not read this code.
     */
    const DEFAULT_EXCEPTION_CODE = 0;

    // Outcomes.

    const OUTCOME_PAID = 'paid';
    const OUTCOME_ALREADY_PAID = 'already_paid';
    const OUTCOME_HELD_CAPTURED = 'held_captured';
    const OUTCOME_ORDER_CANCELLED = 'order_cancelled';
    const OUTCOME_PENDING = 'pending';
    const OUTCOME_NOT_CONFIRMED = 'not_confirmed';
    const OUTCOME_UNKNOWN = 'unknown';
    const OUTCOME_FAILED = 'failed';

    /** Outcomes after which a payment check has nothing more to wait for. */
    const FINAL_OUTCOMES = [
        self::OUTCOME_PAID,
        self::OUTCOME_ALREADY_PAID,
        self::OUTCOME_HELD_CAPTURED,
        self::OUTCOME_ORDER_CANCELLED,
        self::OUTCOME_NOT_CONFIRMED,
        self::OUTCOME_FAILED,
    ];

    /**
     * Outcomes that send the customer to the success page. The money may have moved, and the
     * failed page offers a second payment.
     */
    const SUCCESS_PAGE_OUTCOMES = [
        self::OUTCOME_PAID,
        self::OUTCOME_ALREADY_PAID,
        self::OUTCOME_HELD_CAPTURED,
        self::OUTCOME_PENDING,
        self::OUTCOME_UNKNOWN,
    ];

    // Scheduled checks.

    /** 5 minutes, 15 minutes, 1 hour, 6 hours and 24 hours after the payment starts. */
    const PAYMENT_CHECK_DELAYS_SECONDS = [300, 600, 2700, 18000, 64800];

    /** 1 minute, then 1 hour, 6 hours, 24 hours, 72 hours and 168 hours. Refunds take up to 2 days. */
    const REFUND_CHECK_DELAYS_SECONDS = [60, 3600, 18000, 64800, 172800, 345600];

    const PAYMENT_CHECK_QUEUE = 'revolut-payment-checks';
    const REFUND_CHECK_QUEUE = 'revolut-refund-checks';
}
