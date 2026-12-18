<?php

namespace Kirki\Ecommerce\Payments;

defined('ABSPATH') || exit;

/**
 * Constants for the PayHere Checkout API integration (hosted payment page), the Retrieval API and the Refund API.
 */
class PayhereConstant
{
    /** The add-on version, sent in the User-Agent header. Keep it equal to the plugin header. */
    const VERSION = '1.0.0';

    // Hosts and paths. The live checkout host must have "www", or PayHere shows error PH-0022.

    const LIVE_BASE_URL = 'https://www.payhere.lk';
    const SANDBOX_BASE_URL = 'https://sandbox.payhere.lk';

    const CHECKOUT_PATH = '/pay/checkout';
    const TOKEN_PATH = '/merchant/v1/oauth/token';
    const SEARCH_PATH = '/merchant/v1/payment/search';
    const REFUND_PATH = '/merchant/v1/payment/refund';

    const HEADER_AUTHORIZATION = 'Authorization';
    const HEADER_USER_AGENT = 'User-Agent';
    const USER_AGENT = 'Kirki eCommerce PayHere/' . self::VERSION;
    const CONTENT_TYPE_JSON = 'application/json';

    const TIMEOUT_SECONDS = 30;

    /** The PHP default for the code argument of an exception. The plugin does not read this code. */
    const DEFAULT_EXCEPTION_CODE = 0;

    // API answers.

    /** PayHere answers HTTP 401 for a domain or a server IP that the API key does not allow. */
    const ACCESS_DENIED_STATUS = 401;

    /** The `status` of a Merchant API answer. */
    const API_STATUS_SUCCESS = 1;
    const API_STATUS_PENDING = 0;
    const API_STATUS_NO_PAYMENTS = -1;

    /** A payment search with one of these statuses has no successful payment to show. */
    const SEARCH_EMPTY_STATUSES = [self::API_STATUS_PENDING, self::API_STATUS_NO_PAYMENTS];

    /** The `error` of an expired or unknown access token. */
    const ERROR_INVALID_TOKEN = 'invalid_token';

    // Currencies. PayHere publishes these five. All of them have two decimals.

    const CURRENCIES = ['LKR', 'USD', 'EUR', 'GBP', 'AUD'];

    // Browser return. PayHere sends no payment state on it, so the store adds its own marker and the order UUID.

    const RETURN_ARGUMENT = 'payhere_return';
    const ORDER_ARGUMENT = 'payhere_order';
    const RETURN_SUCCESS = 'success';
    const RETURN_CANCEL = 'cancel';

    // Attempt ID: "<order id>-<12 hex>", sent as the PayHere order_id and echoed in the notification.

    const ATTEMPT_PATTERN = '/^(\d+)-([a-f0-9]{12})$/';
    const ATTEMPT_RANDOM_BYTES = 6;

    /** PayHere payment IDs are numbers. The pattern is wider so that a changed format does not lose a payment. */
    const PAYMENT_ID_PATTERN = '/^[A-Za-z0-9_-]{1,64}$/';

    // Notification status codes.

    const STATUS_SUCCESS = '2';
    const STATUS_PENDING = '0';
    const STATUS_CANCELED = '-1';
    const STATUS_FAILED = '-2';
    const STATUS_CHARGEDBACK = '-3';

    // Payment statuses of the Retrieval API.

    const PAYMENT_RECEIVED = 'RECEIVED';
    const PAYMENT_REFUND_REQUESTED = 'REFUND REQUESTED';
    const PAYMENT_REFUND_PROCESSING = 'REFUND PROCESSING';
    const PAYMENT_REFUNDED = 'REFUNDED';
    const PAYMENT_CHARGEBACKED = 'CHARGEBACKED';

    /** A payment in one of these statuses means that PayHere took a refund request. */
    const REFUND_TAKEN_STATUSES = [
        self::PAYMENT_REFUND_REQUESTED,
        self::PAYMENT_REFUND_PROCESSING,
        self::PAYMENT_REFUNDED,
    ];

    // Checkout form. PayHere refuses a payment whose values hold emojis or script content.

    /** Characters outside the Basic Multilingual Plane (emojis), symbols and dingbats, and the joiners of emoji sequences. */
    const UNSUPPORTED_CHARACTERS_PATTERN = '/[\x{10000}-\x{10FFFF}\x{2600}-\x{27BF}\x{200D}\x{FE0F}]/u';

    // Refunds.

    /** The notification `method` values of the payment methods that PayHere cannot refund (only cards can be refunded). */
    const NON_CARD_METHODS = ['EZCASH', 'MCASH', 'GENIE', 'VISHWA', 'FRIMI'];

    const MAX_REFUND_DESCRIPTION_LENGTH = 100;

    /** Seconds to wait before each refund check: 1 minute, 1 hour, 6 hours, 1 day, 3 days, 7 days. */
    const REFUND_CHECK_DELAYS_SECONDS = [60, 3600, 21600, 86400, 259200, 604800];

    // Outcomes.

    const OUTCOME_PAID = 'paid';
    const OUTCOME_ALREADY_PAID = 'already_paid';
    const OUTCOME_HELD = 'held';
    const OUTCOME_ORDER_CANCELLED = 'order_cancelled';
    const OUTCOME_FAILED = 'failed';
    const OUTCOME_IGNORED = 'ignored';

    /** The notification fields that the order keeps as payment metadata. */
    const STORED_PAYMENT_FIELDS = ['payment_id', 'payhere_amount', 'payhere_currency', 'status_code', 'method'];

    /**
     * Run by the browser before the payment form is posted. The store serves its checkout page with
     * "Referrer-Policy: no-referrer", and PayHere refuses a payment without a Referer header. The origin
     * is enough for PayHere to check the domain, and it leaves out the checkout path. The text is the same
     * for every order, so it holds no order value.
     */
    const REFERRER_SCRIPT = "(() => {'use strict'; const meta = document.createElement('meta'); meta.name = 'referrer'; meta.content = 'origin'; document.head.appendChild(meta);})();";
}
