<?php

namespace Kirki\Ecommerce\Payments;

defined('ABSPATH') || exit;

/**
 * Constants for the Mercado Pago Checkout Pro (Preferences API) integration.
 */
class MercadopagoConstant
{
    const API_BASE_URL = 'https://api.mercadopago.com';

    const PREFERENCES_PATH = '/checkout/preferences';
    const PAYMENTS_PATH = '/v1/payments/';
    const PAYMENT_SEARCH_PATH = '/v1/payments/search';
    const REFUNDS_PATH = '/refunds';

    const TIMEOUT_SECONDS = 30;

    const HEADER_AUTHORIZATION = 'Authorization';
    const HEADER_IDEMPOTENCY_KEY = 'X-Idempotency-Key';
    const CONTENT_TYPE = 'application/json';

    /**
     * HTTP statuses whose answer is final. Any other status, a 5xx, or a body that is not JSON has
     * no clear result.
     */
    const REJECTED_STATUSES = [400, 401, 403, 404, 422];
    const UNAUTHORIZED_STATUS = 401;

    const RETURN_ARGUMENT = 'mercado_pago_return';
    const RETURN_SUCCESS = 'success';
    const RETURN_PENDING = 'pending';
    const RETURN_FAILURE = 'failure';
    const RETURN_TYPES = [self::RETURN_SUCCESS, self::RETURN_PENDING, self::RETURN_FAILURE];

    const AUTO_RETURN_APPROVED = 'approved';

    /** PHP turns the query key "data.id" into "data_id". */
    const NOTIFICATION_ID_ARGUMENT = 'data_id';
    const NOTIFICATION_TYPE_ARGUMENT = 'type';
    const LEGACY_TOPIC_ARGUMENT = 'topic';
    const NOTIFICATION_PAYMENT = 'payment';
    const NOTIFICATION_WARNING_TYPES = ['topic_chargebacks_wh', 'stop_delivery_op_wh'];

    const SIGNATURE_HEADER = 'HTTP_X_SIGNATURE';
    const REQUEST_ID_HEADER = 'HTTP_X_REQUEST_ID';
    const SIGNATURE_ALGORITHM = 'sha256';

    /**
     * The account sites, each with its currency. The site of the account fixes the currency that
     * Mercado Pago accepts.
     */
    const SITE_CURRENCIES = [
        'MLA' => 'ARS',
        'MLB' => 'BRL',
        'MLC' => 'CLP',
        'MCO' => 'COP',
        'MLM' => 'MXN',
        'MPE' => 'PEN',
        'MLU' => 'UYU',
    ];

    /** Currencies that Mercado Pago accepts only in whole units. */
    const ZERO_DECIMAL_CURRENCIES = ['CLP', 'COP'];
    const AMOUNT_DECIMALS = 2;

    const STATUS_APPROVED = 'approved';
    const STATUS_PENDING = 'pending';
    const STATUS_IN_PROCESS = 'in_process';
    const STATUS_AUTHORIZED = 'authorized';
    const STATUS_REJECTED = 'rejected';
    const STATUS_CANCELLED = 'cancelled';
    const OPEN_STATUSES = [self::STATUS_PENDING, self::STATUS_IN_PROCESS, self::STATUS_AUTHORIZED];
    const FAILED_STATUSES = [self::STATUS_REJECTED, self::STATUS_CANCELLED];

    const REFUND_APPROVED = 'approved';
    const REFUND_IN_PROCESS = 'in_process';
    const REFUND_REJECTED = 'rejected';
    const REFUND_CANCELLED = 'cancelled';
    const REFUND_ACCEPTED_STATUSES = [self::REFUND_APPROVED, self::REFUND_IN_PROCESS];
    const REFUND_FAILED_STATUSES = [self::REFUND_REJECTED, self::REFUND_CANCELLED];

    const FEE_PAYER_COLLECTOR = 'collector';

    const MAX_EXTERNAL_REFERENCE_LENGTH = 64;
    const MAX_TEXT_LENGTH = 250;
    const MAX_NAME_LENGTH = 100;
    const MAX_EMAIL_LENGTH = 253;
    const MAX_PHONE_LENGTH = 20;
    const MAX_ZIP_LENGTH = 20;

    const RANDOM_REFERENCE_BYTES = 6;
    const REFERENCE_PATTERN = '/^(\d+)-[a-f0-9]{12}$/';
    const PAYMENT_ID_PATTERN = '/^\d{1,20}$/';

    const IDEMPOTENCY_PREFIX = 'kirki-mercado-pago-';
    const IDEMPOTENCY_HASH_LENGTH = 32;

    /** The preference can be opened for 24 hours. */
    const PREFERENCE_LIFETIME_SECONDS = 86400;

    /** An offline payment (boleto, OXXO) expires 72 hours after the payment starts. */
    const OFFLINE_PAYMENT_LIFETIME_SECONDS = 259200;

    const DATE_FORMAT = 'Y-m-d\TH:i:s.vP';

    /**
     * The payment fields to store on the order. No payer data is among them.
     */
    const STORED_PAYMENT_FIELDS = [
        'status',
        'status_detail',
        'payment_method_id',
        'payment_type_id',
        'transaction_amount',
        'currency_id',
        'live_mode',
        'date_approved',
    ];

    /**
     * The PHP default for the code argument of an exception. The plugin does not read this
     * code.
     */
    const DEFAULT_EXCEPTION_CODE = 0;

    const OUTCOME_PAID = 'paid';
    const OUTCOME_ALREADY_PAID = 'already_paid';
    const OUTCOME_HELD_CAPTURED = 'held_captured';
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
     * The delay before each scheduled check: 5 minutes, 15 minutes, 1 hour, 6 hours, 24 hours,
     * 48 hours and 76 hours after the payment starts. The last two cover offline payments, which
     * expire after 72 hours.
     */
    const PAYMENT_CHECK_DELAYS_SECONDS = [300, 600, 2700, 18000, 64800, 86400, 100800];

    /**
     * The delay before each refund check: 1 minute, then 1 hour, 6 hours, 24 hours, 72 hours and
     * 168 hours after that. Mercado Pago usually answers a refund at once.
     */
    const REFUND_CHECK_DELAYS_SECONDS = [60, 3600, 18000, 64800, 172800, 345600];
}
