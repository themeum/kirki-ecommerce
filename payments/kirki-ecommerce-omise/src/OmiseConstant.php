<?php

namespace Kirki\Ecommerce\Payments;

defined('ABSPATH') || exit;

/**
 * Constants for the Omise Charges API and Omise.js.
 */
class OmiseConstant
{
    const API_HOST = 'https://api.omise.co';
    const SCRIPT_URL = 'https://cdn.omise.co/omise.js';
    const API_VERSION = '2019-05-29';
    const HEADER_API_VERSION = 'Omise-Version';
    const TIMEOUT_SECONDS = 30;
    const DEFAULT_EXCEPTION_CODE = 0;

    const ACCOUNT_PATH = '/account';
    const CHARGES_PATH = '/charges';
    const REFUNDS_SEGMENT = '/refunds';

    const KEY_PREFIX_PUBLIC = 'pkey_';
    const KEY_PREFIX_SECRET = 'skey_';
    const TOKEN_PATTERN = '/^tokn_(test_)?[0-9a-z]+$/';
    const CHARGE_ID_PATTERN = '/^chrg_(test_)?[0-9a-z]+$/';
    const SOURCE_PATTERN = '/^src_(test_)?[0-9a-z]+$/';
    const SOURCE_PREFIX = 'src_';
    const SOURCES_PATH = '/sources';

    /**
     * The look of the payment form: the Omise.js defaults, with a smaller body padding. Omise.js
     * replaces its whole default style with the one it gets, so every default is repeated here.
     */
    const FORM_STYLE = [
        'body' => ['width' => '400px', 'padding' => ['desktop' => '16px', 'mobile' => '16px']],
        'merchantSection' => ['visible' => true],
        'methodsListSection' => ['maxHeight' => 'unset', 'scrollY' => false],
        'closeButton' => ['visible' => true],
        'submitButton' => ['backgroundColor' => '#1A56F0', 'textColor' => '#FFF'],
        'link' => ['textColor' => '#1A56F0'],
    ];

    const METHOD_GOOGLEPAY = 'googlepay';
    const METHOD_APPLEPAY = 'applepay';
    const METHOD_SETTINGS = [
        'method_googlepay' => self::METHOD_GOOGLEPAY,
        'method_applepay' => self::METHOD_APPLEPAY,
        'method_grabpay' => 'grabpay',
        'method_truemoney' => 'truemoney_jumpapp',
        'method_shopeepay' => 'shopeepay',
        'method_alipay_cn' => 'alipay_cn',
        'method_alipay_hk' => 'alipay_hk',
        'method_gcash' => 'gcash',
        'method_dana' => 'dana',
        'method_kakaopay' => 'kakaopay',
        'method_touch_n_go' => 'touch_n_go',
        'method_rabbit_linepay' => 'rabbit_linepay',
        'method_boost' => 'boost',
        'method_duitnow_obw' => 'duitnow_obw',
        'method_duitnow_qr' => 'duitnow_qr',
        'method_fpx' => 'fpx',
        'method_maybank_qr' => 'maybank_qr',
        'method_mobile_banking_bay' => 'mobile_banking_bay',
        'method_mobile_banking_bbl' => 'mobile_banking_bbl',
        'method_mobile_banking_kbank' => 'mobile_banking_kbank',
        'method_mobile_banking_ktb' => 'mobile_banking_ktb',
        'method_mobile_banking_scb' => 'mobile_banking_scb',
        'method_installment' => self::METHOD_INSTALLMENT,
        'method_konbini' => 'convenience_store',
        'method_pay_easy' => 'pay_easy',
        'method_net_banking' => 'net_banking',
        'method_promptpay' => 'promptpay',
        'method_paynow' => 'paynow',
    ];
    const OPTION_METHODS = [
        'method_atome' => ['id' => 'omise_atome', 'title' => 'Atome', 'source' => self::SOURCE_ATOME, 'currencies' => ['THB', 'SGD', 'MYR']],
        'method_atome_qr' => ['id' => 'omise_atome_qr', 'title' => 'Atome QR', 'source' => 'atome_qr', 'currencies' => ['THB']],
        'method_paypay' => ['id' => 'omise_paypay', 'title' => 'PayPay', 'source' => 'paypay', 'currencies' => ['JPY']],
        'method_shopeepay_app' => ['id' => 'omise_shopeepay_app', 'title' => 'ShopeePay App', 'source' => 'shopeepay_jumpapp', 'currencies' => ['THB', 'SGD', 'MYR']],
        'method_wechat_pay' => ['id' => 'omise_wechat_pay', 'title' => 'WeChat Pay', 'source' => self::SOURCE_WECHAT_PAY, 'currencies' => ['THB']],
        'method_ocbc' => ['id' => 'omise_ocbc', 'title' => 'OCBC Digital', 'source' => 'mobile_banking_ocbc', 'currencies' => ['SGD']],
        'method_truemoney_qr' => ['id' => 'omise_truemoney_qr', 'title' => 'TrueMoney QR', 'source' => 'truemoney_qr', 'currencies' => ['THB']],
    ];
    const SOURCE_ATOME = 'atome';
    const SOURCE_WECHAT_PAY = 'wechat_pay';
    const PLATFORM_SOURCES = ['shopeepay_jumpapp', 'mobile_banking_ocbc'];
    const PROVIDER_ID = 'omise';
    const QR_METHODS = ['promptpay', 'paynow', 'truemoney_qr', 'atome_qr'];
    const QR_POLL_MILLISECONDS = 5000;
    const RETURN_STATUS = 'status';
    const SCRIPT_ARGUMENT = 'omise_script';
    const POPUP_PAID = 'paid';
    const POPUP_PENDING = 'pending';
    const POPUP_FAILED = 'failed';
    const TOKEN_METHODS = [self::METHOD_GOOGLEPAY, self::METHOD_APPLEPAY];
    const METHOD_INSTALLMENT = 'installment';
    const INSTALLMENT_SOURCE_PREFIX = 'installment_';
    const ECONTEXT_SOURCE = 'econtext';
    const ECONTEXT_METHODS = ['convenience_store', 'pay_easy', 'net_banking'];

    const APPLEPAY_HOST_PATTERN = '/^(cn-)?apple-pay-gateway(-[a-z0-9-]+)?\.apple\.com$/';
    const APPLEPAY_URL_FIELD = 'validationURL';
    const PEM_LINE_LENGTH = 64;
    const RETURN_APPLEPAY = 'applepay';
    const ATTEMPT_BYTES = 16;
    const REF_ID_ATTEMPT_LENGTH = 12;
    const DESCRIPTION_LIMIT = 255;

    const FIRST_SERVER_ERROR_STATUS = 500;
    const UNKNOWN_RESULT_STATUSES = [429];

    const OBJECT_ERROR = 'error';
    const STATUS_SUCCESSFUL = 'successful';
    const STATUS_PENDING = 'pending';
    const STATUS_FAILED = 'failed';
    const STATUS_EXPIRED = 'expired';
    const STATUS_REVERSED = 'reversed';
    const FINAL_FAILURE_STATUSES = [self::STATUS_FAILED, self::STATUS_EXPIRED, self::STATUS_REVERSED];
    const REFUND_STATUS_CLOSED = 'closed';

    const RETURN_ARGUMENT = 'omise_return';
    const RETURN_CARD = 'card';
    const RETURN_RESULT = 'result';
    const ORDER_ARGUMENT = 'order';
    const ATTEMPT_ARGUMENT = 'attempt';
    const TOKEN_ARGUMENT = 'omise_token';

    const EVENT_CHARGE_PREFIX = 'charge.';
    const REFUND_METADATA_KEY = 'refund_row_id';
    const LOCALES = ['en', 'ja', 'th'];
    const DEFAULT_LOCALE = 'en';

    const OUTCOME_PAID = 'paid';
    const OUTCOME_ALREADY_PAID = 'already_paid';
    const OUTCOME_HELD = 'held';
    const OUTCOME_CANCELLED = 'cancelled';
    const OUTCOME_NOT_CONFIRMED = 'not_confirmed';
    const OUTCOME_UNKNOWN = 'unknown';
    const OUTCOME_FAILED = 'failed';
    const SETTLED_OUTCOMES = [self::OUTCOME_PAID, self::OUTCOME_ALREADY_PAID];
    const SUCCESS_PAGE_OUTCOMES = [self::OUTCOME_PAID, self::OUTCOME_ALREADY_PAID, self::OUTCOME_HELD, self::OUTCOME_UNKNOWN];

    const ACCOUNT_CACHE_SECONDS = 43200;
    const ACCOUNT_FAILURE_CACHE_SECONDS = 300;

    const SIGNATURE_HEADER = 'HTTP_OMISE_SIGNATURE';
    const SIGNATURE_TIMESTAMP_HEADER = 'HTTP_OMISE_SIGNATURE_TIMESTAMP';

    const PAYMENT_CHECK_DELAY_SECONDS = 3600;
    const REFUND_CHECK_DELAYS_SECONDS = [3600, 21600, 86400, 259200, 604800];
}
