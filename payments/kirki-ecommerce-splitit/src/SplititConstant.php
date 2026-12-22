<?php

namespace Kirki\Ecommerce\Payments;

defined('ABSPATH') || exit;

/**
 * Constants for the Splitit v4 payment-link integration with the Splitit hosted page.
 *
 * The facts come from the v4 SDK that Splitit ships in its own WordPress plugin and from the
 * Splitit developer documentation. See design.md of the add-splitit-payment-gateway change.
 */
class SplititConstant
{
    /** The add-on version, sent in the User-Agent header. Keep it equal to the plugin header. */
    const VERSION = '1.0.0';

    // API hosts. The sandbox and the live environment use different hosts for the API and the token.

    const API_HOST_SANDBOX = 'https://orch-api.sandbox.splitit.com';
    const API_HOST_LIVE = 'https://orch-api.splitit.com';
    const TOKEN_URL_SANDBOX = 'https://id.sandbox.splitit.com/connect/token';
    const TOKEN_URL_LIVE = 'https://id.splitit.com/connect/token';

    // API paths. {ipn} is the installment plan number.

    const PAYMENT_LINK_PATH = '/api/v1/installmentplans/payment-link/generate';
    const PLAN_PATH = '/api/v1/installmentplans/{ipn}';
    const REFUND_PATH = '/api/v1/installmentplans/{ipn}/refund';

    const OAUTH_SCOPE = 'api.v4';
    const OAUTH_GRANT_TYPE = 'client_credentials';

    const HEADER_AUTHORIZATION = 'Authorization';
    const HEADER_API_KEY = 'X-Splitit-Api-Key';
    const HEADER_IDEMPOTENCY_KEY = 'X-Splitit-IdempotencyKey';
    const HEADER_TOUCH_POINT = 'X-Splitit-TouchPoint';
    const HEADER_USER_AGENT = 'User-Agent';
    const USER_AGENT = 'Kirki Splitit/' . self::VERSION;
    const TOUCH_POINT = 'KirkiECommerce.' . self::VERSION;
    const CONTENT_TYPE = 'application/json';

    const TIMEOUT_SECONDS = 30;

    /** The token is renewed this long before it expires. */
    const TOKEN_SAFETY_SECONDS = 60;
    const TOKEN_CACHE_PREFIX = 'kirki_splitit_token_';

    /**
     * HTTP statuses whose answer is final. Any other status, a 5xx, or a body that is not JSON has
     * no clear result.
     */
    const REJECTED_STATUSES = [400, 401, 403, 404, 409, 422];
    const AUTH_ERROR_STATUSES = [401, 403];

    // Payment link request.

    const PURCHASE_METHOD_ECOMMERCE = 'ECommerce';

    // Customer return.

    const RETURN_ARGUMENT = 'splitit_return';
    const RETURN_SUCCESS = 'success';
    const RETURN_FAILURE = 'failure';
    const RETURN_CANCEL = 'cancel';
    const RETURN_KINDS = [self::RETURN_SUCCESS, self::RETURN_FAILURE, self::RETURN_CANCEL];
    const REFERENCE_ARGUMENT = 'attempt';

    // References and identifiers.

    const RANDOM_REFERENCE_BYTES = 6;
    const REFERENCE_PATTERN = '/^(\d+)-[a-f0-9]{12}$/';
    const IDEMPOTENCY_PREFIX = 'kirki-splitit-';

    /** The order's transaction ID before settlement, so a webhook that names only the plan finds the order. */
    const PLAN_TRANSACTION_PREFIX = 'splitit-plan:';
    const PLAN_NUMBER_PATTERN = '/^[A-Za-z0-9-]{8,64}$/';
    const REFUND_ID_PATTERN = '/^[A-Za-z0-9_-]{1,100}$/';

    // Webhooks.

    const EVENT_PLAN_CREATED = 'PlanCreatedSucceeded';
    const EVENT_REFUND_COMPLETED = 'RefundCompleted';
    const EVENT_REFUND_SUCCEEDED = 'RefundSucceeded';
    const EVENT_REFUND_FAILED = 'RefundFailed';
    const EVENT_PLAN_CANCELLED = 'PlanCancelledSucceeded';
    const EVENT_PLAN_DELETED = 'PlanDeleted';

    // A dispute webhook has no event type. It has a DisputeStatus field instead (Open, Pending, UnderReview, Lost, Won).

    const DISPUTE_STATUS_WON = 'won';
    const DISPUTE_HOLD_STATUSES = ['open', 'pending', 'underreview', 'lost'];
    const DISPUTE_ID_PATTERN = '/^[A-Za-z0-9_-]{1,64}$/';

    // Plan statuses (InstallmentPlanStatusEnum of the v4 API).

    const PLAN_STATUS_IN_PROGRESS = 'InProgress';
    const PLAN_STATUS_CLEARED = 'Cleared';
    const PLAN_STATUS_CANCELED = 'Canceled';
    const PLAN_STATUS_DELETED = 'Deleted';
    const PAID_PLAN_STATUSES = [self::PLAN_STATUS_IN_PROGRESS, self::PLAN_STATUS_CLEARED];
    const FINAL_FAILED_PLAN_STATUSES = [self::PLAN_STATUS_CANCELED, self::PLAN_STATUS_DELETED];

    // Authorization statuses (AuthorizationStatusEnum of the v4 API).

    const AUTHORIZATION_SUCCEEDED = 'Succeeded';

    // Refund statuses in a plan's refund list. The sandbox v4 plan lists Pending and Success (checked 2026-12-22); the v3 values are Pending, Succeeded and Failed.

    const REFUND_STATUSES_DONE = ['success', 'succeeded', 'completed'];
    const REFUND_STATUSES_FAILED = ['failed'];
    const REFUND_STATUS_PENDING = 'pending';

    // Field limits.

    const PHONE_PATTERN = '/^\+?\d{7,15}$/';

    /** Fields of the plan that are safe to keep on the order. No payer data. */
    const STORED_PAYMENT_FIELDS = ['plan_status', 'authorization_status', 'paid_amount', 'paid_currency'];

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
     * failed page offers a second payment. A pending plan also goes there after a success
     * return, and the provider sends it to the failed page after a failure or cancel return.
     */
    const SUCCESS_PAGE_OUTCOMES = [
        self::OUTCOME_PAID,
        self::OUTCOME_ALREADY_PAID,
        self::OUTCOME_HELD,
        self::OUTCOME_UNKNOWN,
    ];
}
