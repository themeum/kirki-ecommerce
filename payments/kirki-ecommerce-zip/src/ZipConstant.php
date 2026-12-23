<?php

namespace Kirki\Ecommerce\Payments;

defined('ABSPATH') || exit;

/**
 * Constants for the Zip integration.
 *
 * Every value was read from the Zip sandbox, or from the Zip docs where the note says so.
 */
class ZipConstant
{
    /** The provider id and settings key. */
    const PROVIDER_ID = 'zip';

    const LIVE_BASE_URL = 'https://merchant-api.com/merchant';
    const SANDBOX_BASE_URL = 'https://sand.merchant-api.com/merchant';

    const CHECKOUTS_PATH = '/checkouts';
    const CHARGES_PATH = '/charges';
    const REFUNDS_PATH = '/refunds';

    const API_VERSION = '2021-08-25';
    const CONTENT_TYPE = 'application/json';
    const HEADER_AUTHORIZATION = 'Authorization';
    const HEADER_VERSION = 'Zip-Version';
    const HEADER_IDEMPOTENCY_KEY = 'Idempotency-Key';
    const HEADER_USER_AGENT = 'User-Agent';
    const USER_AGENT = 'Kirki Zip/1.0.0';

    const TIMEOUT_SECONDS = 30;

    /**
     * HTTP statuses whose answer is final. Any other status, or a body that is not JSON, has no
     * clear result. A 5xx on a checkout create is handled apart (see ZipMerchantClient).
     */
    const REJECTED_STATUSES = [400, 401, 402, 403, 404];
    /** Statuses whose message adds a hint about the API key. Zip answers 403 for a wrong key. */
    const KEY_HINT_STATUSES = [401, 403];

    /**
     * The currencies that Zip's API accepts (its own validation message lists AED, AUD, BHD, CAD,
     * CZK, GBP, KWD, MXN, NZD, OMR, PHP, PLN, SAR, USD and ZAR) and that have two decimals. Zip
     * rounds every amount to two decimals ("50.005" became "50.01"), so BHD, KWD and OMR, which
     * have three, are left out: the customer would pay another total than the order.
     */
    const CURRENCIES = ['AED', 'AUD', 'CAD', 'CZK', 'GBP', 'MXN', 'NZD', 'PHP', 'PLN', 'SAR', 'USD', 'ZAR'];

    /** The two Zip API families. The merchant picks one in the settings. */
    const API_MERCHANT = 'merchant';
    const API_US = 'us';

    /** The US gateway takes USD only (its docs show USD and the US territory). */
    const US_CURRENCIES = ['USD'];

    /** The Zip US gateway (docs.us.zip.co). Not verified against a sandbox account yet. */
    const US_LIVE_BASE_URL = 'https://gateway.us.zip.co';
    const US_SANDBOX_BASE_URL = 'https://gateway.sand.us.zip.co';
    const US_AUTHORIZE_PATH = '/orders/authorize';
    const US_ORDERS_PATH = '/orders/';
    const US_STATUS_SUFFIX = '/status';
    const US_REFUND_SUFFIX = '/refund?sync=true';
    const US_HEADER_SIGNATURE = 'X-QP-Signature';
    const US_HEADER_TERRITORY = 'QP-Territory';
    const US_TERRITORY = 'US';
    const US_SIGNATURE_ALGORITHM = 'sha256';

    /** HTTP statuses of the US gateway whose answer is final. */
    const US_REJECTED_STATUSES = [400, 401, 403, 404, 422];

    /** The server header names that PHP gives for the US signature and the raw query. */
    const US_SIGNATURE_SERVER_KEY = 'HTTP_X_QP_SIGNATURE';
    const QUERY_STRING_SERVER_KEY = 'QUERY_STRING';

    /** The `orderStatus` values of the US gateway, in lower case. */
    const US_STATUS_CREATED = 'created';
    const US_STATUS_CONFIRMED = 'confirmed';
    const US_STATUS_DECLINED = 'declined';
    const US_STATUS_ABANDONED = 'abandoned';

    /** A callback for one of these operations is not an authorization, so it changes nothing. */
    const US_IGNORED_OPERATION_PATTERN = '/refund|void|capture/i';

    /** The Zip checkout states. */
    const CHECKOUT_CREATED = 'created';
    const CHECKOUT_APPROVED = 'approved';
    const CHECKOUT_AUTHORISED = 'authorised';
    const CHECKOUT_COMPLETED = 'completed';
    const CHECKOUT_EXPIRED = 'expired';

    /** The Zip charge states. */
    const CHARGE_CAPTURED = 'captured';
    const CHARGE_APPROVED = 'approved';
    const CHARGE_AUTHORISED = 'authorised';

    /** The `result` argument of a browser return that means the customer did not get approved. */
    const RETURN_RESULT_DECLINED = 'declined';
    const RETURN_RESULT_CANCELLED = 'cancelled';
    const RETURN_NEGATIVE_RESULTS = [self::RETURN_RESULT_DECLINED, self::RETURN_RESULT_CANCELLED];

    /** Limits that Zip enforces on a checkout create. */
    const MAX_NAME_LENGTH = 50;
    const MAX_ADDRESS_LINE_LENGTH = 200;
    const MAX_CITY_LENGTH = 50;
    const MAX_STATE_LENGTH = 50;
    const MAX_POSTAL_CODE_LENGTH = 15;
    const MAX_ITEM_NAME_LENGTH = 500;
    const MAX_REFUND_REASON_LENGTH = 255;

    const CHECKOUT_LIFETIME_HOURS = 24;
    const ITEM_TYPE = 'sku';
    const DEFAULT_REFUND_REASON = 'Refund by merchant';

    /** The query arguments of the cancel address that the store builds. */
    const RETURN_ARGUMENT = 'zip_return';
    const RETURN_CANCEL = 'cancel';
    const ATTEMPT_ARGUMENT = 'zip_attempt';

    const RANDOM_REFERENCE_BYTES = 6;
    const REFERENCE_PATTERN = '/^(\d+)-[a-f0-9]{12}$/';
    const IDEMPOTENCY_PREFIX = 'kirki-zip-';
    const IDEMPOTENCY_HASH_LENGTH = 32;

    /** The provisional transaction id of an order that waits for the customer on the Zip page. */
    const CHECKOUT_ID_PREFIX = 'zip:';

    /** Zip puts a region prefix before a checkout id ("au-co_..."). The return may leave it out. */
    const REGION_PREFIX_PATTERN = '/^[a-z]{2}-/i';
    const CHECKOUT_ID_PATTERN = '/^(?:[a-z]{2}-)?co_[A-Za-z0-9]{10,64}$/';

    /**
     * The payment fields to store on the order. No shopper data is among them.
     */
    const STORED_PAYMENT_FIELDS = ['checkout_id', 'charge_id', 'order_id', 'state', 'receipt_number'];

    /**
     * The PHP default for the code argument of an exception. The plugin does not read this code.
     */
    const DEFAULT_EXCEPTION_CODE = 0;

    const OUTCOME_PAID = 'paid';
    const OUTCOME_ALREADY_PAID = 'already_paid';
    const OUTCOME_HELD_CAPTURED = 'held_captured';
    const OUTCOME_HELD = 'held';
    const OUTCOME_ORDER_CANCELLED = 'order_cancelled';
    const OUTCOME_PENDING = 'pending';
    const OUTCOME_NOT_CONFIRMED = 'not_confirmed';
    const OUTCOME_UNKNOWN = 'unknown';
    const OUTCOME_FAILED = 'failed';
    const SETTLED_OUTCOMES = [self::OUTCOME_PAID, self::OUTCOME_ALREADY_PAID];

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

    /**
     * The delay before each scheduled payment check: 5 minutes, 15 minutes, 1 hour, 6 hours and
     * 24 hours after the payment starts. Zip sends no notification, so these checks recover a
     * return that never arrived. The checkout lives for CHECKOUT_LIFETIME_HOURS.
     */
    const PAYMENT_CHECK_DELAYS_SECONDS = [300, 600, 2700, 18000, 64800];

    /** The refund finish runs once, one minute after Zip accepted the refund. */
    const REFUND_FINISH_DELAY_SECONDS = 60;
    const REFUND_LOCK_SECONDS = 30;
}
