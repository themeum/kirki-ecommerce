<?php

namespace Kirki\Ecommerce\Payments;

defined('ABSPATH') || exit;

/**
 * Constants for the PayTabs PT2 integration with the Hosted Payment Page.
 */
class PaytabsConstant
{
    /** The add-on version, sent in the User-Agent header. Keep it equal to the plugin header. */
    const VERSION = '1.0.0';

    // API.

    /** A server key works only on the host of its own region. */
    const HOSTS = [
        'ARE' => 'https://secure.paytabs.com',
        'SAU' => 'https://secure.paytabs.sa',
        'EGY' => 'https://secure-egypt.paytabs.com',
        'OMN' => 'https://secure-oman.paytabs.com',
        'JOR' => 'https://secure-jordan.paytabs.com',
        'KWT' => 'https://secure-kuwait.paytabs.com',
        'QAT' => 'https://secure-doha.paytabs.com',
        'IRQ' => 'https://secure-iraq.paytabs.com',
        'MAR' => 'https://secure-morocco.paytabs.com',
        'GLOBAL' => 'https://secure-global.paytabs.com',
    ];

    const REQUEST_PATH = '/payment/request';
    const QUERY_PATH = '/payment/query';

    const HEADER_AUTHORIZATION = 'authorization';
    const HEADER_USER_AGENT = 'User-Agent';
    const USER_AGENT = 'Kirki eCommerce PayTabs/' . self::VERSION;
    const CONTENT_TYPE = 'application/json';

    const TIMEOUT_SECONDS = 30;

    /** Too many requests. The request was not handled, so the result is not known. */
    const RATE_LIMIT_STATUS = 429;

    /** PayTabs refuses the same cart ID, amount and currency within 2 minutes with this code. */
    const DUPLICATE_REQUEST_CODE = 4;

    // Transactions.

    const TRAN_TYPE_SALE = 'sale';
    const TRAN_TYPE_REFUND = 'refund';
    const TRAN_CLASS = 'ecom';

    const STATUS_AUTHORISED = 'A';
    const STATUS_HOLD = 'H';
    const STATUS_PENDING = 'P';
    const STATUS_VOIDED = 'V';
    const STATUS_ERROR = 'E';
    const STATUS_DECLINED = 'D';
    const STATUS_EXPIRED = 'X';
    const STATUS_CANCELLED = 'C';
    const FAILED_STATUSES = [self::STATUS_DECLINED, self::STATUS_ERROR, self::STATUS_VOIDED, self::STATUS_EXPIRED, self::STATUS_CANCELLED];
    const ACCEPTED_REFUND_STATUSES = [self::STATUS_AUTHORISED, self::STATUS_PENDING];

    // Customer return and webhook.

    const RETURN_ARGUMENT = 'paytabs_return';
    const SIGNATURE_HEADER = 'HTTP_SIGNATURE';
    const SIGNATURE_FIELD = 'signature';
    const SIGNATURE_ALGORITHM = 'sha256';

    // References.

    const RANDOM_REFERENCE_BYTES = 6;
    const REFERENCE_PATTERN = '/^(\d+)-[a-f0-9]{12}$/';
    const REFUND_REFERENCE_FORMAT = 'R%d-%d-%d';
    const REFUND_REFERENCE_PATTERN = '/^R(\d+)-\d+-\d+$/';
    const TRAN_REF_PATTERN = '/^[A-Za-z0-9]{1,64}$/';

    // Field limits.

    const MAX_DESCRIPTION_LENGTH = 128;
    const MAX_FIELD_LENGTH = 128;
    const MIN_FIELD_LENGTH = 3;
    const STATE_LENGTH = 2;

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
     * failed page offers a second payment.
     */
    const SUCCESS_PAGE_OUTCOMES = [
        self::OUTCOME_PAID,
        self::OUTCOME_ALREADY_PAID,
        self::OUTCOME_HELD,
        self::OUTCOME_PENDING,
        self::OUTCOME_UNKNOWN,
    ];
}
