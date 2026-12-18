<?php

namespace Kirki\Ecommerce\Tests\Unit\Payment;

use Exception;
use Kirki\Ecommerce\App\Constants\Order\OrderStatus;
use Kirki\Ecommerce\App\Constants\Order\PaymentStatus;
use Kirki\Ecommerce\App\Constants\Order\RefundStatus;
use Kirki\Ecommerce\App\Constants\Payment\PaymentActionType;
use Kirki\Ecommerce\App\Managers\MoneyManager;
use Kirki\Ecommerce\App\Managers\OrderManager;
use Kirki\Ecommerce\App\Models\Order;
use Kirki\Ecommerce\App\Models\Refund;
use Kirki\Ecommerce\App\Supports\CountryData;
use Kirki\Ecommerce\Framework\Container;
use Kirki\Ecommerce\Framework\Exceptions\ValidationException;
use Kirki\Ecommerce\Framework\Http\Request;
use Kirki\Ecommerce\Framework\Route;
use Kirki\Ecommerce\Payments\Payhere;
use Kirki\Ecommerce\Payments\PayhereClient;
use Kirki\Ecommerce\Payments\PayhereConstant;
use Kirki\Ecommerce\Payments\PayhereRejectedException;
use Kirki\Ecommerce\Payments\PayhereSignature;
use Kirki\Ecommerce\Payments\PayhereUnknownResultException;
use Kirki\Ecommerce\Tests\Unit\TestCase;

foreach (['PayhereConstant', 'PayhereRejectedException', 'PayhereUnknownResultException', 'PayhereSignature', 'PayhereClient', 'PayhereTransactionBuilder', 'Payhere'] as $payhere_class) {
    require_once dirname(__DIR__, 3) . '/payments/kirki-ecommerce-payhere/src/' . $payhere_class . '.php';
}

class PayhereTest extends TestCase
{
    const WEBHOOK_URL = 'https://shop.test/wp-json/kirki/payment/webhook/payhere';
    const PLAIN_WEBHOOK_URL = 'https://shop.test/?rest_route=/kirki/payment/webhook/payhere';
    const UUID = 'uuid-1';
    const MERCHANT = '1211149';
    const SECRET = 'test-secret-<a>';
    const APP_ID = 'app-id-123';
    const APP_SECRET = 'app-secret-<a&b>';
    const ATTEMPT = '7-aabbccddeeff';
    const PAYMENT_ID = '320025071278';
    const SUCCESS_URL = 'https://shop.test/checkout?order=success&uuid=uuid-1';
    const FAILED_URL = 'https://shop.test/checkout?order=failed&uuid=uuid-1';
    const HOME_URL = 'https://shop.test';

    /** @var PayhereClient */
    public $client;

    /** @var array<int, array{0: string, 1: array}> */
    public $client_calls = [];

    /** @var array<string, array<int, mixed>> */
    public $answers = [];

    /** @var array<int, array{0: string, 1: string, 2: bool}> */
    public $made_clients = [];

    /** @var string */
    public $webhook_url = self::WEBHOOK_URL;

    /** @var string|null A fixed attempt ID, or null to use the real generator. */
    public $attempt_id = self::ATTEMPT;

    /** @var array<int, array{0: string, 1: array}> */
    public $order_calls = [];

    /** @var string|null */
    public $fail_on = null;

    /** @var array<int, array{0: string, 1: string}> */
    public $logs = [];

    /** @var string[] */
    public $db_calls = [];

    /** @var Order */
    public $order;

    /** @var int[] */
    public $locked_orders = [];

    /** @var Refund[] */
    public $recorded_refunds = [];

    /** @var array<int, mixed> */
    public $refund_updates = [];

    /** @var array<int, array{0: int, 1: int, 2: int, 3: int}> */
    public $scheduled_refund_checks = [];

    /** @var bool */
    public $dispatch_fails = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->order = $this->make_order();
        $this->bind_fakes();
        $this->set_country_index(['LK' => ['name' => 'Sri Lanka'], 'US' => ['name' => 'United States']]);
    }

    protected function tearDown(): void
    {
        $_GET = [];
        $_POST = [];
        $this->set_country_index(null);

        $router = new \ReflectionProperty(Route::class, 'site_router');
        $router->setAccessible(true);
        $router->setValue(null, null);

        parent::tearDown();
    }

    // 1. Provider and settings.

    public function test_provider_is_online_with_id_payhere_and_no_webhook_to_set_up(): void
    {
        $provider = $this->make_provider();

        $this->assertSame('payhere', $provider->id());
        $this->assertFalse($provider->is_offline());
        $this->assertFalse($provider->has_webhook());
    }

    public function test_the_five_published_currencies_are_supported(): void
    {
        $provider = $this->make_provider();

        $this->assertSame(['LKR', 'USD', 'EUR', 'GBP', 'AUD'], $provider->supported_currencies());
        $this->assertTrue($provider->supports_currency('lkr'));
        $this->assertFalse($provider->supports_currency('JPY'));
    }

    public function test_admin_fields_define_the_credentials_and_the_sandbox_switch(): void
    {
        $fields = array_column($this->make_provider()->admin_fields(), null, 'name');

        $this->assertSame(['merchant_id', 'merchant_secret', 'app_id', 'app_secret', 'sandbox'], array_keys($fields));
        $this->assertSame('text', $fields['merchant_id']['type']);
        $this->assertSame('password', $fields['merchant_secret']['type']);
        $this->assertSame('text', $fields['app_id']['type']);
        $this->assertSame('password', $fields['app_secret']['type']);
        $this->assertSame('checkbox', $fields['sandbox']['type']);
        $this->assertTrue($fields['merchant_id']['required']);
        $this->assertTrue($fields['merchant_secret']['required']);
        $this->assertArrayNotHasKey('required', $fields['app_id']);
        $this->assertArrayNotHasKey('required', $fields['app_secret']);
    }

    public function test_missing_sandbox_value_means_sandbox(): void
    {
        $settings = $this->settings();
        unset($settings['sandbox']);

        $markup = $this->make_provider($settings)->pay($this->order)->value;

        $this->assertStringContainsString('action="https://sandbox.payhere.lk/pay/checkout"', $markup);

        $this->respond('refund_payment', ['status' => 1, 'data' => 5]);
        $this->make_provider($settings)->refund($this->paid_order(), $this->make_refund(105050));

        $this->assertSame([[static::APP_ID, static::APP_SECRET, true]], $this->made_clients);
    }

    public function test_sandbox_off_posts_to_the_live_host_with_www(): void
    {
        $markup = $this->make_provider($this->settings(['sandbox' => false]))->pay($this->order)->value;

        $this->assertStringContainsString('action="https://www.payhere.lk/pay/checkout"', $markup);
    }

    public function test_settings_keep_special_characters_in_the_secrets_and_clean_the_ids(): void
    {
        $sanitized = $this->call($this->make_provider(), 'sanitize_settings', [[
            'merchant_id' => ' 1211149 ',
            'merchant_secret' => ' sec_<a&b> ',
            'app_id' => ' app1 ',
            'app_secret' => ' ap_<a&b> ',
            'sandbox' => '1',
        ]]);

        $this->assertSame('1211149', $sanitized['merchant_id']);
        $this->assertSame('sec_<a&b>', $sanitized['merchant_secret']);
        $this->assertSame('app1', $sanitized['app_id']);
        $this->assertSame('ap_<a&b>', $sanitized['app_secret']);
        $this->assertTrue($sanitized['sandbox']);
    }

    public function test_sanitize_leaves_a_missing_sandbox_out(): void
    {
        $sanitized = $this->call($this->make_provider(), 'sanitize_settings', [['merchant_secret' => 'x']]);

        $this->assertArrayNotHasKey('sandbox', $sanitized);
    }

    public function test_settings_accept_a_partial_save(): void
    {
        $provider = $this->make_provider();

        foreach ([['sandbox' => true], ['merchant_id' => '1'], ['merchant_secret' => 's'], ['app_id' => 'a'], ['app_secret' => 'b'], []] as $settings) {
            $this->assertTrue($this->call($provider, 'validate_settings', [$settings]));
        }
    }

    public function test_settings_reject_a_secret_that_is_not_text(): void
    {
        $this->expectException(ValidationException::class);

        $this->call($this->make_provider(), 'validate_settings', [['merchant_secret' => ['a']]]);
    }

    // 2. Starting a payment.

    public function test_pay_returns_one_signed_html_form_and_stores_the_attempt(): void
    {
        $action = $this->make_provider()->pay($this->order);

        $this->assertSame(PaymentActionType::HTML, $action->type);

        $fields = $this->form_fields($action->value);

        $this->assertSame(static::MERCHANT, $fields['merchant_id']);
        $this->assertSame(static::ATTEMPT, $fields['order_id']);
        $this->assertSame('1050.50', $fields['amount']);
        $this->assertSame('LKR', $fields['currency']);
        $this->assertSame('D3051DD2BACE4935F363BC9AE0BDEB2C', $fields['hash']);
        $this->assertSame('Order #1007', $fields['items']);
        $this->assertSame(static::WEBHOOK_URL, $fields['notify_url']);
        $this->assertSame([
            'order_id' => static::ATTEMPT,
            'amount' => 105050,
            'currency' => 'LKR',
            'sandbox' => true,
        ], $this->order->payment_metadata['gateway']);
        $this->assertSame(1, $this->count_order_calls('set_payment_metadata'));
    }

    public function test_a_whole_total_is_sent_with_two_decimals_and_a_matching_hash(): void
    {
        $this->order->invoiced_total = 100000;

        $fields = $this->form_fields($this->make_provider()->pay($this->order)->value);

        $this->assertSame('1000.00', $fields['amount']);
        $this->assertSame('AB1900056E9F199BAE9B17D5EACC8768', $fields['hash']);
    }

    public function test_the_attempt_id_is_new_for_each_call(): void
    {
        $this->attempt_id = null;
        $provider = $this->make_provider();

        $first = $this->form_fields($provider->pay($this->order)->value)['order_id'];
        $second = $this->form_fields($provider->pay($this->order)->value)['order_id'];

        $this->assertMatchesRegularExpression('/^7-[a-f0-9]{12}$/', $first);
        $this->assertMatchesRegularExpression('/^7-[a-f0-9]{12}$/', $second);
        $this->assertNotSame($first, $second);
        $this->assertSame($second, $this->order->payment_metadata['gateway']['order_id']);
    }

    public function test_return_urls_carry_the_marker_and_the_order_uuid_on_a_pretty_permalink_site(): void
    {
        $fields = $this->form_fields($this->make_provider()->pay($this->order)->value);

        $this->assertSame(static::WEBHOOK_URL . '?payhere_return=success&payhere_order=uuid-1', $fields['return_url']);
        $this->assertSame(static::WEBHOOK_URL . '?payhere_return=cancel&payhere_order=uuid-1', $fields['cancel_url']);
        $this->assertSame(static::WEBHOOK_URL, $fields['notify_url']);
    }

    public function test_return_urls_keep_a_single_question_mark_on_a_plain_permalink_site(): void
    {
        $this->webhook_url = static::PLAIN_WEBHOOK_URL;

        $fields = $this->form_fields($this->make_provider()->pay($this->order)->value);

        $this->assertSame(static::PLAIN_WEBHOOK_URL . '&payhere_return=success&payhere_order=uuid-1', $fields['return_url']);
        $this->assertSame(1, substr_count($fields['cancel_url'], '?'));
        $this->assertSame(static::PLAIN_WEBHOOK_URL, $fields['notify_url']);
    }

    public function test_customer_fields_come_from_the_billing_values(): void
    {
        $fields = $this->form_fields($this->make_provider()->pay($this->order)->value);

        $this->assertSame('Jane', $fields['first_name']);
        $this->assertSame('Smith', $fields['last_name']);
        $this->assertSame('jane@example.com', $fields['email']);
        $this->assertSame('0771234567', $fields['phone']);
        $this->assertSame('No. 1, Galle Road, Apt 4', $fields['address']);
        $this->assertSame('Colombo', $fields['city']);
        $this->assertSame('Sri Lanka', $fields['country']);
    }

    public function test_customer_fields_fall_back_from_billing_to_shipping_to_customer(): void
    {
        foreach (['first_name', 'last_name', 'email', 'phone', 'address_line1', 'address_line2', 'city', 'country'] as $attribute) {
            $this->order->{'billing_' . $attribute} = '';
        }

        $this->order->shipping_first_name = 'John';
        $this->order->shipping_last_name = '';
        $this->order->customer_last_name = 'Doe';
        $this->order->customer_email = 'doe@example.com';
        $this->order->shipping_phone = '0112345678';
        $this->order->shipping_address_line1 = 'No. 9, Temple Road';
        $this->order->shipping_city = 'Kandy';
        $this->order->customer_country = 'LK';

        $fields = $this->form_fields($this->make_provider()->pay($this->order)->value);

        $this->assertSame('John', $fields['first_name']);
        $this->assertSame('Doe', $fields['last_name']);
        $this->assertSame('doe@example.com', $fields['email']);
        $this->assertSame('0112345678', $fields['phone']);
        $this->assertSame('No. 9, Temple Road', $fields['address']);
        $this->assertSame('Kandy', $fields['city']);
        $this->assertSame('Sri Lanka', $fields['country']);
    }

    public function test_an_order_with_no_phone_still_posts_an_empty_phone(): void
    {
        $this->order->billing_phone = '';

        $fields = $this->form_fields($this->make_provider()->pay($this->order)->value);

        $this->assertSame('', $fields['phone']);
        $this->assertArrayHasKey('hash', $fields);
    }

    public function test_delivery_fields_are_sent_only_when_the_order_has_a_shipping_address(): void
    {
        $without = $this->form_fields($this->make_provider()->pay($this->order)->value);

        $this->assertArrayNotHasKey('delivery_address', $without);
        $this->assertArrayNotHasKey('delivery_city', $without);
        $this->assertArrayNotHasKey('delivery_country', $without);

        $this->order->shipping_address_line1 = 'No. 9, Temple Road';
        $this->order->shipping_address_line2 = '';
        $this->order->shipping_city = 'Kandy';
        $this->order->shipping_country = 'LK';

        $with = $this->form_fields($this->make_provider()->pay($this->order)->value);

        $this->assertSame('No. 9, Temple Road', $with['delivery_address']);
        $this->assertSame('Kandy', $with['delivery_city']);
        $this->assertSame('Sri Lanka', $with['delivery_country']);
    }

    public function test_values_with_quotes_and_markup_stay_valid_html_and_the_hash_uses_the_posted_values(): void
    {
        $this->order->billing_first_name = 'O"Brien';
        $this->order->billing_last_name = "D'Silva <b>Jr</b> & Co";
        $this->order->billing_city = 'Colombo "7"';

        $markup = $this->make_provider()->pay($this->order)->value;
        $fields = $this->form_fields($markup);

        $this->assertSame('O"Brien', $fields['first_name']);
        $this->assertSame("D'Silva Jr & Co", $fields['last_name']);
        $this->assertSame('Colombo "7"', $fields['city']);
        $this->assertSame(1, substr_count($markup, '<form'));
        $this->assertSame(PayhereSignature::checkout_hash(static::MERCHANT, $fields['order_id'], $fields['amount'], $fields['currency'], static::SECRET), $fields['hash']);
    }

    public function test_emojis_and_script_content_are_left_out_of_the_form(): void
    {
        $this->order->billing_first_name = "Jane \u{1F600}";
        $this->order->billing_address_line1 = '<script>alert(1)</script>No. 1 Galle Road';
        $this->order->billing_address_line2 = "\u{2764}\u{FE0F} Floor 2";
        $this->order->billing_city = 'Colombo<img src=x onerror=alert(1)>';

        $fields = $this->form_fields($this->make_provider()->pay($this->order)->value);

        $this->assertSame('Jane', $fields['first_name']);
        $this->assertSame('No. 1 Galle Road, Floor 2', $fields['address']);
        $this->assertSame('Colombo', $fields['city']);
    }

    public function test_the_markup_has_one_form_one_constant_script_and_no_secret(): void
    {
        $provider = $this->make_provider();
        $first = $provider->pay($this->order)->value;

        $other = $this->make_order();
        $other->uuid = 'uuid-2';
        $other->invoiced_total = 999;
        $second = $provider->pay($other)->value;

        foreach ([$first, $second] as $markup) {
            $this->assertSame(1, substr_count($markup, '<form'));
            $this->assertSame(1, substr_count($markup, '<script>'));
            $this->assertStringContainsString('<script>' . PayhereConstant::REFERRER_SCRIPT . '</script>', $markup);
            $this->assertStringNotContainsString(static::SECRET, $markup);
            $this->assertStringNotContainsString(htmlspecialchars(static::SECRET, ENT_QUOTES), $markup);
            $this->assertStringNotContainsString(static::APP_SECRET, $markup);
        }

        $this->assertSame($this->script_of($first), $this->script_of($second));
        $this->assertStringNotContainsString('uuid-', $this->script_of($first));
        $this->assertStringNotContainsString(static::MERCHANT, $this->script_of($first));
    }

    public function test_the_script_sets_the_origin_referrer_policy_and_is_plain_es2017(): void
    {
        $script = PayhereConstant::REFERRER_SCRIPT;

        $this->assertStringContainsString("meta.name = 'referrer'", $script);
        $this->assertStringContainsString("meta.content = 'origin'", $script);
        $this->assertStringContainsString('document.head.appendChild(meta)', $script);
        $this->assertStringStartsWith("(() => {'use strict';", $script);
        $this->assertStringNotContainsString('var ', $script);
        $this->assertStringNotContainsString('?.', $script);
        $this->assertStringNotContainsString('??', $script);
        $this->assertStringNotContainsString('no-referrer', $script);
    }

    public function test_pay_fails_before_any_form_when_a_credential_is_missing(): void
    {
        foreach (['merchant_id', 'merchant_secret'] as $setting) {
            $this->logs = [];
            $settings = $this->settings([$setting => '']);

            try {
                $this->make_provider($settings)->pay($this->order);
                $this->fail('pay() did not throw.');
            } catch (Exception $e) {
                $this->assertSame('PayHere Payment Error: The PayHere Merchant ID or Merchant Secret is missing.', $e->getMessage());
            }

            $this->assert_logged('error', 'could not start the payment of order 7');
        }

        $this->assertSame(0, $this->count_order_calls('set_payment_metadata'));
    }

    public function test_pay_fails_when_the_gateway_is_disabled(): void
    {
        try {
            $this->make_provider(null, false)->pay($this->order);
            $this->fail('pay() did not throw.');
        } catch (Exception $e) {
            $this->assertSame('PayHere Payment Error: PayHere is not enabled.', $e->getMessage());
        }

        $this->assert_logged('error', 'PayHere is not enabled');
        $this->assertSame([], $this->order_calls);
    }

    public function test_pay_fails_for_a_currency_that_payhere_does_not_publish(): void
    {
        $this->order->currency_code = 'JPY';

        try {
            $this->make_provider()->pay($this->order);
            $this->fail('pay() did not throw.');
        } catch (Exception $e) {
            $this->assertStringStartsWith('PayHere Payment Error:', $e->getMessage());
        }

        $this->assert_logged('error', 'could not start the payment of order 7');
        $this->assertSame([], $this->order_calls);
    }

    public function test_pay_does_not_return_a_form_when_the_attempt_cannot_be_stored(): void
    {
        $this->fail_on = 'set_payment_metadata';

        try {
            $this->make_provider()->pay($this->order);
            $this->fail('pay() did not throw.');
        } catch (Exception $e) {
            $this->assertStringStartsWith('PayHere Payment Error:', $e->getMessage());
        }

        $this->assert_logged('error', 'could not start the payment of order 7');
    }

    // 3. Notification: proof and lookup.

    public function test_a_valid_success_notification_pays_the_order_once(): void
    {
        $this->assertTrue($this->notify());

        $this->assertSame(PaymentStatus::PAID, $this->order->payment_status);
        $this->assertSame(static::PAYMENT_ID, $this->order->payment_transaction_id);
        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
        $this->assertSame([7], $this->locked_orders);
        $this->assertSame(['transaction', 'commit'], $this->db_calls_summary());
        $this->assertSame([], $this->client_calls);
    }

    public function test_the_webhook_reads_the_posted_values(): void
    {
        $_POST = $this->notification();

        $this->assertTrue($this->make_provider()->webhook());
        $this->assertSame(PaymentStatus::PAID, $this->order->payment_status);
    }

    public function test_settlement_merges_the_metadata_and_never_stores_card_data(): void
    {
        $this->notify(['card_holder_name' => 'JANE SMITH', 'card_no' => '************4564', 'card_expiry' => '1230', 'method' => 'VISA']);

        $this->assertSame([
            'order_id' => static::ATTEMPT,
            'amount' => 105050,
            'currency' => 'LKR',
            'sandbox' => true,
            'payment_id' => static::PAYMENT_ID,
            'payhere_amount' => '1050.50',
            'payhere_currency' => 'LKR',
            'status_code' => '2',
            'method' => 'VISA',
        ], $this->order->payment_metadata['gateway']);
        $this->assertStringNotContainsString('4564', wp_json_encode($this->order->payment_metadata));
    }

    public function test_an_amount_with_one_decimal_equals_the_order_total(): void
    {
        $this->assertTrue($this->notify(['payhere_amount' => '1050.5']));

        $this->assertSame(PaymentStatus::PAID, $this->order->payment_status);
    }

    public function test_a_repeat_notification_settles_nothing_twice(): void
    {
        $this->notify();
        $this->notify();

        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
        $this->assertSame(1, $this->count_order_calls('set_transaction_id'));
        $this->assertSame([], $this->logs_of('critical'));
    }

    public function test_a_second_payment_on_a_settled_order_logs_a_double_payment(): void
    {
        $this->notify();
        $this->notify(['payment_id' => '999']);

        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
        $this->assertSame(static::PAYMENT_ID, $this->order->payment_transaction_id);
        $this->assert_logged('critical', 'Check for a double payment');
    }

    public function test_a_wrong_amount_puts_the_order_on_hold_once(): void
    {
        $this->assertTrue($this->notify(['payhere_amount' => '1050.51']));
        $this->assertTrue($this->notify(['payhere_amount' => '1050.51']));

        $this->assertSame(OrderStatus::ON_HOLD_UNPAID, $this->order->order_status);
        $this->assertSame(1, $this->count_order_calls('mark_as_on_hold'));
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
        $this->assertSame(0, $this->count_order_calls('set_transaction_id'));
        $this->assert_logged('critical', 'expected 1050.50 LKR, received 1050.51 LKR');
    }

    public function test_a_wrong_currency_puts_the_order_on_hold(): void
    {
        $this->notify(['payhere_currency' => 'USD']);

        $this->assertSame(OrderStatus::ON_HOLD_UNPAID, $this->order->order_status);
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
        $this->assert_logged('critical', 'received 1050.50 USD');
    }

    public function test_an_amount_that_differs_from_the_stored_amount_puts_the_order_on_hold(): void
    {
        $this->order->payment_metadata = ['gateway' => ['order_id' => static::ATTEMPT, 'amount' => 99999, 'currency' => 'LKR']];

        $this->notify();

        $this->assertSame(OrderStatus::ON_HOLD_UNPAID, $this->order->order_status);
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
    }

    public function test_an_amount_that_is_not_a_number_puts_the_order_on_hold(): void
    {
        $this->notify(['payhere_amount' => 'abc']);

        $this->assertSame(OrderStatus::ON_HOLD_UNPAID, $this->order->order_status);
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
    }

    public function test_a_cancelled_store_order_is_not_paid_and_logs_a_refund_hint(): void
    {
        foreach ([OrderStatus::UNPAID_CANCELLED, OrderStatus::FAILED_CANCELLED] as $status) {
            $this->logs = [];
            $this->order_calls = [];
            $this->order->order_status = $status;

            $this->assertTrue($this->notify());

            $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
            $this->assert_logged('critical', 'Refund it in the PayHere dashboard');
        }
    }

    public function test_a_refunded_order_is_not_changed(): void
    {
        $this->order->payment_status = PaymentStatus::REFUNDED;

        $this->assertTrue($this->notify());

        $this->assertSame([], $this->order_calls);
    }

    public function test_a_success_for_an_older_attempt_changes_nothing_and_logs_critical(): void
    {
        $this->assertTrue($this->notify(['order_id' => '7-112233445566']));

        $this->assertSame([], $this->order_calls);
        $this->assert_logged('critical', 'older attempt of order 7');
    }

    public function test_a_failure_for_an_older_attempt_changes_nothing(): void
    {
        $this->assertTrue($this->notify(['order_id' => '7-112233445566', 'status_code' => '-2']));

        $this->assertSame([], $this->order_calls);
        $this->assertSame([], $this->logs_of('critical'));
    }

    public function test_an_unknown_order_changes_nothing_and_is_acknowledged(): void
    {
        $this->assertTrue($this->notify(['order_id' => '99-aabbccddeeff']));

        $this->assertSame([], $this->order_calls);
        $this->assert_logged('warning', 'no matching order');
    }

    public function test_an_order_id_that_this_store_did_not_make_is_acknowledged_and_ignored(): void
    {
        foreach (['', 'abc', '7', '7-xyz', '7-aabbccddeeff-extra', '../7-aabbccddeeff'] as $order_id) {
            $this->assertTrue($this->notify(['order_id' => $order_id]));
        }

        $this->assertSame([], $this->order_calls);
    }

    public function test_a_bad_signature_changes_nothing_and_answers_an_error(): void
    {
        $_POST = array_merge($this->notification(), ['md5sig' => str_repeat('A', 32)]);

        $this->assertFalse($this->make_provider()->webhook());

        $this->assertSame([], $this->order_calls);
        $this->assert_logged('warning', 'no valid signature');
    }

    public function test_a_missing_signature_changes_nothing_and_answers_an_error(): void
    {
        $data = $this->notification();
        unset($data['md5sig']);

        $this->assertFalse($this->make_provider()->handle_notification($data));
        $this->assertSame([], $this->order_calls);
    }

    public function test_a_tampered_signed_value_fails_the_signature(): void
    {
        foreach (['payhere_amount' => '1.00', 'payhere_currency' => 'USD', 'status_code' => '-2', 'order_id' => '7-ffffffffffff'] as $name => $value) {
            $data = $this->notification();
            $data[$name] = $value;

            $this->assertFalse($this->make_provider()->handle_notification($data));
        }

        $this->assertSame([], $this->order_calls);
    }

    public function test_a_notification_of_another_merchant_changes_nothing_even_when_signed(): void
    {
        $data = $this->notification(['merchant_id' => '999']);
        $data['md5sig'] = PayhereSignature::notification_signature('999', static::ATTEMPT, '1050.50', 'LKR', '2', static::SECRET);

        $this->assertFalse($this->make_provider()->handle_notification($data));
        $this->assertSame([], $this->order_calls);
    }

    public function test_a_store_without_a_secret_trusts_no_notification(): void
    {
        $settings = $this->settings(['merchant_secret' => '']);
        $data = $this->notification();
        $data['md5sig'] = PayhereSignature::notification_signature(static::MERCHANT, static::ATTEMPT, '1050.50', 'LKR', '2', '');

        $this->assertFalse($this->make_provider($settings)->handle_notification($data));
        $this->assertSame([], $this->order_calls);
    }

    public function test_unsigned_fields_are_never_used_for_money(): void
    {
        $this->notify(['payment_id' => static::PAYMENT_ID, 'method' => 'EZCASH', 'status_message' => 'Successfully received', 'captured_amount' => '1.00']);

        $this->assertSame(PaymentStatus::PAID, $this->order->payment_status);
        $this->assertArrayNotHasKey('captured_amount', $this->order->payment_metadata['gateway']);
        $this->assertArrayNotHasKey('status_message', $this->order->payment_metadata['gateway']);
    }

    public function test_a_success_without_a_usable_payment_id_pays_nothing_and_answers_an_error(): void
    {
        foreach (['', 'bad id!', str_repeat('1', 65)] as $payment_id) {
            $this->assertFalse($this->notify(['payment_id' => $payment_id]));
        }

        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
        $this->assert_logged('critical', 'without a usable payment ID');
    }

    public function test_a_settlement_error_rolls_back_and_answers_an_error(): void
    {
        $this->fail_on = 'mark_payment_as_paid';

        $this->assertFalse($this->notify());

        $this->assertSame(['transaction', 'rollback'], $this->db_calls_summary());
        $this->assert_logged('critical', 'did not update');
    }

    // 4. Notification: other statuses.

    public function test_pending_and_cancelled_change_nothing_and_are_acknowledged(): void
    {
        foreach (['0', '-1'] as $status) {
            $this->assertTrue($this->notify(['status_code' => $status]), wp_json_encode($this->logs));
        }

        $this->assertSame([], $this->order_calls);
        $this->assertSame(PaymentStatus::UNPAID, $this->order->payment_status);
    }

    public function test_a_failed_notification_fails_an_unpaid_order_once(): void
    {
        $this->assertTrue($this->notify(['status_code' => '-2']));
        $this->assertTrue($this->notify(['status_code' => '-2']));

        $this->assertSame(PaymentStatus::FAILED, $this->order->payment_status);
        $this->assertSame(1, $this->count_order_calls('mark_payment_as_failed'));
        $this->assertSame(['transaction', 'commit'], $this->db_calls_summary());
    }

    public function test_a_failed_notification_never_changes_a_paid_refunded_or_cancelled_order(): void
    {
        $cases = [
            [PaymentStatus::PAID, OrderStatus::PENDING],
            [PaymentStatus::REFUNDING, OrderStatus::PENDING],
            [PaymentStatus::REFUNDED, OrderStatus::PENDING],
            [PaymentStatus::UNPAID, OrderStatus::UNPAID_CANCELLED],
            [PaymentStatus::FAILED, OrderStatus::FAILED_CANCELLED],
        ];

        foreach ($cases as [$payment_status, $order_status]) {
            $this->order->payment_status = $payment_status;
            $this->order->order_status = $order_status;

            $this->assertTrue($this->notify(['status_code' => '-2']));
        }

        $this->assertSame(0, $this->count_order_calls('mark_payment_as_failed'));
    }

    public function test_a_failed_try_then_a_good_one_ends_paid(): void
    {
        $this->notify(['status_code' => '-2']);
        $this->assertSame(PaymentStatus::FAILED, $this->order->payment_status);

        $this->assertTrue($this->notify());

        $this->assertSame(PaymentStatus::PAID, $this->order->payment_status);
        $this->assertSame(static::PAYMENT_ID, $this->order->payment_transaction_id);
    }

    public function test_a_chargeback_changes_nothing_and_logs_critical(): void
    {
        $this->order->payment_status = PaymentStatus::PAID;

        $this->assertTrue($this->notify(['status_code' => '-3']));

        $this->assertSame([], $this->order_calls);
        $this->assert_logged('critical', 'chargeback');
    }

    public function test_an_unknown_status_is_acknowledged_with_a_warning(): void
    {
        $this->assertTrue($this->notify(['status_code' => '7']));

        $this->assertSame([], $this->order_calls);
        $this->assert_logged('warning', 'unknown status 7');
    }

    // 5. Browser return.

    public function test_a_success_return_goes_to_the_success_page_and_changes_nothing(): void
    {
        $response = $this->return_of('success');

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame([], $this->order_calls);
        $this->assertSame([], $this->client_calls);
        $this->assertSame(PaymentStatus::UNPAID, $this->order->payment_status);
    }

    public function test_a_cancel_return_goes_to_the_failed_page_and_changes_nothing(): void
    {
        $this->assert_redirect($this->return_of('cancel'), static::FAILED_URL);
        $this->assertSame([], $this->order_calls);
    }

    public function test_the_return_with_no_marker_is_left_to_the_core_route(): void
    {
        $_GET = [PayhereConstant::ORDER_ARGUMENT => static::UUID];

        $this->assertNull($this->make_provider()->handle_return(new Request()));
    }

    public function test_an_unknown_marker_an_unknown_order_and_a_missing_order_go_home(): void
    {
        $this->assert_redirect($this->return_of('paid'), static::HOME_URL);
        $this->assert_redirect($this->return_of('success', 'no-such-order'), static::HOME_URL);
        $this->assert_redirect($this->return_of('success', ''), static::HOME_URL);
        $this->assertSame([], $this->order_calls);
    }

    public function test_a_return_for_an_order_of_another_gateway_goes_home(): void
    {
        $this->order->payment_provider = 'stripe';

        $this->assert_redirect($this->return_of('success'), static::HOME_URL);
    }

    public function test_an_error_during_the_return_is_logged_and_goes_home(): void
    {
        $this->fail_on = 'find_by_uuid';

        $this->assert_redirect($this->return_of('success'), static::HOME_URL);
        $this->assert_logged('critical', 'browser return failed');
    }

    // 6. Refunds.

    public function test_a_full_refund_sends_no_amount_and_stays_pending(): void
    {
        $order = $this->paid_order();
        $refund = $this->make_refund(105050);
        $this->recorded_refunds = [$refund];
        $this->respond('refund_payment', ['status' => 1, 'msg' => 'Successfully processed the refund', 'data' => 560034010257]);

        $this->assertTrue($this->make_provider()->refund($order, $refund));

        $this->assertSame([['refund_payment', [static::PAYMENT_ID, 'Damaged item', null]]], $this->client_calls);
        $this->assertSame([[static::APP_ID, static::APP_SECRET, true]], $this->made_clients);
        $this->assertSame([['refund_id' => '560034010257']], $this->refund_updates);
        $this->assertSame([[7, 1, 0, 60]], $this->scheduled_refund_checks);
        $this->assertSame(0, $this->count_order_calls('update_refund'));
    }

    public function test_a_partial_refund_sends_the_amount_as_text(): void
    {
        $order = $this->paid_order();
        $refund = $this->make_refund(10050);
        $this->recorded_refunds = [$refund];
        $this->respond('refund_payment', ['status' => 1, 'data' => 5]);

        $this->make_provider()->refund($order, $refund);

        $this->assertSame([static::PAYMENT_ID, 'Damaged item', '100.50'], $this->client_calls[0][1]);
        $this->assertSame([[7, 1, 0, 60]], $this->scheduled_refund_checks);
    }

    public function test_the_whole_total_after_an_earlier_refund_is_sent_as_an_amount(): void
    {
        $order = $this->paid_order();
        $refund = $this->make_refund(105050, 2);
        $this->recorded_refunds = [$this->make_refund(100, 1), $refund];
        $this->respond('refund_payment', ['status' => 1, 'data' => 5]);

        $this->make_provider()->refund($order, $refund);

        $this->assertSame('1050.50', $this->client_calls[0][1][2]);
    }

    public function test_the_description_falls_back_to_the_order_number_and_is_cut(): void
    {
        $order = $this->paid_order();
        $this->respond('refund_payment', ['status' => 1, 'data' => 5]);

        $refund = $this->make_refund(105050);
        $refund->reason = '';
        $this->recorded_refunds = [$refund];
        $this->make_provider()->refund($order, $refund);

        $this->assertSame('Refund of order #1007', $this->client_calls[0][1][1]);

        $this->client_calls = [];
        $long = $this->make_refund(105050);
        $long->reason = str_repeat('é', 150);
        $this->recorded_refunds = [$long];
        $this->make_provider()->refund($order, $long);

        $this->assertSame(100, mb_strlen($this->client_calls[0][1][1]));
    }

    public function test_a_refund_without_a_payment_id_is_refused_without_a_call(): void
    {
        $order = $this->paid_order();
        $order->payment_transaction_id = null;

        $this->assert_refund_refused($order, 'This order has no PayHere payment to refund. Refund it in the PayHere dashboard.');
    }

    /**
     * @dataProvider wallet_methods
     */
    public function test_a_wallet_payment_is_refused_without_a_call(string $method): void
    {
        $order = $this->paid_order();
        $order->payment_metadata = ['gateway' => ['order_id' => static::ATTEMPT, 'method' => strtolower($method)]];

        $this->assert_refund_refused($order, 'PayHere refunds only card payments. Refund this payment in the PayHere dashboard or by bank transfer.');
    }

    public function wallet_methods(): array
    {
        return ['eZcash' => ['EZCASH'], 'mCash' => ['MCASH'], 'Genie' => ['GENIE'], 'Vishwa' => ['VISHWA'], 'Frimi' => ['FRIMI']];
    }

    /**
     * @dataProvider other_methods
     */
    public function test_a_method_that_is_not_a_documented_wallet_is_sent_to_payhere(string $method): void
    {
        $order = $this->paid_order();
        $order->payment_metadata = ['gateway' => ['order_id' => static::ATTEMPT, 'method' => $method]];
        $this->respond('refund_payment', ['status' => 1, 'data' => 5]);
        $refund = $this->make_refund(105050);
        $this->recorded_refunds = [$refund];

        $this->assertTrue($this->make_provider()->refund($order, $refund));
        $this->assertCount(1, $this->client_calls);
    }

    public function other_methods(): array
    {
        return ['visa' => ['VISA'], 'master' => ['MASTER'], 'amex' => ['AMEX'], 'payapp' => ['PAYAPP'], 'hnb' => ['HNB'], 'none' => ['']];
    }

    /**
     * @dataProvider missing_app_credentials
     */
    public function test_a_refund_without_app_credentials_is_refused_without_a_call(array $overrides): void
    {
        $provider = $this->make_provider($this->settings($overrides));
        $order = $this->paid_order();

        try {
            $provider->refund($order, $this->make_refund(105050));
            $this->fail('refund() did not throw.');
        } catch (Exception $e) {
            $this->assertStringContainsString('The PayHere App ID and App Secret are missing', $e->getMessage());
            $this->assertStringContainsString('PayHere dashboard', $e->getMessage());
        }

        $this->assertSame([], $this->client_calls);
        $this->assertSame([], $this->refund_updates);
        $this->assertSame([], $this->scheduled_refund_checks);
    }

    public function missing_app_credentials(): array
    {
        return ['no app id' => [['app_id' => '']], 'no app secret' => [['app_secret' => '']], 'neither' => [['app_id' => '', 'app_secret' => '']]];
    }

    public function test_a_refused_refund_throws_the_payhere_message_and_leaves_no_check(): void
    {
        $this->respond('refund_payment', new PayhereRejectedException('Error processing refund'));

        try {
            $this->make_provider()->refund($this->paid_order(), $this->make_refund(105050));
            $this->fail('refund() did not throw.');
        } catch (Exception $e) {
            $this->assertSame('PayHere Refund Error: Error processing refund', $e->getMessage());
        }

        $this->assertSame([], $this->refund_updates);
        $this->assertSame([], $this->scheduled_refund_checks);
    }

    public function test_an_unknown_full_refund_is_accepted_when_the_payment_shows_a_refund(): void
    {
        foreach (['REFUND REQUESTED', 'REFUND PROCESSING', 'REFUNDED'] as $status) {
            $this->client_calls = [];
            $this->refund_updates = [];
            $this->scheduled_refund_checks = [];
            $this->answers = [];
            $this->respond('refund_payment', new PayhereUnknownResultException('no result'));
            $this->respond('search_payments', [['payment_id' => (int) static::PAYMENT_ID, 'status' => $status]]);

            $this->assertTrue($this->make_provider()->refund($this->paid_order(), $this->make_refund(105050)));

            $this->assertSame([['refund_payment', [static::PAYMENT_ID, 'Damaged item', null]], ['search_payments', [static::ATTEMPT]]], $this->client_calls);
            $this->assertSame([], $this->refund_updates);
            $this->assertSame([[7, 1, 0, 60]], $this->scheduled_refund_checks);
        }
    }

    /**
     * @dataProvider unconfirmed_payments
     */
    public function test_an_unknown_full_refund_with_no_sign_of_a_refund_throws(array $payments): void
    {
        $this->respond('refund_payment', new PayhereUnknownResultException('no result'));
        $this->respond('search_payments', $payments);

        try {
            $this->make_provider()->refund($this->paid_order(), $this->make_refund(105050));
            $this->fail('refund() did not throw.');
        } catch (Exception $e) {
            $this->assertSame('PayHere did not confirm the refund. Check the PayHere dashboard before you try again.', $e->getMessage());
        }

        $this->assertSame([], $this->scheduled_refund_checks);
    }

    public function unconfirmed_payments(): array
    {
        return [
            'still received' => [[['payment_id' => 320025071278, 'status' => 'RECEIVED']]],
            'another payment' => [[['payment_id' => 1, 'status' => 'REFUNDED']]],
            'no payment' => [[]],
        ];
    }

    public function test_an_unknown_full_refund_throws_when_the_status_read_fails_too(): void
    {
        $this->respond('refund_payment', new PayhereUnknownResultException('no result'));
        $this->respond('search_payments', new PayhereUnknownResultException('no result'));

        $this->expectExceptionMessage('PayHere did not confirm the refund.');

        $this->make_provider()->refund($this->paid_order(), $this->make_refund(105050));
    }

    public function test_an_unknown_partial_refund_throws_without_reading_the_payment(): void
    {
        $this->respond('refund_payment', new PayhereUnknownResultException('no result'));

        try {
            $this->make_provider()->refund($this->paid_order(), $this->make_refund(10050));
            $this->fail('refund() did not throw.');
        } catch (Exception $e) {
            $this->assertSame('PayHere did not confirm the refund. Check the PayHere dashboard before you try again.', $e->getMessage());
        }

        $this->assertSame([['refund_payment', [static::PAYMENT_ID, 'Damaged item', '100.50']]], $this->client_calls);
        $this->assertSame([], $this->scheduled_refund_checks);
    }

    public function test_a_queue_error_does_not_fail_the_refund(): void
    {
        $this->dispatch_fails = true;
        $this->respond('refund_payment', ['status' => 1, 'data' => 5]);

        $this->assertTrue($this->make_provider()->refund($this->paid_order(), $this->make_refund(105050)));

        $this->assert_logged('error', 'could not schedule a check for refund 1');
    }

    // 7. Refund check.

    public function test_a_refunded_payment_completes_the_refund_once(): void
    {
        $this->seed_pending_refund();
        $this->respond('search_payments', [['payment_id' => 320025071278, 'status' => 'REFUNDED']]);

        $this->make_provider()->run_refund_check(7, 1, 0);

        $this->assertSame([['search_payments', [static::ATTEMPT]]], $this->client_calls);
        $this->assertSame(RefundStatus::COMPLETED, $this->refund_update_status());
        $this->assertSame([], $this->scheduled_refund_checks);
        $this->assertSame(1, $this->count_order_calls('update_refund'));

        $this->recorded_refunds[0]->status = RefundStatus::COMPLETED;
        $this->make_provider()->run_refund_check(7, 1, 1);

        $this->assertSame(1, $this->count_order_calls('update_refund'));
        $this->assertCount(1, $this->client_calls);
    }

    /**
     * @dataProvider open_payment_states
     */
    public function test_an_open_refund_schedules_the_next_check_with_the_right_delay(array $payments, int $check, int $delay): void
    {
        $this->seed_pending_refund();
        $this->respond('search_payments', $payments);

        $this->make_provider()->run_refund_check(7, 1, $check);

        $this->assertSame(0, $this->count_order_calls('update_refund'));
        $this->assertSame([[7, 1, $check + 1, $delay]], $this->scheduled_refund_checks);
    }

    public function open_payment_states(): array
    {
        $payment = fn(string $status) => [['payment_id' => 320025071278, 'status' => $status]];

        return [
            'requested' => [$payment('REFUND REQUESTED'), 0, 3600],
            'processing' => [$payment('REFUND PROCESSING'), 1, 21600],
            'still received' => [$payment('RECEIVED'), 2, 86400],
            'not found' => [[], 3, 259200],
            'another payment' => [[['payment_id' => 5, 'status' => 'REFUNDED']], 4, 604800],
        ];
    }

    public function test_the_payment_id_is_compared_as_text(): void
    {
        $this->seed_pending_refund();
        $this->respond('search_payments', [['payment_id' => '320025071278', 'status' => 'REFUNDED']]);

        $this->make_provider()->run_refund_check(7, 1, 0);

        $this->assertSame(RefundStatus::COMPLETED, $this->refund_update_status());
    }

    public function test_a_chargebacked_payment_logs_critical_and_stops(): void
    {
        $this->seed_pending_refund();
        $this->respond('search_payments', [['payment_id' => 320025071278, 'status' => 'CHARGEBACKED']]);

        $this->make_provider()->run_refund_check(7, 1, 0);

        $this->assertSame(0, $this->count_order_calls('update_refund'));
        $this->assertSame([], $this->scheduled_refund_checks);
        $this->assert_logged('critical', 'chargebacked');
    }

    /**
     * @dataProvider failed_reads
     */
    public function test_an_unclear_or_refused_read_logs_and_tries_again(\Throwable $error): void
    {
        $this->seed_pending_refund();
        $this->respond('search_payments', $error);

        $this->make_provider()->run_refund_check(7, 1, 0);

        $this->assertSame([[7, 1, 1, 3600]], $this->scheduled_refund_checks);
        $this->assert_logged('warning', 'has no result');
    }

    public function failed_reads(): array
    {
        return ['unknown' => [new PayhereUnknownResultException('no result')], 'rejected' => [new PayhereRejectedException('denied')]];
    }

    public function test_the_last_check_logs_a_warning_and_schedules_nothing(): void
    {
        $this->seed_pending_refund();
        $this->respond('search_payments', [['payment_id' => 320025071278, 'status' => 'REFUND PROCESSING']]);

        $this->make_provider()->run_refund_check(7, 1, 5);

        $this->assertSame([], $this->scheduled_refund_checks);
        $this->assert_logged('warning', 'has no final state in the store');
    }

    public function test_the_delays_are_one_minute_then_up_to_seven_days(): void
    {
        $this->assertSame([60, 3600, 21600, 86400, 259200, 604800], PayhereConstant::REFUND_CHECK_DELAYS_SECONDS);
    }

    /**
     * @dataProvider closed_rows
     */
    public function test_a_finished_cancelled_or_missing_refund_makes_no_call(?string $status, bool $has_row): void
    {
        if ($has_row) {
            $this->seed_pending_refund($status);
        }

        $this->make_provider()->run_refund_check(7, 1, 0);

        $this->assertSame([], $this->client_calls);
        $this->assertSame([], $this->scheduled_refund_checks);
    }

    public function closed_rows(): array
    {
        return ['completed' => [RefundStatus::COMPLETED, true], 'cancelled' => [RefundStatus::CANCELLED, true], 'missing' => [null, false]];
    }

    public function test_a_check_for_a_missing_order_or_an_order_without_a_payment_makes_no_call(): void
    {
        $this->seed_pending_refund();

        $this->make_provider()->run_refund_check(99, 1, 0);

        $this->order->payment_transaction_id = null;
        $this->make_provider()->run_refund_check(7, 1, 0);

        $this->assertSame([], $this->client_calls);
        $this->assertSame([], $this->scheduled_refund_checks);
    }

    // Helpers used by the fakes.

    public function client_answer(string $method, array $arguments)
    {
        $this->client_calls[] = [$method, $arguments];

        if (!isset($this->answers[$method])) {
            throw new Exception('No fake answer for ' . $method);
        }

        $answer = count($this->answers[$method]) > 1 ? array_shift($this->answers[$method]) : $this->answers[$method][0];

        if ($answer instanceof \Throwable) {
            throw $answer;
        }

        return $answer;
    }

    public function handle_order_call(string $method, array $arguments)
    {
        if ($method === 'find_by_uuid') {
            if ($method === $this->fail_on) {
                throw new Exception('boom');
            }

            return $arguments[0] === $this->order->uuid ? $this->order : null;
        }

        if ($method === 'get_refund') {
            foreach ($this->recorded_refunds as $refund) {
                if ((int) $refund->id === $arguments[1]) {
                    return $refund;
                }
            }

            return null;
        }

        if ($method === $this->fail_on) {
            throw new Exception('boom');
        }

        $this->order_calls[] = [$method, $arguments];

        if ($method === 'mark_payment_as_paid') {
            $this->order->payment_status = PaymentStatus::PAID;
        }

        if ($method === 'mark_payment_as_failed') {
            $this->order->payment_status = PaymentStatus::FAILED;
        }

        if ($method === 'mark_as_on_hold') {
            $this->order->order_status = OrderStatus::ON_HOLD_UNPAID;
        }

        if ($method === 'set_transaction_id') {
            $this->order->payment_transaction_id = $arguments[1];
        }

        if ($method === 'set_payment_metadata') {
            // The real method replaces the gateway key.
            $this->order->payment_metadata = ['gateway' => json_decode($arguments[1], true)];
        }

        if ($method === 'update_refund') {
            $this->refund_updates[] = $arguments[0];
        }

        return true;
    }

    // Test helpers.

    protected function bind_fakes(): void
    {
        $this->bind_money_dependencies('LKR');

        $test = $this;

        $this->client = new class($test) extends PayhereClient {
            protected $test;

            public function __construct($test)
            {
                $this->test = $test;
            }

            public function search_payments(string $order_id): array
            {
                return $this->test->client_answer('search_payments', [$order_id]);
            }

            public function refund_payment(string $payment_id, string $description, ?string $amount = null): array
            {
                return $this->test->client_answer('refund_payment', [$payment_id, $description, $amount]);
            }
        };

        $log = new class($test) {
            protected $test;

            public function __construct($test)
            {
                $this->test = $test;
            }

            public function __call($level, $arguments)
            {
                $this->test->logs[] = [$level, $arguments[0]];
            }
        };

        $orders = new class($test) {
            protected $test;

            public function __construct($test)
            {
                $this->test = $test;
            }

            public function __call($method, $arguments)
            {
                return $this->test->handle_order_call($method, $arguments);
            }
        };

        $db = new class($test) {
            protected $test;

            public function __construct($test)
            {
                $this->test = $test;
            }

            public function __call($method, $arguments)
            {
                $this->test->db_calls[] = ['begin_transaction' => 'transaction', 'commit' => 'commit', 'rollback' => 'rollback'][$method];
            }
        };

        $container = Container::get_instance();
        $container->instance('app', $container);
        $container->bind('log', fn() => $log);
        $container->bind('db', fn() => $db);
        $container->bind(OrderManager::class, fn() => $orders);
        $container->bind('money', fn() => new MoneyManager());

        $this->set_container_instance($container);

        $site_router = new class {
            public function url($name, $params = [])
            {
                return 'https://shop.test/' . $name;
            }
        };

        $router = new \ReflectionProperty(Route::class, 'site_router');
        $router->setAccessible(true);
        $router->setValue(null, $site_router);
    }

    protected function respond(string $method, $answer): void
    {
        $this->answers[$method][] = $answer;
    }

    /**
     * Get the notification values that PayHere posts for the order, signed with the store's secret.
     *
     * @param array<string, string> $overrides Values to replace before the signature is made.
     * @return array<string, string>
     */
    protected function notification(array $overrides = []): array
    {
        $data = array_merge([
            'merchant_id' => static::MERCHANT,
            'order_id' => static::ATTEMPT,
            'payment_id' => static::PAYMENT_ID,
            'payhere_amount' => '1050.50',
            'payhere_currency' => 'LKR',
            'status_code' => '2',
            'method' => 'VISA',
            'status_message' => 'Successfully received',
        ], $overrides);

        $data['md5sig'] = PayhereSignature::notification_signature($data['merchant_id'], $data['order_id'], $data['payhere_amount'], $data['payhere_currency'], $data['status_code'], static::SECRET);

        return $data;
    }

    protected function notify(array $overrides = []): bool
    {
        return $this->make_provider()->handle_notification($this->notification($overrides));
    }

    protected function return_of(string $type, ?string $uuid = null)
    {
        return $this->make_provider()->handle_browser_return($type, $uuid ?? static::UUID);
    }

    /**
     * Read the hidden inputs of a checkout form.
     *
     * @param string $markup
     * @return array<string, string>
     */
    protected function form_fields(string $markup): array
    {
        $document = new \DOMDocument();
        $document->loadHTML('<?xml encoding="UTF-8">' . $markup, LIBXML_NOERROR | LIBXML_NOWARNING);

        $fields = [];

        foreach ($document->getElementsByTagName('input') as $input) {
            $fields[$input->getAttribute('name')] = $input->getAttribute('value');
        }

        return $fields;
    }

    protected function script_of(string $markup): string
    {
        $this->assertSame(1, preg_match('#<script>(.*)</script>#s', $markup, $matches));

        return $matches[1];
    }

    protected function settings(array $overrides = []): array
    {
        return array_merge([
            'merchant_id' => static::MERCHANT,
            'merchant_secret' => static::SECRET,
            'app_id' => static::APP_ID,
            'app_secret' => static::APP_SECRET,
            'sandbox' => true,
        ], $overrides);
    }

    protected function make_provider(?array $settings = null, bool $enabled = true): Payhere
    {
        $provider = new class($this) extends Payhere {
            protected $test;

            public function __construct($test)
            {
                $this->test = $test;
                $this->id = 'payhere';
                $this->settings_key = 'payhere';
                $this->title = 'PayHere';
                $this->init_admin_fields();
            }

            public function webhook_url()
            {
                return $this->test->webhook_url;
            }

            protected function make_client(string $app_id, string $app_secret, bool $sandbox): PayhereClient
            {
                $this->test->made_clients[] = [$app_id, $app_secret, $sandbox];

                return $this->test->client;
            }

            protected function make_attempt_id(Order $order): string
            {
                return $this->test->attempt_id ?? parent::make_attempt_id($order);
            }

            protected function dispatch_refund_check(int $order_id, int $refund_id, int $check, int $delay): void
            {
                if ($this->test->dispatch_fails) {
                    throw new Exception('queue table is missing');
                }

                $this->test->scheduled_refund_checks[] = [$order_id, $refund_id, $check, $delay];
            }
        };

        $order_service = new class($this) {
            protected $test;

            public function __construct($test)
            {
                $this->test = $test;
            }

            public function lock_order(int $id)
            {
                $this->test->locked_orders[] = $id;
            }

            public function find_order_or_fail(int $id)
            {
                if ($id !== (int) $this->test->order->id) {
                    throw new Exception('Order not found.');
                }

                return $this->test->order;
            }
        };

        $base = \Kirki\Ecommerce\App\Payment\PaymentProvider::class;

        foreach (['settings' => $settings ?? $this->settings(), 'is_enabled' => $enabled, 'order_service' => $order_service] as $name => $value) {
            $property = new \ReflectionProperty($base, $name);
            $property->setAccessible(true);
            $property->setValue($provider, $value);
        }

        return $provider;
    }

    protected function make_order(): Order
    {
        $order = new class($this) extends Order {
            protected $payhere_test;

            public function __construct($test = null)
            {
                parent::__construct();

                $this->payhere_test = $test;
            }

            public function refunds()
            {
                return new class($this->payhere_test) {
                    protected $test;

                    public function __construct($test)
                    {
                        $this->test = $test;
                    }

                    public function get()
                    {
                        return $this->test->recorded_refunds;
                    }
                };
            }
        };

        $order->id = 7;
        $order->uuid = static::UUID;
        $order->order_number = '1007';
        $order->payment_provider = 'payhere';
        $order->payment_status = PaymentStatus::UNPAID;
        $order->order_status = OrderStatus::PENDING;
        $order->currency_code = 'LKR';
        $order->invoiced_total = 105050;
        $order->payment_transaction_id = null;
        $order->billing_first_name = 'Jane';
        $order->billing_last_name = 'Smith';
        $order->billing_email = 'jane@example.com';
        $order->billing_phone = '0771234567';
        $order->billing_address_line1 = 'No. 1, Galle Road';
        $order->billing_address_line2 = 'Apt 4';
        $order->billing_city = 'Colombo';
        $order->billing_country = 'LK';
        $order->shipping_first_name = '';
        $order->shipping_last_name = '';
        $order->shipping_email = '';
        $order->shipping_phone = '';
        $order->shipping_address_line1 = '';
        $order->shipping_address_line2 = '';
        $order->shipping_city = '';
        $order->shipping_country = '';
        $order->customer_first_name = '';
        $order->customer_last_name = '';
        $order->customer_email = '';
        $order->customer_phone = '';
        $order->customer_address_line1 = '';
        $order->customer_address_line2 = '';
        $order->customer_city = '';
        $order->customer_country = '';
        $order->payment_metadata = ['gateway' => [
            'order_id' => static::ATTEMPT,
            'amount' => 105050,
            'currency' => 'LKR',
            'sandbox' => true,
        ]];

        return $order;
    }

    protected function paid_order(): Order
    {
        $this->order->payment_status = PaymentStatus::PAID;
        $this->order->payment_transaction_id = static::PAYMENT_ID;
        $this->order->payment_metadata = ['gateway' => [
            'order_id' => static::ATTEMPT,
            'amount' => 105050,
            'currency' => 'LKR',
            'method' => 'VISA',
            'payment_id' => static::PAYMENT_ID,
        ]];

        return $this->order;
    }

    protected function make_refund(int $minor, int $id = 1): Refund
    {
        $refund = new class($this) extends Refund {
            protected $payhere_test;

            public function __construct($test = null)
            {
                parent::__construct();

                $this->payhere_test = $test;
            }

            public function update(array $attributes = [], array $options = [])
            {
                $this->payhere_test->refund_updates[] = $attributes;

                return true;
            }
        };

        $refund->id = $id;
        $refund->invoiced_amount = $minor;
        $refund->reason = 'Damaged item';

        return $refund;
    }

    protected function seed_pending_refund(string $status = RefundStatus::PENDING): void
    {
        $this->paid_order();

        $refund = $this->make_refund(105050);
        $refund->status = $status;
        $refund->refund_id = '560034010257';
        $refund->order_id = 7;
        $this->recorded_refunds = [$refund];
    }

    protected function refund_update_status(): ?string
    {
        foreach ($this->refund_updates as $update) {
            if (is_object($update) && isset($update->status)) {
                return $update->status;
            }
        }

        return null;
    }

    protected function assert_refund_refused(Order $order, string $message): void
    {
        try {
            $this->make_provider()->refund($order, $this->make_refund(105050));
            $this->fail('refund() did not throw.');
        } catch (Exception $e) {
            $this->assertSame($message, $e->getMessage());
        }

        $this->assertSame([], $this->client_calls);
        $this->assertSame([], $this->refund_updates);
        $this->assertSame([], $this->scheduled_refund_checks);
    }

    protected function set_country_index(?array $index): void
    {
        $property = new \ReflectionProperty(CountryData::class, 'index');
        $property->setAccessible(true);
        $property->setValue(null, $index);
    }

    protected function call(object $object, string $method, array $arguments)
    {
        $reflection = new \ReflectionMethod($object, $method);
        $reflection->setAccessible(true);

        return $reflection->invokeArgs($object, $arguments);
    }

    protected function count_order_calls(string $method): int
    {
        return count(array_filter($this->order_calls, fn($call) => $call[0] === $method));
    }

    protected function db_calls_summary(): array
    {
        return array_values(array_unique($this->db_calls));
    }

    protected function logs_of(string $level): array
    {
        return array_values(array_filter($this->logs, fn($log) => $log[0] === $level));
    }

    protected function assert_logged(string $level, string $text): void
    {
        foreach ($this->logs as $log) {
            if ($log[0] === $level && strpos($log[1], $text) !== false) {
                $this->addToAssertionCount(1);

                return;
            }
        }

        $this->fail(sprintf('No %s log contains "%s". Logs: %s', $level, $text, wp_json_encode($this->logs)));
    }

    protected function assert_redirect($response, string $url): void
    {
        $this->assertSame(303, $response->get_status());
        $this->assertSame($url, $response->get_url());
    }
}
