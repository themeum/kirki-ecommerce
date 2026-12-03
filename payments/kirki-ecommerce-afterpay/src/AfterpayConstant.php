<?php

namespace Kirki\Ecommerce\Payments;

defined('ABSPATH') || exit;

/**
 * Constants for the Afterpay Online API, version 2. Clearpay is the same API in the United Kingdom.
 */
class AfterpayConstant
{
    /**
     * The add-on version, sent in the User-Agent header. Keep it equal to the plugin header.
     */
    const PLUGIN_VERSION = '1.0.0';
    const PLUGIN_NAME = 'KirkiAfterpay';
    const PLATFORM_NAME = 'Kirki eCommerce';

    const SANDBOX_BASE_URL = 'https://global-api-sandbox.afterpay.com';
    const LIVE_BASE_URL = 'https://global-api.afterpay.com';

    const CONFIGURATION_PATH = '/v2/configuration';
    const CHECKOUTS_PATH = '/v2/checkouts';
    const CAPTURE_PATH = '/v2/payments/capture';
    const PAYMENTS_PATH = '/v2/payments/';
    const PAYMENT_BY_TOKEN_PREFIX = 'token:';
    const REFUND_PATH = '/refund';

    const REGION_AU = 'AU';
    const REGION_NZ = 'NZ';
    const REGION_CA = 'CA';
    const REGION_GB = 'GB';
    const REGION_US = 'US';

    const BRAND_AFTERPAY = 'Afterpay';
    const BRAND_CLEARPAY = 'Clearpay';
    const BRAND_CASH_APP_AFTERPAY = 'Cash App Afterpay';
    const TITLE_ANY_REGION = 'Afterpay / Clearpay';

    /**
     * The currency and the brand name of each region.
     */
    const REGIONS = [
        self::REGION_AU => ['currency' => 'AUD', 'brand' => self::BRAND_AFTERPAY],
        self::REGION_NZ => ['currency' => 'NZD', 'brand' => self::BRAND_AFTERPAY],
        self::REGION_CA => ['currency' => 'CAD', 'brand' => self::BRAND_AFTERPAY],
        self::REGION_GB => ['currency' => 'GBP', 'brand' => self::BRAND_CLEARPAY],
        self::REGION_US => ['currency' => 'USD', 'brand' => self::BRAND_CASH_APP_AFTERPAY],
    ];

    const LOGO_FILE = 'logo.svg';
    const CLEARPAY_LOGO_FILE = 'clearpay.svg';

    const CONTENT_TYPE = 'application/json';

    const TIMEOUT_SECONDS = 30;

    /**
     * Afterpay sets a 70-second read timeout on capture and refund, so the store waits a little longer.
     */
    const LONG_TIMEOUT_SECONDS = 75;

    /**
     * HTTP statuses that give no clear result. Every 5xx status also gives no clear result.
     */
    const UNKNOWN_RESULT_STATUSES = [408, 409, 429];
    const REJECTED_STATUSES = [400, 401, 402, 404, 410, 412, 422];
    const FIRST_SERVER_ERROR_STATUS = 500;
    const STATUS_UNAUTHORIZED = 401;

    const RETURN_ARGUMENT = 'afterpay_return';
    const RETURN_CONFIRM = 'confirm';
    const RETURN_CANCEL = 'cancel';
    const ORDER_ARGUMENT = 'order';
    const TOKEN_ARGUMENT = 'orderToken';
    const TOKEN_PATTERN = '/^[A-Za-z0-9._-]{1,200}$/';

    const STATUS_APPROVED = 'APPROVED';
    const STATUS_DECLINED = 'DECLINED';

    const ERROR_INVALID_TOKEN = 'invalid_token';
    const ERROR_NOT_FOUND = 'not_found';
    const ERROR_NOT_CONFIRMED = 'invalid_order_transaction_status';

    /**
     * The capture window: Afterpay accepts a capture up to 180 minutes after the checkout token is made.
     */
    const CAPTURE_WINDOW_SECONDS = 180 * MINUTE_IN_SECONDS;

    const MAX_ITEMS = 100;
    const MAX_NAME_LENGTH = 255;
    const MAX_SKU_LENGTH = 128;
    const MAX_REFERENCE_LENGTH = 85;
    const MAX_REFUND_REFERENCE_LENGTH = 128;
    const MAX_ADDRESS_LENGTH = 128;
    const MAX_PHONE_LENGTH = 32;

    const LIMITS_CACHE_SECONDS = DAY_IN_SECONDS;
    const LIMITS_FAILURE_CACHE_SECONDS = 5 * MINUTE_IN_SECONDS;
    const LIMITS_CACHE_PREFIX = 'afterpay_limits_';

    /**
     * The fields of an Afterpay Payment that the order stores. Consumer and card data are not stored.
     */
    const STORED_PAYMENT_FIELDS = ['id', 'token', 'status', 'paymentState', 'originalAmount', 'merchantReference', 'created'];

    /**
     * The PHP default for the code argument of an exception. The plugin does not read this code.
     */
    const DEFAULT_EXCEPTION_CODE = 0;

    const OUTCOME_PAID = 'paid';
    const OUTCOME_ALREADY_PAID = 'already_paid';
    const OUTCOME_HELD_CAPTURED = 'held_captured';
    const OUTCOME_ORDER_CANCELLED = 'order_cancelled';
    const OUTCOME_CANCELLED = 'cancelled';
    const OUTCOME_NOT_CONFIRMED = 'not_confirmed';
    const OUTCOME_UNKNOWN = 'unknown';
    const OUTCOME_FAILED = 'failed';

    /**
     * Outcomes that send the customer to the checkout success page. An unknown result goes there too,
     * because the money may have moved and the failed page offers another payment.
     */
    const SUCCESS_PAGE_OUTCOMES = [self::OUTCOME_PAID, self::OUTCOME_ALREADY_PAID, self::OUTCOME_HELD_CAPTURED, self::OUTCOME_UNKNOWN];

    /**
     * The delay before each scheduled payment check: 5 minutes, 15 minutes, 1 hour, 6 hours, and
     * 24 hours after the first unclear result.
     */
    const PAYMENT_CHECK_DELAYS_SECONDS = [300, 600, 2700, 18000, 64800];
    const PAYMENT_CHECK_QUEUE = 'afterpay-payment-checks';

    /**
     * The delay before each refund check: 1 minute, 1 hour, 6 hours, and 24 hours after the refund.
     * Afterpay refunds are synchronous, so the first check normally completes the refund.
     */
    const REFUND_CHECK_DELAYS_SECONDS = [60, 3600, 18000, 64800];
    const REFUND_CHECK_QUEUE = 'afterpay-refund-checks';
}
