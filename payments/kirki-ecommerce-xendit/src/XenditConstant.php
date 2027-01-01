<?php

namespace Kirki\Ecommerce\Payments;

defined('ABSPATH') || exit;

/**
 * Constants for the Xendit Payment Sessions integration with the hosted payment page.
 */
class XenditConstant
{
    /** The add-on version, sent in the User-Agent header. Keep it equal to the plugin header. */
    const VERSION = '1.0.0';

    // API.

    const BASE_URL = 'https://api.xendit.co';
    const SESSIONS_PATH = '/sessions';
    const REFUNDS_PATH = '/v3/refunds';

    /** The pinned version of the refund API, so a Xendit change cannot alter the response shapes. */
    const REFUND_API_VERSION = '2024-11-11';

    const HEADER_AUTHORIZATION = 'Authorization';
    const HEADER_USER_AGENT = 'User-Agent';
    const HEADER_API_VERSION = 'api-version';
    const USER_AGENT = 'Kirki eCommerce Xendit/' . self::VERSION;
    const CONTENT_TYPE = 'application/json';

    const TIMEOUT_SECONDS = 30;

    /**
     * HTTP statuses whose answer is final. Any other status, a 5xx, or a body that is not JSON has
     * no clear result.
     */
    const REJECTED_STATUSES = [400, 401, 403, 404, 409, 422];
    const AUTH_ERROR_STATUSES = [401, 403];

    // Account country and its one currency.

    const COUNTRY_CURRENCIES = [
        'ID' => 'IDR',
        'PH' => 'PHP',
        'VN' => 'VND',
        'TH' => 'THB',
        'SG' => 'SGD',
        'MY' => 'MYR',
    ];

    // Session request.

    const SESSION_TYPE_PAY = 'PAY';
    const SESSION_MODE_PAYMENT_LINK = 'PAYMENT_LINK';
    const CAPTURE_AUTOMATIC = 'AUTOMATIC';
    const CUSTOMER_TYPE_INDIVIDUAL = 'INDIVIDUAL';
    const CUSTOMER_REFERENCE_PREFIX = 'kirki-';

    /** An unpaid session expires after 24 hours: bank transfer and counter channels need more than the default 30 minutes. */
    const EXPIRES_AFTER_SECONDS = 86400;

    // Customer return.

    const RETURN_ARGUMENT = 'xendit_return';
    const RETURN_SUCCESS = 'success';
    const RETURN_CANCEL = 'cancel';
    const REFERENCE_ARGUMENT = 'reference';

    // References.

    const RANDOM_REFERENCE_BYTES = 6;
    const REFERENCE_PATTERN = '/^(\d+)-[a-f0-9]{12}$/';
    const REFUND_REFERENCE_INFIX = '-r-';
    const REFUND_HASH_LENGTH = 24;
    const REFUND_REFERENCE_PATTERN = '/^(\d+)-r-[a-f0-9]{24}$/';
    const PAYMENT_ID_PATTERN = '/^py-[A-Za-z0-9-]+$/';
    const REFUND_ID_PATTERN = '/^[A-Za-z0-9_-]{1,100}$/';

    // Webhooks.

    const EVENT_SESSION_COMPLETED = 'payment_session.completed';
    const EVENT_SESSION_EXPIRED = 'payment_session.expired';
    const EVENT_REFUND_SUCCEEDED = 'refund.succeeded';
    const EVENT_REFUND_FAILED = 'refund.failed';
    const SESSION_EVENTS = [self::EVENT_SESSION_COMPLETED, self::EVENT_SESSION_EXPIRED];
    const REFUND_EVENTS = [self::EVENT_REFUND_SUCCEEDED, self::EVENT_REFUND_FAILED];

    // Sessions and refunds.

    const STATUS_ACTIVE = 'ACTIVE';
    const STATUS_COMPLETED = 'COMPLETED';
    const STATUS_EXPIRED = 'EXPIRED';

    const REFUND_STATUS_PENDING = 'PENDING';
    const REFUND_STATUS_SUCCEEDED = 'SUCCEEDED';
    const REFUND_STATUS_FAILED = 'FAILED';
    const REFUND_REASON = 'REQUESTED_BY_CUSTOMER';

    // Field limits.

    const MAX_REFERENCE_LENGTH = 64;
    const MAX_EMAIL_LENGTH = 50;
    const MAX_DESCRIPTION_LENGTH = 1000;
    const MAX_NAME_LENGTH = 255;
    const PHONE_PATTERN = '/^\+[1-9]\d{6,14}$/';

    /** Fields of the session that are safe to keep on the order. No payer data. */
    const STORED_PAYMENT_FIELDS = ['status', 'payment_id', 'payment_request_id', 'paid_amount', 'paid_currency'];

    /**
     * The PHP default for the code argument of an exception. The plugin does not read this code.
     */
    const DEFAULT_EXCEPTION_CODE = 0;

    // Outcomes.

    const OUTCOME_PAID = 'paid';
    const OUTCOME_ALREADY_PAID = 'already_paid';
    const OUTCOME_HELD = 'held';
    const OUTCOME_ORDER_CANCELLED = 'order_cancelled';
    const OUTCOME_PENDING = 'pending';
    const OUTCOME_NOT_CONFIRMED = 'not_confirmed';
    const OUTCOME_UNKNOWN = 'unknown';
    const OUTCOME_FAILED = 'failed';

    /**
     * Outcomes that send the customer to the success page. The money may have moved, and the
     * failed page offers a second payment. A pending session also goes there after a success
     * return, and the provider sends it to the failed page after a cancel return.
     */
    const SUCCESS_PAGE_OUTCOMES = [
        self::OUTCOME_PAID,
        self::OUTCOME_ALREADY_PAID,
        self::OUTCOME_HELD,
        self::OUTCOME_UNKNOWN,
    ];
}
