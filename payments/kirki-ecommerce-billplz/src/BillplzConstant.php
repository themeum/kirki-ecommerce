<?php

namespace Kirki\Ecommerce\Payments;

defined('ABSPATH') || exit;

/**
 * Constants for the Billplz Bill API (v3) integration with the hosted bill page.
 */
class BillplzConstant
{
    /** The add-on version, sent in the User-Agent header. Keep it equal to the plugin header. */
    const VERSION = '1.0.0';

    // API.

    const LIVE_BASE_URL = 'https://www.billplz.com';
    const SANDBOX_BASE_URL = 'https://www.billplz-sandbox.com';

    const BILLS_PATH = '/api/v3/bills';

    const HEADER_AUTHORIZATION = 'Authorization';
    const HEADER_USER_AGENT = 'User-Agent';
    const USER_AGENT = 'Kirki eCommerce Billplz/' . self::VERSION;

    const TIMEOUT_SECONDS = 30;

    /** HTTP statuses whose answer is final. Any other status, a 5xx, or a body that is not JSON has no clear result. */
    const REJECTED_STATUSES = [400, 401, 403, 404, 422];
    const AUTH_ERROR_STATUS = 401;

    /** Billplz bill IDs are short alphanumeric strings. The pattern keeps anything else out of a request path. */
    const BILL_ID_PATTERN = '/^[A-Za-z0-9_-]{1,64}$/';

    /** The prefix of the transaction ID that an order holds from the start of the payment until it is paid. */
    const PENDING_TRANSACTION_PREFIX = 'billplz:';

    // Browser return and callback.

    /** Billplz sends `billplz[id]` on the browser return and `id` on the callback. */
    const RETURN_PARAMETER = 'billplz';
    const BILL_ID_FIELD = 'id';

    // Bills.

    const CURRENCY = 'MYR';
    const STATE_PAID = 'paid';

    // Field limits.

    const MAX_NAME_LENGTH = 255;
    const MAX_DESCRIPTION_LENGTH = 200;
    const MAX_REFERENCE_LENGTH = 120;
    const MAX_REFERENCE_LABEL_LENGTH = 20;

    /** The PHP default for the code argument of an exception. The plugin does not read this code. */
    const DEFAULT_EXCEPTION_CODE = 0;

    // Outcomes.

    const OUTCOME_PAID = 'paid';
    const OUTCOME_ALREADY_PAID = 'already_paid';
    const OUTCOME_HELD = 'held';
    const OUTCOME_ORDER_CANCELLED = 'order_cancelled';
    const OUTCOME_NOT_CONFIRMED = 'not_confirmed';
    const OUTCOME_UNKNOWN = 'unknown';

    /**
     * Outcomes that send the customer to the success page. The money may have moved, and the
     * failed page offers a second payment.
     */
    const SUCCESS_PAGE_OUTCOMES = [
        self::OUTCOME_PAID,
        self::OUTCOME_ALREADY_PAID,
        self::OUTCOME_HELD,
        self::OUTCOME_UNKNOWN,
    ];

    /** The bill fields that the order keeps as payment metadata. */
    const STORED_PAYMENT_FIELDS = ['collection_id', 'state', 'amount', 'paid_amount', 'paid_at'];
}
