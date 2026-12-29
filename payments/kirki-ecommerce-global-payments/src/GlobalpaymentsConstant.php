<?php

namespace Kirki\Ecommerce\Payments;

defined('ABSPATH') || exit;

/**
 * Hosts, paths, statuses and limits of the Global Payments GP API.
 */
class GlobalpaymentsConstant
{
    const SANDBOX_BASE_URL = 'https://apis.sandbox.globalpay.com/ucp';
    const LIVE_BASE_URL = 'https://apis.globalpay.com/ucp';

    const API_VERSION = '2021-03-22';
    const USER_AGENT = 'Kirki eCommerce Global Payments/1.0.0';
    const HEADER_IDEMPOTENCY = 'X-GP-Idempotency';
    const SCRIPT_URL = 'https://js.globalpay.com/4.1.11/globalpayments.js';

    const TOKEN_PATH = '/accesstoken';
    const LINKS_PATH = '/links';
    const TRANSACTIONS_PATH = '/transactions';
    const AUTHENTICATIONS_PATH = '/authentications';

    const TIMEOUT_SECONDS = 30;
    const TOKEN_CACHE_SECONDS = 3600;
    const TOKEN_LOCK_SECONDS = 60;
    const BROWSER_TOKEN_PERMISSION = 'PMT_POST_Create_Single';
    const BROWSER_TOKEN_INTERVAL = '10_MINUTES';
    const CHARGE_LOCK_SECONDS = 120;
    const DEFAULT_EXCEPTION_CODE = 0;

    const DEFAULT_ACCOUNT_NAME = 'transaction_processing';
    const HOSTED_ACCOUNT_NAME = 'transaction_processing_hpp';
    /** The accounts of these countries use card fields. The Global Payments docs give no list. */
    const ASIA_PACIFIC_COUNTRIES = ['AU', 'HK', 'IN', 'KR', 'LK', 'MO', 'MY', 'NZ', 'PH', 'PK', 'SG', 'TW', 'WS'];

    /** The account countries that the sandbox accepted. Global Payments publishes no list. */
    const SUPPORTED_COUNTRIES = [
        'AE', 'AT', 'AU', 'BE', 'BG', 'BR', 'CA', 'CH', 'CY', 'CZ', 'DE', 'DK', 'EE', 'ES', 'FI', 'FR',
        'GB', 'GR', 'HK', 'HR', 'HU', 'IE', 'IN', 'IT', 'KR', 'LK', 'LT', 'LU', 'LV', 'MO', 'MT',
        'MX', 'MY', 'NL', 'NO', 'NZ', 'PH', 'PK', 'PL', 'PT', 'RO', 'SE', 'SG', 'SI', 'SK', 'TR', 'TW',
        'US', 'WS', 'ZA',
    ];

    const CHANNEL = 'CNP';
    const CAPTURE_AUTO = 'AUTO';
    const TRANSACTION_SALE = 'SALE';
    const ENTRY_MODE = 'ECOM';
    const LINK_TYPE = 'HOSTED_PAYMENT_PAGE';

    const METHOD_CARD = 'CARD';

    const PAID_STATUSES = ['CAPTURED', 'FUNDED'];
    const PENDING_STATUSES = ['PENDING', 'INITIATED'];
    const DECLINED_STATUSES = ['DECLINED', 'REJECTED', 'REVERSED'];
    const DECLINED_RESULTS = ['DECLINED', 'ERROR'];
    const DUPLICATE_ERROR = 'DUPLICATE_ACTION';

    /**
     * The currencies that a sandbox charge and payment page accepted. Add one only after a test.
     * Do not add JPY until Global Payments confirms its amount scale.
     */
    const SUPPORTED_CURRENCIES = ['BGN', 'CAD', 'CHF', 'CZK', 'DKK', 'EUR', 'GBP', 'HUF', 'NOK', 'PLN', 'RON', 'SEK', 'TRY', 'USD'];

    /** "Currency card combination not allowed". A refusal, although it arrives as HTTP 502. */
    const REFUSED_CURRENCY_ERROR = '50024';

    const ENROLLED = 'ENROLLED';
    const NOT_ENROLLED = 'NOT_ENROLLED';
    const CHALLENGE_REQUIRED = 'CHALLENGE_REQUIRED';
    const AUTHENTICATED_STATUSES = ['SUCCESS_AUTHENTICATED', 'SUCCESS_ATTEMPT_MADE'];

    const OUTCOME_PAID = 'paid';
    const OUTCOME_ALREADY_PAID = 'already_paid';
    const OUTCOME_HELD = 'held';
    const OUTCOME_CANCELLED = 'cancelled';
    const OUTCOME_PENDING = 'pending';
    const OUTCOME_DECLINED = 'declined';
    const OUTCOME_NOT_CONFIRMED = 'not_confirmed';
    const OUTCOME_UNKNOWN = 'unknown';
    const OUTCOME_FAILED = 'failed';
    const SUCCESS_PAGE_OUTCOMES = [self::OUTCOME_PAID, self::OUTCOME_ALREADY_PAID, self::OUTCOME_PENDING, self::OUTCOME_UNKNOWN];

    const ACTION_ARGUMENT = 'globalpayments_action';
    const ACTION_RETURN = 'return';
    const ACTION_STATUS = 'status';
    const ACTION_CANCEL = 'cancel';
    const ACTION_METHOD = 'method';
    const ACTION_CHALLENGE = 'challenge';
    const ACTION_ENROLL = 'enroll';
    const ACTION_AUTHENTICATE = 'authenticate';
    const ACTION_CHARGE = 'charge';

    const FIELD_TOKEN = 'token';
    const FIELD_PAYMENT_ID = 'payment_id';
    const MESSAGE_SOURCE = 'kecom-globalpayments';
    const PAYMENT_ID_PATTERN = '/^PMT_[A-Za-z0-9_-]{1,100}$/';
    const TRANSACTION_ID_PATTERN = '/^TRN_[A-Za-z0-9_-]{1,100}$/';
    const ATTEMPT_PATTERN = '/^(\d+)-[a-f0-9]{12}$/';
    const ATTEMPT_RANDOM_BYTES = 6;
    const TOKEN_RANDOM_BYTES = 16;

    const MAX_NAME_LENGTH = 100;
    const MAX_DESCRIPTION_LENGTH = 200;
    const MAX_FIELD_LENGTH = 50;
    const MAX_POSTCODE_LENGTH = 16;
    const MAX_EMAIL_LENGTH = 254;
    const MAX_USER_AGENT_LENGTH = 255;

    const REFUND_ACCEPTED_STATUSES = ['CAPTURED', 'FUNDED', 'PENDING', 'INITIATED'];
    const PAYMENT_CHECK_DELAYS_SECONDS = [60, 300, 600, 2700, 18000, 64800];
    const REFUND_CHECK_DELAYS_SECONDS = [60, 3600, 21600, 86400, 259200, 604800];
}
