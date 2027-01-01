<?php

namespace Kirki\Ecommerce\Payments;

defined('ABSPATH') || exit;

/**
 * Constants for the Flutterwave v3 integration with the hosted payment page (Flutterwave Standard).
 */
class FlutterwaveConstant
{
    /** The add-on version, sent in the User-Agent header. Keep it equal to the plugin header. */
    const VERSION = '1.0.1';

    // API. Test and live keys use the same host; the key selects the mode.

    const BASE_URL = 'https://api.flutterwave.com/v3';

    const PAYMENTS_PATH = '/payments';
    const TRANSACTIONS_PATH = '/transactions/';
    const VERIFY_PATH_SUFFIX = '/verify';
    const VERIFY_BY_REFERENCE_PATH = '/transactions/verify_by_reference?tx_ref=';
    const REFUND_PATH_SUFFIX = '/refund';

    const USER_AGENT = 'Kirki Flutterwave/' . self::VERSION;
    const CONTENT_TYPE = 'application/json';

    const TIMEOUT_SECONDS = 30;

    const API_SUCCESS = 'success';

    /** Client error statuses that have no clear result: request timeout and rate limit. */
    const RETRYABLE_STATUSES = [408, 429];
    const AUTH_ERROR_STATUSES = [401, 403];

    // Customer return.

    const RETURN_ARGUMENT = 'flutterwave_return';
    const REFERENCE_ARGUMENT = 'tx_ref';
    const TRANSACTION_ARGUMENT = 'transaction_id';

    // References.

    const RANDOM_REFERENCE_BYTES = 6;
    const REFERENCE_PATTERN = '/^(\d+)-[a-f0-9]{12}$/';
    const ID_PATTERN = '/^\d+$/';

    // Webhooks.

    const SIGNATURE_HEADER = 'HTTP_VERIF_HASH';
    const EVENT_CHARGE_COMPLETED = 'charge.completed';

    /** Only the refund webhook has this field. It names the refunded transaction. */
    const REFUND_TRANSACTION_FIELD = 'TransactionId';
    const REFUND_AMOUNT_FIELD = 'AmountRefunded';

    // Statuses.

    const STATUS_SUCCESSFUL = 'successful';
    const STATUS_PENDING = 'pending';
    const STATUS_FAILED = 'failed';

    /** A refund status starts with this when done, for example "completed" or "completed-momo". */
    const REFUND_COMPLETED_PREFIX = 'completed';
    const REFUND_FAILED_PREFIX = 'failed';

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
}
