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
use Kirki\Ecommerce\Framework\Container;
use Kirki\Ecommerce\Framework\Exceptions\ValidationException;
use Kirki\Ecommerce\Framework\Http\Request;
use Kirki\Ecommerce\Framework\Route;
use Kirki\Ecommerce\Payments\Xendit;
use Kirki\Ecommerce\Payments\XenditClient;
use Kirki\Ecommerce\Payments\XenditConstant;
use Kirki\Ecommerce\Payments\XenditRejectedException;
use Kirki\Ecommerce\Payments\XenditUnknownResultException;
use Kirki\Ecommerce\Tests\Unit\TestCase;

foreach (['XenditConstant', 'XenditRejectedException', 'XenditUnknownResultException', 'XenditClient', 'XenditTransactionBuilder', 'Xendit'] as $xendit_class) {
    require_once dirname(__DIR__, 3) . '/payments/kirki-ecommerce-xendit/src/' . $xendit_class . '.php';
}

class XenditTest extends TestCase
{
    const WEBHOOK_URL = 'https://shop.test/wp-json/kirki/payment/webhook/xendit';
    const PLAIN_WEBHOOK_URL = 'https://shop.test/?rest_route=/kirki/payment/webhook/xendit';
    const UUID = 'uuid-1';
    const REFERENCE = '7-a1b2c3d4e5f6';
    const SESSION_ID = 'ps-6762e5d1a2b3c4d5e6f70809';
    const PAYMENT_ID = 'py-1a2b3c4d-5e6f-4a8b-9c0d-1e2f3a4b5c6d';
    const PAYMENT_REQUEST_ID = 'pr-9f8e7d6c-5b4a-4321-8fed-cba987654321';
    const PAGE_URL = 'https://checkout-staging.xendit.co/session/ps-6762e5d1a2b3c4d5e6f70809';
    const REFUND_ID = 'rfd-0a1b2c3d-4e5f-4a6b-8c7d-9e0f1a2b3c4d';
    const REFUND_REFERENCE = '7-r-0123456789abcdef01234567';
    const KEY = 'xnd_development_<a&b>secret';
    const SUCCESS_URL = 'https://shop.test/checkout?order=success&uuid=uuid-1';
    const FAILED_URL = 'https://shop.test/checkout?order=failed&uuid=uuid-1';
    const HOME_URL = 'https://shop.test';

    /** @var XenditClient */
    public $client;

    /** @var array<int, array{0: string, 1: array}> */
    public $client_calls = [];

    /** @var array<string, array<int, mixed>> */
    public $answers = [];

    /** @var string[] */
    public $made_clients = [];

    /** @var string */
    public $webhook_url = self::WEBHOOK_URL;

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

    /** @var \Throwable|null Thrown by the order lookup. */
    public $find_throws = null;

    /** @var array<int, Refund> */
    public $recorded_refunds = [];

    /** @var array<int, array> Updates of a refund row through Refund::update(). */
    public $refund_row_updates = [];

    /** @var array<int, mixed> Payloads of OrderManager::update_refund(). */
    public $refund_updates = [];

    /** @var string */
    public $key_window = '2026121010';

    /** @var int 2026-12-10 10:00:00 UTC. */
    public $now = 1796896800;

    protected function setUp(): void
    {
        parent::setUp();

        $this->order = $this->make_order();
        $this->bind_fakes();
    }

    protected function tearDown(): void
    {
        $router = new \ReflectionProperty(Route::class, 'site_router');
        $router->setAccessible(true);
        $router->setValue(null, null);
        $_GET = [];
        unset($_SERVER['HTTP_X_CALLBACK_TOKEN']);

        parent::tearDown();
    }

    // 1. Provider and settings (tasks 1.4).

    public function test_provider_is_online_with_id_xendit(): void
    {
        $provider = $this->make_provider();

        $this->assertSame('xendit', $provider->id());
        $this->assertFalse($provider->is_offline());
    }

    /**
     * @dataProvider countries
     */
    public function test_country_fixes_one_currency(string $country, string $currency): void
    {
        $provider = $this->make_provider($this->settings(['country' => $country]));

        $this->assertSame([$currency], $provider->supported_currencies());
        $this->assertTrue($provider->supports_currency($currency));
        $this->assertTrue($provider->supports_currency(strtolower($currency)));
        $this->assertFalse($provider->supports_currency('USD'));
    }

    public function countries(): array
    {
        return [
            'Indonesia' => ['ID', 'IDR'],
            'Philippines' => ['PH', 'PHP'],
            'Vietnam' => ['VN', 'VND'],
            'Thailand' => ['TH', 'THB'],
            'Singapore' => ['SG', 'SGD'],
            'Malaysia' => ['MY', 'MYR'],
        ];
    }

    /**
     * @dataProvider missing_countries
     */
    public function test_no_valid_country_declares_no_currency($country): void
    {
        $settings = $this->settings(['country' => $country]);

        if ($country === null) {
            unset($settings['country']);
        }

        $provider = $this->make_provider($settings);

        $this->assertSame([], $provider->supported_currencies());
        $this->assertTrue($provider->supports_currency('PHP'));
    }

    public function missing_countries(): array
    {
        return [
            'missing' => [null],
            'empty' => [''],
            'outside the list' => ['US'],
            'lower case' => ['ph'],
        ];
    }

    public function test_settings_keep_special_characters_in_the_key(): void
    {
        $sanitized = $this->call($this->make_provider(), 'sanitize_settings', [['secret_key' => ' xnd_<a&b> ', 'country' => ' PH ']]);

        $this->assertSame('xnd_<a&b>', $sanitized['secret_key']);
        $this->assertSame('PH', $sanitized['country']);
    }

    public function test_settings_accept_a_partial_save(): void
    {
        $provider = $this->make_provider();

        $this->assertTrue($this->call($provider, 'validate_settings', [['country' => 'PH']]));
        $this->assertTrue($this->call($provider, 'validate_settings', [['secret_key' => 'xnd_1']]));
        $this->assertTrue($this->call($provider, 'validate_settings', [[]]));
        $this->assertTrue($this->call($provider, 'validate_settings', [['secret_key' => 'xnd_1', 'country' => 'MY']]));
    }

    /**
     * @dataProvider invalid_settings
     */
    public function test_settings_refuse_invalid_values(array $settings): void
    {
        $this->expectException(ValidationException::class);

        $this->call($this->make_provider(), 'validate_settings', [$settings]);
    }

    public function invalid_settings(): array
    {
        return [
            'country outside the list' => [['country' => 'US']],
            'country USD-style code' => [['country' => 'XX']],
            'key that is not text' => [['secret_key' => ['a']]],
        ];
    }

    public function test_admin_fields_define_the_key_and_the_country_only(): void
    {
        $fields = array_column($this->make_provider()->admin_fields(), null, 'name');

        $this->assertSame(['secret_key', 'country'], array_keys($fields));
        $this->assertSame('password', $fields['secret_key']['type']);
        $this->assertTrue($fields['secret_key']['required']);
        $this->assertSame('select', $fields['country']['type']);
        $this->assertTrue($fields['country']['required']);
        $this->assertSame(['ID', 'PH', 'VN', 'TH', 'SG', 'MY'], array_column($fields['country']['options'], 'value'));
    }

    public function test_client_is_built_once_with_the_key_only(): void
    {
        $this->respond_session();
        $provider = $this->make_provider();

        $provider->handle_browser_return(static::REFERENCE);
        $provider->handle_browser_return(static::REFERENCE);

        $this->assertSame([static::KEY], $this->made_clients);
    }

    // 2. Starting a payment (tasks 3.3).

    public function test_pay_creates_the_session_and_redirects(): void
    {
        $this->respond_created_session();

        $action = $this->make_provider()->pay($this->order);

        $this->assertSame(PaymentActionType::REDIRECT, $action->type);
        $this->assertSame(static::PAGE_URL, $action->value);
        $this->assertSame([static::KEY], $this->made_clients);

        $payload = $this->created_payload();
        $reference = $payload['reference_id'];

        $this->assertMatchesRegularExpression('/^7-[a-f0-9]{12}$/', $reference);
        $this->assertSame([
            'reference_id' => $reference,
            'session_type' => 'PAY',
            'mode' => 'PAYMENT_LINK',
            'amount' => 10.5,
            'currency' => 'PHP',
            'country' => 'PH',
            'capture_method' => 'AUTOMATIC',
            'description' => 'Order #1007',
            'success_return_url' => static::WEBHOOK_URL . '?xendit_return=success&reference=' . $reference,
            'cancel_return_url' => static::WEBHOOK_URL . '?xendit_return=cancel&reference=' . $reference,
            'expires_at' => '2026-12-11T10:00:00Z',
            'customer' => [
                'type' => 'INDIVIDUAL',
                'reference_id' => 'kirki-' . $reference,
                'email' => 'jane@example.com',
                'mobile_number' => '+639171234567',
                'individual_detail' => ['given_names' => 'Jane', 'surname' => 'Smith'],
            ],
        ], $payload);
        $this->assertSame([
            'reference' => $reference,
            'session_id' => static::SESSION_ID,
            'amount' => 1050,
            'currency' => 'PHP',
        ], $this->order->payment_metadata['gateway']);
    }

    /**
     * @dataProvider amounts
     */
    public function test_pay_sends_the_decimal_amount_at_the_currency_scale(string $country, string $currency, int $minor, float $expected): void
    {
        $this->order->currency_code = $currency;
        $this->order->invoiced_total = $minor;
        $this->respond_created_session();

        $this->make_provider($this->settings(['country' => $country]))->pay($this->order);

        $payload = $this->created_payload();
        $this->assertSame($expected, $payload['amount']);
        $this->assertSame($currency, $payload['currency']);
        $this->assertSame($country, $payload['country']);
        $this->assertSame($minor, $this->order->payment_metadata['gateway']['amount']);
        $this->assertSame($currency, $this->order->payment_metadata['gateway']['currency']);
    }

    public function amounts(): array
    {
        return [
            'PHP 10.50' => ['PH', 'PHP', 1050, 10.5],
            'VND 1500 (no minor unit)' => ['VN', 'VND', 1500, 1500.0],
            'IDR 15000.00' => ['ID', 'IDR', 1500000, 15000.0],
            'THB 19.99' => ['TH', 'THB', 1999, 19.99],
            'SGD 0.01' => ['SG', 'SGD', 1, 0.01],
            'MYR 100.00' => ['MY', 'MYR', 10000, 100.0],
        ];
    }

    public function test_lower_case_order_currency_is_sent_in_upper_case(): void
    {
        $this->order->currency_code = 'php';
        $this->respond_created_session();

        $this->make_provider()->pay($this->order);

        $this->assertSame('PHP', $this->created_payload()['currency']);
        $this->assertSame('PHP', $this->order->payment_metadata['gateway']['currency']);
    }

    public function test_customer_falls_back_to_shipping_then_customer(): void
    {
        foreach (['billing_first_name', 'billing_last_name', 'billing_email', 'billing_phone'] as $field) {
            $this->order->{$field} = '';
        }
        $this->order->shipping_phone = '+65 9123 4567';
        $this->order->customer_email = 'customer@example.com';
        $this->respond_created_session();

        $this->make_provider()->pay($this->order);

        $customer = $this->created_payload()['customer'];
        $this->assertSame('customer@example.com', $customer['email']);
        $this->assertSame('+6591234567', $customer['mobile_number']);
        $this->assertSame(['given_names' => 'John', 'surname' => 'Doe'], $customer['individual_detail']);

        $this->order->shipping_first_name = '';
        $this->order->shipping_last_name = '';
        $this->order->shipping_email = 'ship@example.com';
        $this->order->shipping_phone = '';
        $this->order->customer_first_name = 'Cara';
        $this->order->customer_last_name = 'Lee';
        $this->order->customer_phone = '+60 12-345 6789';

        $this->make_provider()->pay($this->order);

        $customer = $this->client_calls[1][1][0]['customer'];
        $this->assertSame('ship@example.com', $customer['email']);
        $this->assertSame('+60123456789', $customer['mobile_number']);
        $this->assertSame(['given_names' => 'Cara', 'surname' => 'Lee'], $customer['individual_detail']);
    }

    public function test_customer_without_a_name_is_left_out(): void
    {
        foreach (['billing', 'shipping', 'customer'] as $prefix) {
            $this->order->{$prefix . '_first_name'} = ' ';
            $this->order->{$prefix . '_last_name'} = '';
        }
        $this->respond_created_session();

        $this->make_provider()->pay($this->order);

        $this->assertArrayNotHasKey('customer', $this->created_payload());
    }

    /**
     * @dataProvider single_names
     */
    public function test_single_name_goes_to_given_names(string $first, string $last, string $expected): void
    {
        $this->order->billing_first_name = $first;
        $this->order->billing_last_name = $last;
        $this->respond_created_session();

        $this->make_provider()->pay($this->order);

        $this->assertSame(['given_names' => $expected], $this->created_payload()['customer']['individual_detail']);
    }

    public function single_names(): array
    {
        return [
            'first name only' => ['Jane', '', 'Jane'],
            'last name only' => ['', 'Smith', 'Smith'],
        ];
    }

    public function test_customer_without_email_or_phone_keeps_only_the_name(): void
    {
        foreach (['billing', 'shipping', 'customer'] as $prefix) {
            $this->order->{$prefix . '_email'} = '';
            $this->order->{$prefix . '_phone'} = '';
        }
        $this->respond_created_session();

        $this->make_provider()->pay($this->order);

        $customer = $this->created_payload()['customer'];
        $this->assertSame(['type', 'reference_id', 'individual_detail'], array_keys($customer));
    }

    public function test_pay_cuts_the_email_and_the_names(): void
    {
        $this->order->billing_email = str_repeat('a', 60) . '@example.com';
        $this->order->billing_first_name = str_repeat('N', 300);
        $this->order->billing_last_name = str_repeat('S', 300);
        $this->respond_created_session();

        $this->make_provider()->pay($this->order);

        $customer = $this->created_payload()['customer'];
        $this->assertSame(str_repeat('a', 50), $customer['email']);
        $this->assertSame(str_repeat('N', 255), $customer['individual_detail']['given_names']);
        $this->assertSame(str_repeat('S', 255), $customer['individual_detail']['surname']);
    }

    /**
     * @dataProvider phones
     */
    public function test_phone_is_sent_only_in_e164(string $phone, ?string $expected): void
    {
        $this->order->billing_phone = $phone;
        $this->respond_created_session();

        $this->make_provider()->pay($this->order);

        $customer = $this->created_payload()['customer'];

        if ($expected === null) {
            $this->assertArrayNotHasKey('mobile_number', $customer);
        } else {
            $this->assertSame($expected, $customer['mobile_number']);
        }
    }

    public function phones(): array
    {
        return [
            'spaces and dashes' => ['+63 917-123 4567', '+639171234567'],
            'brackets and dots' => ['+1 (555) 123.4567', '+15551234567'],
            'no plus' => ['0917 123 4567', null],
            'leading zero after plus' => ['+0639171234567', null],
            'too short' => ['+63123', null],
            'too long' => ['+6391712345678901', null],
            'letters' => ['+63 917 ABC 4567', null],
        ];
    }

    public function test_pay_makes_a_new_reference_each_time(): void
    {
        $this->respond_created_session();
        $provider = $this->make_provider();

        $provider->pay($this->order);
        $provider->pay($this->order);

        $first = $this->client_calls[0][1][0]['reference_id'];
        $second = $this->client_calls[1][1][0]['reference_id'];
        $this->assertNotSame($first, $second);
        $this->assertSame('kirki-' . $second, $this->client_calls[1][1][0]['customer']['reference_id']);
        $this->assertSame($second, $this->order->payment_metadata['gateway']['reference']);
        $this->assertLessThanOrEqual(64, strlen($second));
    }

    public function test_return_urls_keep_the_route_on_plain_permalinks(): void
    {
        $this->webhook_url = static::PLAIN_WEBHOOK_URL;
        $this->respond_created_session();

        $this->make_provider()->pay($this->order);

        $payload = $this->created_payload();
        $reference = $payload['reference_id'];
        $this->assertSame(static::PLAIN_WEBHOOK_URL . '&xendit_return=success&reference=' . $reference, $payload['success_return_url']);
        $this->assertSame(static::PLAIN_WEBHOOK_URL . '&xendit_return=cancel&reference=' . $reference, $payload['cancel_return_url']);
    }

    public function test_session_expires_24_hours_after_now_in_utc(): void
    {
        $this->now = 1798761599; // 2026-12-31 23:59:59 UTC.
        $this->respond_created_session();

        $this->make_provider()->pay($this->order);

        $this->assertSame('2027-01-01T23:59:59Z', $this->created_payload()['expires_at']);
    }

    /**
     * @dataProvider failed_creates
     */
    public function test_pay_fails_when_the_create_fails($answer, string $message): void
    {
        $this->respond('create_session', $answer);

        try {
            $this->make_provider()->pay($this->order);
            $this->fail('pay() did not throw.');
        } catch (Exception $e) {
            $this->assertStringContainsString('Xendit Payment Error', $e->getMessage());
            $this->assertStringContainsString($message, $e->getMessage());
        }

        $this->assertSame(0, $this->count_order_calls('set_payment_metadata'));
        $this->assert_logged('error', 'could not start the payment of order 7: ');
        $this->assert_logged('error', $message);
    }

    public function failed_creates(): array
    {
        return [
            'rejected' => [new XenditRejectedException('Currency is not supported for this country'), 'Currency is not supported for this country'],
            'unknown result' => [new XenditUnknownResultException('Xendit did not give a clear result.'), 'did not give a clear result'],
            'no session id' => [['payment_link_url' => self::PAGE_URL, 'status' => 'ACTIVE'], 'did not return a payment page'],
            'non-https page' => [['payment_session_id' => self::SESSION_ID, 'payment_link_url' => 'http://checkout.xendit.co/x'], 'did not return a payment page'],
            'page that is not a string' => [['payment_session_id' => self::SESSION_ID, 'payment_link_url' => ['https://x']], 'did not return a payment page'],
            'no page' => [['payment_session_id' => self::SESSION_ID], 'did not return a payment page'],
        ];
    }

    /**
     * @dataProvider pay_refusals
     */
    public function test_pay_refuses_and_logs_before_any_call(array $overrides, bool $enabled, string $currency, string $message): void
    {
        $this->order->currency_code = $currency;

        try {
            $this->make_provider($this->settings($overrides), $enabled)->pay($this->order);
            $this->fail('pay() did not throw.');
        } catch (Exception $e) {
            $this->assertStringContainsString('Xendit Payment Error', $e->getMessage());
            $this->assertStringContainsString($message, $e->getMessage());
        }

        $this->assertSame([], $this->client_calls);
        $this->assertSame([], $this->made_clients);
        $this->assertSame([], $this->order_calls);
        $this->assert_logged('error', 'could not start the payment of order 7: ');
        $this->assert_logged('error', $message);
    }

    public function pay_refusals(): array
    {
        return [
            'disabled' => [[], false, 'PHP', 'not enabled'],
            'no key' => [['secret_key' => ''], true, 'PHP', 'secret key is missing'],
            'key that is not text' => [['secret_key' => ['a']], true, 'PHP', 'secret key is missing'],
            'no country' => [['country' => ''], true, 'PHP', 'Select the country of your Xendit account'],
            'country outside the list' => [['country' => 'US'], true, 'PHP', 'Select the country of your Xendit account'],
            'wrong currency for the country' => [[], true, 'USD', 'is not available in USD'],
            'currency of another country' => [['country' => 'ID'], true, 'PHP', 'is not available in PHP'],
        ];
    }

    // 3. Confirmation and settlement (tasks 4.3).

    public function test_completed_matching_session_is_paid_with_the_payment_id(): void
    {
        $this->respond_session();

        $response = $this->make_provider()->handle_browser_return(static::REFERENCE);

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame([['get_session', [static::SESSION_ID]]], $this->client_calls);
        $this->assertSame(['transaction', 'commit'], $this->db_calls_summary());
        $this->assertSame([7], $this->locked_orders);
        $this->assertSame([['set_transaction_id', [7, static::PAYMENT_ID]]], $this->calls_of('set_transaction_id'));
        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
        $this->assertSame(0, $this->count_order_calls('mark_as_on_hold'));
        $this->assertSame([], $this->logs_of('critical'));
    }

    public function test_settlement_merges_safe_fields_into_the_metadata(): void
    {
        $this->store_gateway(['extra' => 'kept']);
        $this->respond_session();

        $this->make_provider()->handle_browser_return(static::REFERENCE);

        $this->assertSame([
            'reference' => static::REFERENCE,
            'session_id' => static::SESSION_ID,
            'amount' => 1050,
            'currency' => 'PHP',
            'extra' => 'kept',
            'status' => 'COMPLETED',
            'payment_id' => static::PAYMENT_ID,
            'payment_request_id' => static::PAYMENT_REQUEST_ID,
            'paid_amount' => '10.5',
            'paid_currency' => 'PHP',
        ], $this->order->payment_metadata['gateway']);
    }

    public function test_session_without_a_reference_echo_is_still_the_attempt(): void
    {
        $this->respond_session([], ['reference_id']);

        $this->make_provider()->handle_browser_return(static::REFERENCE);

        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
    }

    /**
     * @dataProvider matching_amounts
     */
    public function test_equal_amount_in_another_form_is_paid(array $overrides): void
    {
        $this->respond_session($overrides);

        $this->make_provider()->handle_browser_return(static::REFERENCE);

        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
    }

    public function matching_amounts(): array
    {
        return [
            'decimal string' => [['amount' => '10.50']],
            'lower case currency' => [['currency' => 'php']],
        ];
    }

    public function test_vnd_session_is_paid_for_the_whole_amount(): void
    {
        $this->order->currency_code = 'VND';
        $this->order->invoiced_total = 1500;
        $this->store_gateway(['amount' => 1500, 'currency' => 'VND']);
        $this->respond_session(['amount' => 1500, 'currency' => 'VND']);

        $this->make_provider($this->settings(['country' => 'VN']))->handle_browser_return(static::REFERENCE);

        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
    }

    /**
     * @dataProvider mismatched_sessions
     */
    public function test_amount_or_currency_mismatch_holds_once_and_goes_to_the_success_page(array $overrides, string $received): void
    {
        $this->respond_session($overrides);
        $provider = $this->make_provider();

        $response = $provider->handle_browser_return(static::REFERENCE);
        $provider->handle_browser_return(static::REFERENCE);

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
        $this->assertSame(0, $this->count_order_calls('set_transaction_id'));
        $this->assertSame(1, $this->count_order_calls('mark_as_on_hold'));
        $this->assert_logged('critical', 'expected 10.5 PHP, received ' . $received);
        $this->assertSame([], $this->logs_of('error'));
    }

    public function mismatched_sessions(): array
    {
        return [
            'smaller amount' => [['amount' => 10], '10 PHP'],
            'minor units sent back' => [['amount' => 1050], '1050 PHP'],
            'other currency' => [['currency' => 'IDR'], '10.5 IDR'],
        ];
    }

    public function test_session_without_an_amount_uses_the_stored_values(): void
    {
        $this->respond_session([], ['amount', 'currency']);

        $response = $this->make_provider()->handle_browser_return(static::REFERENCE);

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
        $this->assertSame('', $this->order->payment_metadata['gateway']['paid_amount']);
    }

    /**
     * @dataProvider mismatched_stored_values
     */
    public function test_session_without_an_amount_holds_when_the_stored_values_differ(array $stored, array $without): void
    {
        $this->store_gateway($stored);
        $this->respond_session([], $without);

        $response = $this->make_provider()->handle_browser_return(static::REFERENCE);

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
        $this->assertSame(1, $this->count_order_calls('mark_as_on_hold'));
        $this->assert_logged('critical', 'does not match order 7');
    }

    public function mismatched_stored_values(): array
    {
        return [
            'stored amount differs' => [['amount' => 1000], ['amount']],
            'stored amount as a string' => [['amount' => '1050'], ['amount']],
            'stored currency differs' => [['currency' => 'IDR'], ['currency']],
        ];
    }

    /**
     * @dataProvider other_sessions
     */
    public function test_session_that_is_not_the_attempt_changes_nothing(array $overrides): void
    {
        $this->respond_session($overrides);

        $response = $this->make_provider()->handle_browser_return(static::REFERENCE);

        $this->assert_redirect($response, static::FAILED_URL);
        $this->assertSame([], $this->order_calls);
        $this->assertSame([], $this->db_calls);
        $this->assert_logged('warning', 'is not the session of the latest attempt of order 7');
    }

    public function other_sessions(): array
    {
        return [
            'another session id' => [['payment_session_id' => 'ps-000000000000000000000000']],
            'no session id' => [['payment_session_id' => '']],
            'reference of another attempt' => [['reference_id' => '7-ffffffffffff']],
        ];
    }

    public function test_repeat_on_a_paid_order_is_already_paid(): void
    {
        $this->respond_session();
        $provider = $this->make_provider();

        $provider->handle_browser_return(static::REFERENCE);
        $response = $provider->handle_browser_return(static::REFERENCE);

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
        $this->assertSame(1, $this->count_order_calls('set_transaction_id'));
        $this->assertSame([], $this->logs_of('critical'));
    }

    public function test_another_transaction_id_on_a_paid_order_is_logged(): void
    {
        $this->prepare_paid_order();
        $this->order->payment_transaction_id = 'py-other';
        $this->respond_session();

        $response = $this->make_provider()->handle_browser_return(static::REFERENCE);

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame([], $this->order_calls);
        $this->assert_logged('critical', 'Check for a double payment');
    }

    /**
     * @dataProvider settled_statuses
     */
    public function test_refunding_or_refunded_order_is_already_paid(string $status): void
    {
        $this->prepare_paid_order();
        $this->order->payment_status = $status;
        $this->respond_session();

        $response = $this->make_provider()->handle_browser_return(static::REFERENCE);

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame([], $this->order_calls);
        $this->assertSame([], $this->logs_of('critical'));
    }

    public function settled_statuses(): array
    {
        return [
            'paid' => [PaymentStatus::PAID],
            'partially refunded' => [PaymentStatus::PARTIALLY_REFUNDED],
            'refunding' => [PaymentStatus::REFUNDING],
            'refunded' => [PaymentStatus::REFUNDED],
        ];
    }

    /**
     * @dataProvider cancelled_statuses
     */
    public function test_completed_session_for_a_cancelled_order_is_not_paid(string $status): void
    {
        $this->order->order_status = $status;
        $this->respond_session();

        $response = $this->make_provider()->handle_browser_return(static::REFERENCE);

        $this->assert_redirect($response, static::FAILED_URL);
        $this->assertSame([], $this->order_calls);
        $this->assert_logged('critical', 'order 7 is cancelled. Refund it in the Xendit dashboard');
    }

    public function cancelled_statuses(): array
    {
        return [
            'unpaid cancelled' => [OrderStatus::UNPAID_CANCELLED],
            'failed cancelled' => [OrderStatus::FAILED_CANCELLED],
        ];
    }

    /**
     * Design change from design.md Decision 9: a COMPLETED session with no valid payment ID
     * holds the order (money moved) and shows the success page, instead of NOT_CONFIRMED.
     *
     * @dataProvider missing_payment_ids
     */
    public function test_completed_session_without_a_payment_id_holds_once(array $overrides, array $without): void
    {
        $this->respond_session($overrides, $without);
        $provider = $this->make_provider();

        $response = $provider->handle_browser_return(static::REFERENCE);
        $provider->handle_browser_return(static::REFERENCE);

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
        $this->assertSame(0, $this->count_order_calls('set_transaction_id'));
        $this->assertSame(1, $this->count_order_calls('mark_as_on_hold'));
        $this->assert_logged('critical', 'is completed for order 7 but has no payment ID. The order is on hold');
        $this->assertSame(XenditConstant::OUTCOME_HELD, $this->call($this->make_provider(), 'confirm', [$this->order, $this->session($overrides, $without)]));
    }

    public function missing_payment_ids(): array
    {
        return [
            'missing' => [[], ['payment_id']],
            'empty' => [['payment_id' => ''], []],
            'payment request id instead' => [['payment_id' => 'pr-1234'], []],
        ];
    }

    public function test_settlement_error_rolls_back_and_is_unknown(): void
    {
        $this->respond_session();
        $this->fail_on = 'mark_payment_as_paid';

        $response = $this->make_provider()->handle_browser_return(static::REFERENCE);

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame(['transaction', 'rollback'], $this->db_calls_summary());
        $this->assert_logged('critical', 'did not update');
        $this->assert_logged('critical', 'order 7 has no confirmed result');
    }

    public function test_active_session_changes_nothing(): void
    {
        $this->respond_session(['status' => 'ACTIVE'], ['payment_id', 'payment_request_id']);

        $response = $this->make_provider()->handle_browser_return(static::REFERENCE);

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame([], $this->order_calls);
        $this->assertSame([], $this->db_calls);
    }

    public function test_expired_session_fails_the_payment(): void
    {
        $this->respond_session(['status' => 'EXPIRED'], ['payment_id', 'payment_request_id']);

        $response = $this->make_provider()->handle_browser_return(static::REFERENCE);

        $this->assert_redirect($response, static::FAILED_URL);
        $this->assertSame([['mark_payment_as_failed', [7]]], $this->order_calls);
        $this->assertSame([7], $this->locked_orders);
        $this->assertSame(['transaction', 'commit'], $this->db_calls_summary());
    }

    public function test_expired_session_on_a_paid_order_keeps_it_paid(): void
    {
        $this->prepare_paid_order();
        $this->respond_session(['status' => 'EXPIRED']);

        $response = $this->make_provider()->handle_browser_return(static::REFERENCE);

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_failed'));
        $this->assertSame(['transaction', 'commit'], $this->db_calls_summary());
    }

    public function test_failed_update_of_an_expired_session_rolls_back(): void
    {
        $this->respond_session(['status' => 'EXPIRED']);
        $this->fail_on = 'mark_payment_as_failed';

        $response = $this->make_provider()->handle_browser_return(static::REFERENCE);

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame(['transaction', 'rollback'], $this->db_calls_summary());
        $this->assert_logged('critical', 'could not mark order 7 as failed');
    }

    /**
     * @dataProvider unexpected_statuses
     */
    public function test_unexpected_status_is_not_confirmed(string $status): void
    {
        $this->respond_session(['status' => $status]);

        $response = $this->make_provider()->handle_browser_return(static::REFERENCE);

        $this->assert_redirect($response, static::FAILED_URL);
        $this->assertSame([], $this->order_calls);
        $this->assertSame([], $this->db_calls);
        $this->assert_logged('warning', 'has the status ' . $status);
    }

    public function unexpected_statuses(): array
    {
        return [
            'canceled' => ['CANCELED'],
            'lower case completed' => ['completed'],
        ];
    }

    // 4. Customer return (tasks 5.3).

    public function test_paid_return_goes_to_the_success_page(): void
    {
        $this->respond_session();

        $this->assert_redirect($this->make_provider()->handle_browser_return(static::REFERENCE, 'success'), static::SUCCESS_URL);
    }

    public function test_cancel_return_of_a_paid_session_settles_and_goes_to_the_success_page(): void
    {
        $this->respond_session();

        $this->assert_redirect($this->make_provider()->handle_browser_return(static::REFERENCE, 'cancel'), static::SUCCESS_URL);
        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
    }

    /**
     * @dataProvider active_returns
     */
    public function test_active_session_page_follows_the_return_argument(string $kind, string $url): void
    {
        $this->respond_session(['status' => 'ACTIVE'], ['payment_id']);

        $this->assert_redirect($this->make_provider()->handle_browser_return(static::REFERENCE, $kind), $url);
        $this->assertSame([], $this->order_calls);
        $this->assertSame([['get_session', [static::SESSION_ID]]], $this->client_calls);
    }

    public function active_returns(): array
    {
        return [
            'success argument' => ['success', self::SUCCESS_URL],
            'cancel argument' => ['cancel', self::FAILED_URL],
        ];
    }

    /**
     * @dataProvider return_kinds
     */
    public function test_expired_return_goes_to_the_failed_page(string $kind): void
    {
        $this->respond_session(['status' => 'EXPIRED'], ['payment_id']);

        $this->assert_redirect($this->make_provider()->handle_browser_return(static::REFERENCE, $kind), static::FAILED_URL);
        $this->assertSame(1, $this->count_order_calls('mark_payment_as_failed'));
    }

    public function return_kinds(): array
    {
        return [
            'success' => ['success'],
            'cancel' => ['cancel'],
        ];
    }

    public function test_return_with_an_unknown_reference_goes_home_without_a_call(): void
    {
        $provider = $this->make_provider();

        foreach (['', '7-ffffffffffff', '8-a1b2c3d4e5f6', '7-a1b2c3d4e5f6x', '7-A1B2C3D4E5F6', static::REFUND_REFERENCE] as $reference) {
            $this->assert_redirect($provider->handle_browser_return($reference), static::HOME_URL);
        }

        $this->assertSame([], $this->client_calls);
        $this->assertSame([], $this->made_clients);
        $this->assertSame([], $this->order_calls);
    }

    public function test_return_for_an_order_without_a_stored_reference_goes_home(): void
    {
        $this->order->payment_metadata = [];

        $this->assert_redirect($this->make_provider()->handle_browser_return(static::REFERENCE), static::HOME_URL);
        $this->assertSame([], $this->client_calls);
    }

    public function test_return_for_an_order_of_another_provider_goes_home(): void
    {
        $this->order->payment_provider = 'stripe';

        $this->assert_redirect($this->make_provider()->handle_browser_return(static::REFERENCE), static::HOME_URL);
        $this->assertSame([], $this->client_calls);
    }

    public function test_return_with_an_unknown_result_goes_to_the_success_page(): void
    {
        $this->respond('get_session:' . static::SESSION_ID, new XenditUnknownResultException('Xendit did not give a clear result.'));

        $response = $this->make_provider()->handle_browser_return(static::REFERENCE);

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame([], $this->order_calls);
        $this->assert_logged('critical', 'order 7 has no confirmed result');
    }

    public function test_return_with_a_rejected_read_goes_to_the_failed_page(): void
    {
        $this->respond('get_session:' . static::SESSION_ID, new XenditRejectedException('Session not found'));

        $response = $this->make_provider()->handle_browser_return(static::REFERENCE);

        $this->assert_redirect($response, static::FAILED_URL);
        $this->assertSame([], $this->order_calls);
        $this->assert_logged('warning', 'cannot be read: Session not found');
    }

    public function test_return_of_a_held_payment_goes_to_the_success_page(): void
    {
        $this->respond_session(['amount' => 1]);

        $this->assert_redirect($this->make_provider()->handle_browser_return(static::REFERENCE), static::SUCCESS_URL);
        $this->assertSame(1, $this->count_order_calls('mark_as_on_hold'));
    }

    /**
     * @dataProvider return_errors
     */
    public function test_any_error_in_the_return_goes_home(\Throwable $error): void
    {
        $this->find_throws = $error;

        $response = $this->make_provider()->handle_browser_return(static::REFERENCE);

        $this->assert_redirect($response, static::HOME_URL);
        $this->assert_logged('critical', 'browser return failed: database is down');
    }

    public function return_errors(): array
    {
        return [
            'error' => [new \Error('database is down')],
            'type error' => [new \TypeError('database is down')],
        ];
    }

    public function test_return_without_a_key_goes_to_the_failed_page_without_a_call(): void
    {
        $this->assert_redirect($this->make_provider($this->settings(['secret_key' => '']))->handle_browser_return(static::REFERENCE), static::FAILED_URL);
        $this->assertSame([], $this->made_clients);
        $this->assertSame([], $this->order_calls);
        $this->assert_logged('warning', 'cannot be read: The Xendit secret key is missing.');
    }

    public function test_handle_return_reads_the_get_request(): void
    {
        $this->respond_session(['status' => 'ACTIVE'], ['payment_id']);
        $_GET = ['xendit_return' => 'cancel', 'reference' => static::REFERENCE];

        $response = $this->make_provider()->handle_return(Request::capture());

        $this->assert_redirect($response, static::FAILED_URL);
        $this->assertSame([['get_session', [static::SESSION_ID]]], $this->client_calls);
    }

    /**
     * @dataProvider foreign_returns
     */
    public function test_handle_return_without_a_known_argument_gives_null(array $query): void
    {
        $_GET = $query;

        $this->assertNull($this->make_provider()->handle_return(Request::capture()));
        $this->assertSame([], $this->client_calls);
    }

    public function foreign_returns(): array
    {
        return [
            'no argument' => [['reference' => self::REFERENCE]],
            'other value' => [['xendit_return' => 'paid', 'reference' => self::REFERENCE]],
        ];
    }

    // 5. Webhook (tasks 5.4).

    public function test_completed_webhook_settles(): void
    {
        $this->respond_session();

        $this->assertTrue($this->make_provider()->handle_notification($this->event_body('payment_session.completed')));

        $this->assertSame([['get_session', [static::SESSION_ID]]], $this->client_calls);
        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
        $this->assertSame([], $this->logs_of('warning'));
    }

    public function test_completed_webhook_after_the_return_settles_once(): void
    {
        $this->respond_session();
        $provider = $this->make_provider();

        $provider->handle_browser_return(static::REFERENCE);
        $this->assertTrue($provider->handle_notification($this->event_body('payment_session.completed')));

        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
    }

    public function test_webhook_api_answer_decides_not_the_event_name(): void
    {
        $this->respond_session(['status' => 'ACTIVE'], ['payment_id']);

        $this->assertTrue($this->make_provider()->handle_notification($this->event_body('payment_session.completed')));

        $this->assertSame([], $this->order_calls);
    }

    public function test_expired_webhook_fails_the_payment(): void
    {
        $this->respond_session(['status' => 'EXPIRED'], ['payment_id']);

        $this->assertTrue($this->make_provider()->handle_notification($this->event_body('payment_session.expired')));
        $this->assertSame([['mark_payment_as_failed', [7]]], $this->order_calls);
    }

    public function test_expired_webhook_on_a_paid_order_keeps_it_paid(): void
    {
        $this->prepare_paid_order();
        $this->respond_session(['status' => 'EXPIRED']);

        $this->assertTrue($this->make_provider()->handle_notification($this->event_body('payment_session.expired')));
        $this->assertSame([], $this->order_calls);
    }

    public function test_held_webhook_is_acknowledged(): void
    {
        $this->respond_session(['amount' => 1]);

        $this->assertTrue($this->make_provider()->handle_notification($this->event_body('payment_session.completed')));
        $this->assertSame(1, $this->count_order_calls('mark_as_on_hold'));
    }

    public function test_other_event_types_are_acknowledged_without_a_call(): void
    {
        $provider = $this->make_provider();

        foreach (['payment.failure', 'payment.capture', 'invoice.paid', 'refund.pending'] as $event) {
            $this->assertTrue($provider->handle_notification($this->event_body($event)));
        }

        $this->assertSame([], $this->client_calls);
        $this->assertSame([], $this->made_clients);
        $this->assertSame([], $this->order_calls);
    }

    /**
     * @dataProvider bodies_without_an_event
     */
    public function test_body_without_an_event_is_acknowledged(string $body): void
    {
        $this->assertTrue($this->make_provider()->handle_notification($body));
        $this->assertSame([], $this->client_calls);
        $this->assert_logged('warning', 'webhook has no event');
    }

    public function bodies_without_an_event(): array
    {
        return [
            'not json' => ['event=payment_session.completed'],
            'empty' => [''],
            'json scalar' => ['"payment_session.completed"'],
            'no event' => ['{"data":{"reference_id":"7-a1b2c3d4e5f6"}}'],
            'event that is not text' => ['{"event":["payment_session.completed"]}'],
        ];
    }

    /**
     * @dataProvider unknown_webhook_references
     */
    public function test_webhook_with_an_unknown_reference_is_acknowledged_without_a_call($reference): void
    {
        $this->assertTrue($this->make_provider()->handle_notification($this->event_body('payment_session.completed', ['reference_id' => $reference])));
        $this->assertSame([], $this->client_calls);
        $this->assertSame([], $this->order_calls);
    }

    public function unknown_webhook_references(): array
    {
        return [
            'older attempt' => ['7-ffffffffffff'],
            'other order' => ['8-a1b2c3d4e5f6'],
            'other integration' => ['INV-2026-0001'],
            'refund-shaped reference' => [self::REFUND_REFERENCE],
            'missing' => [null],
        ];
    }

    public function test_webhook_with_no_data_is_acknowledged_without_a_call(): void
    {
        $this->assertTrue($this->make_provider()->handle_notification('{"event":"payment_session.completed"}'));
        $this->assertSame([], $this->client_calls);
    }

    /**
     * @dataProvider other_payload_sessions
     */
    public function test_webhook_naming_another_session_is_acknowledged_without_a_call($session_id): void
    {
        $this->assertTrue($this->make_provider()->handle_notification($this->event_body('payment_session.completed', ['payment_session_id' => $session_id])));
        $this->assertSame([], $this->client_calls);
        $this->assertSame([], $this->order_calls);
        $this->assert_logged('warning', 'names another session than order 7 stores');
    }

    public function other_payload_sessions(): array
    {
        return [
            'another id' => ['ps-000000000000000000000000'],
            'missing' => [null],
        ];
    }

    public function test_webhook_with_an_unknown_result_asks_for_a_retry(): void
    {
        $this->respond('get_session:' . static::SESSION_ID, new XenditUnknownResultException('Xendit did not give a clear result.'));

        $this->assertFalse($this->make_provider()->handle_notification($this->event_body('payment_session.completed')));
        $this->assertSame([], $this->order_calls);
    }

    public function test_webhook_with_a_failed_update_asks_for_a_retry(): void
    {
        $this->respond_session();
        $this->fail_on = 'mark_payment_as_paid';

        $this->assertFalse($this->make_provider()->handle_notification($this->event_body('payment_session.completed')));
    }

    public function test_webhook_with_a_rejected_read_is_acknowledged(): void
    {
        $this->respond('get_session:' . static::SESSION_ID, new XenditRejectedException('Session not found'));

        $this->assertTrue($this->make_provider()->handle_notification($this->event_body('payment_session.completed')));
        $this->assertSame([], $this->order_calls);
    }

    public function test_wrong_callback_token_changes_nothing_in_the_result(): void
    {
        $this->respond_session();
        $_SERVER['HTTP_X_CALLBACK_TOKEN'] = 'forged-token';
        $body = (string) wp_json_encode(array_merge(json_decode($this->event_body('payment_session.completed'), true), ['x-callback-token' => 'forged-token']));

        $this->assertTrue($this->make_provider()->handle_notification($body));
        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
        $this->assertSame([], $this->logs_of('warning'));
    }

    // 6. Refunds (tasks 7.3).

    /**
     * @dataProvider refund_amounts
     */
    public function test_refund_sends_the_amount_and_stays_pending(string $currency, int $total, int $amount, float $decimal, string $status): void
    {
        $this->order->currency_code = $currency;
        $this->order->invoiced_total = $total;
        $this->prepare_paid_order();
        $refund = $this->make_refund($amount);
        $this->recorded_refunds = [$refund];
        $this->respond('create_refund', $this->xendit_refund(['status' => $status]));

        $this->assertTrue($this->make_provider()->refund($this->order, $refund));

        $reference = '7-r-' . substr(hash('sha256', '7|0|' . $amount . '|2026121010'), 0, 24);
        $this->assertSame([['create_refund', [[
            'reference_id' => $reference,
            'payment_id' => static::PAYMENT_ID,
            'amount' => $decimal,
            'reason' => 'REQUESTED_BY_CUSTOMER',
            'metadata' => ['order_number' => '1007'],
        ]]]], $this->client_calls);
        $this->assertSame([['refund_id' => static::REFUND_ID]], $this->refund_row_updates);
        $this->assertSame([], $this->refund_updates);
        $this->assertSame([], $this->order_calls);
    }

    public function refund_amounts(): array
    {
        return [
            'full PHP, pending' => ['PHP', 1050, 1050, 10.5, 'PENDING'],
            'partial PHP, succeeded' => ['PHP', 1050, 500, 5.0, 'SUCCEEDED'],
            'full VND, pending' => ['VND', 1500, 1500, 1500.0, 'PENDING'],
            'partial VND, succeeded' => ['VND', 1500, 400, 400.0, 'SUCCEEDED'],
        ];
    }

    public function test_refund_reads_the_refund_id_field_when_id_is_missing(): void
    {
        $this->prepare_paid_order();
        $this->respond('create_refund', ['refund_id' => 'rfd-2', 'status' => 'PENDING']);

        $this->make_provider()->refund($this->order, $this->make_refund(500));

        $this->assertSame([['refund_id' => 'rfd-2']], $this->refund_row_updates);
    }

    public function test_failed_refund_throws_the_failure_code(): void
    {
        $this->prepare_paid_order();
        $this->respond('create_refund', $this->xendit_refund(['status' => 'FAILED', 'failure_code' => 'INSUFFICIENT_BALANCE']));

        try {
            $this->make_provider()->refund($this->order, $this->make_refund(500));
            $this->fail('refund() did not throw.');
        } catch (Exception $e) {
            $this->assertStringContainsString('Xendit could not process the refund: INSUFFICIENT_BALANCE', $e->getMessage());
        }

        $this->assertSame([], $this->refund_row_updates);
    }

    /**
     * @dataProvider rejected_refunds
     */
    public function test_rejected_refund_throws_the_xendit_message(string $message): void
    {
        $this->prepare_paid_order();
        $this->respond('create_refund', new XenditRejectedException($message));

        try {
            $this->make_provider()->refund($this->order, $this->make_refund(500));
            $this->fail('refund() did not throw.');
        } catch (Exception $e) {
            $this->assertStringContainsString('Xendit Refund Error: ' . $message, $e->getMessage());
        }

        $this->assertSame([], $this->refund_row_updates);
    }

    public function rejected_refunds(): array
    {
        return [
            '400 partial refund not supported' => ['Partial refund is not supported for this channel'],
            '409 duplicate reference' => ['Refund with this reference_id already exists'],
        ];
    }

    /**
     * @dataProvider unclear_refunds
     */
    public function test_unclear_refund_throws_the_same_hour_message($answer): void
    {
        $this->prepare_paid_order();
        $this->respond('create_refund', $answer);

        try {
            $this->make_provider()->refund($this->order, $this->make_refund(500));
            $this->fail('refund() did not throw.');
        } catch (Exception $e) {
            $this->assertStringContainsString('Xendit did not confirm the refund. Check the Xendit dashboard before you try again.', $e->getMessage());
            $this->assertStringContainsString('same hour', $e->getMessage());
        }

        $this->assertSame([], $this->refund_row_updates);
    }

    public function unclear_refunds(): array
    {
        return [
            'unknown result' => [new XenditUnknownResultException('Xendit did not give a clear result.')],
            'no id' => [['status' => 'PENDING']],
            'id with a slash' => [['id' => 'rfd/1', 'status' => 'PENDING']],
        ];
    }

    public function test_refund_reference_is_the_same_on_a_repeat_in_the_same_hour_only(): void
    {
        $this->prepare_paid_order();
        $this->respond('create_refund', $this->xendit_refund());
        $provider = $this->make_provider();

        $provider->refund($this->order, $this->make_refund(500));
        $provider->refund($this->order, $this->make_refund(500));
        $this->key_window = '2026121011';
        $provider->refund($this->order, $this->make_refund(500));

        $references = array_map(fn($call) => $call[1][0]['reference_id'], $this->client_calls);
        $this->assertSame($references[0], $references[1]);
        $this->assertNotSame($references[0], $references[2]);
        $this->assertMatchesRegularExpression('/^7-r-[a-f0-9]{24}$/', $references[2]);
    }

    public function test_second_partial_refund_gets_a_new_reference(): void
    {
        $this->prepare_paid_order();
        $this->respond('create_refund', $this->xendit_refund());
        $provider = $this->make_provider();

        $provider->refund($this->order, $this->make_refund(500, 1));
        $this->recorded_refunds = [$this->make_refund(500, 1)];
        $provider->refund($this->order, $this->make_refund(500, 2));

        $this->assertNotSame($this->client_calls[0][1][0]['reference_id'], $this->client_calls[1][1][0]['reference_id']);
    }

    public function test_second_try_after_a_failed_refund_sends_the_same_reference(): void
    {
        $this->prepare_paid_order();
        $this->respond('create_refund', $this->xendit_refund());
        $provider = $this->make_provider();

        $provider->refund($this->order, $this->make_refund(500, 1));
        $failed = $this->make_refund(500, 1);
        $failed->status = RefundStatus::FAILED;
        $this->recorded_refunds = [$failed];
        $provider->refund($this->order, $this->make_refund(500, 2));

        $this->assertSame($this->client_calls[0][1][0]['reference_id'], $this->client_calls[1][1][0]['reference_id']);
    }

    public function test_refund_of_another_amount_gets_a_new_reference(): void
    {
        $this->prepare_paid_order();
        $this->respond('create_refund', $this->xendit_refund());
        $provider = $this->make_provider();

        $provider->refund($this->order, $this->make_refund(500));
        $provider->refund($this->order, $this->make_refund(400));

        $this->assertNotSame($this->client_calls[0][1][0]['reference_id'], $this->client_calls[1][1][0]['reference_id']);
    }

    /**
     * @dataProvider missing_transaction_ids
     */
    public function test_refund_without_a_xendit_payment_id_throws_without_a_call(?string $transaction_id): void
    {
        $this->prepare_paid_order();
        $this->order->payment_transaction_id = $transaction_id;

        try {
            $this->make_provider()->refund($this->order, $this->make_refund(500));
            $this->fail('refund() did not throw.');
        } catch (Exception $e) {
            $this->assertStringContainsString('no Xendit payment to refund', $e->getMessage());
        }

        $this->assertSame([], $this->client_calls);
        $this->assertSame([], $this->made_clients);
    }

    public function missing_transaction_ids(): array
    {
        return [
            'missing' => [null],
            'empty' => [''],
            'session id' => [self::SESSION_ID],
            'payment request id' => [self::PAYMENT_REQUEST_ID],
            'other gateway id' => ['pi_3Ab12'],
        ];
    }

    // 7. Refund webhook (tasks 7.4).

    public function test_refund_webhook_completes_a_succeeded_refund(): void
    {
        $this->seed_pending_refund();
        $this->respond_refund(['status' => 'SUCCEEDED']);

        $this->assertTrue($this->make_provider()->handle_notification($this->refund_event_body()));

        $this->assertSame([['get_refund', [static::REFUND_ID]]], $this->client_calls);
        $this->assertSame(RefundStatus::COMPLETED, $this->refund_update_status());
        $this->assertSame(1, $this->recorded_refunds[0]->id);
    }

    public function test_refund_failed_webhook_fails_the_refund_with_a_warning(): void
    {
        $this->seed_pending_refund();
        $this->respond_refund(['status' => 'FAILED', 'failure_code' => 'REFUND_FAILED_BY_CHANNEL']);

        $this->assertTrue($this->make_provider()->handle_notification($this->refund_event_body('refund.failed')));

        $this->assertSame(RefundStatus::FAILED, $this->refund_update_status());
        $this->assert_logged('warning', 'failed refund 1 of order 7: REFUND_FAILED_BY_CHANNEL');
    }

    public function test_api_answer_decides_not_the_refund_event_name(): void
    {
        $this->seed_pending_refund();
        $this->respond_refund(['status' => 'SUCCEEDED']);

        $this->assertTrue($this->make_provider()->handle_notification($this->refund_event_body('refund.failed')));

        $this->assertSame(RefundStatus::COMPLETED, $this->refund_update_status());
    }

    public function test_refund_webhook_of_a_pending_refund_changes_nothing(): void
    {
        $this->seed_pending_refund();
        $this->respond_refund(['status' => 'PENDING']);

        $this->assertTrue($this->make_provider()->handle_notification($this->refund_event_body()));

        $this->assertSame([], $this->refund_updates);
        $this->assertSame([['get_refund', [static::REFUND_ID]]], $this->client_calls);
    }

    public function test_refund_webhook_with_an_unknown_result_asks_for_a_retry(): void
    {
        $this->seed_pending_refund();
        $this->respond('get_refund:' . static::REFUND_ID, new XenditUnknownResultException('Xendit did not give a clear result.'));

        $this->assertFalse($this->make_provider()->handle_notification($this->refund_event_body()));

        $this->assertSame([], $this->refund_updates);
    }

    public function test_refund_webhook_with_a_rejected_read_is_logged_and_acknowledged(): void
    {
        $this->seed_pending_refund();
        $this->respond('get_refund:' . static::REFUND_ID, new XenditRejectedException('Refund not found'));

        $this->assertTrue($this->make_provider()->handle_notification($this->refund_event_body()));

        $this->assertSame([], $this->refund_updates);
        $this->assert_logged('warning', 'of order 7 cannot be read: Refund not found');
    }

    public function test_refund_webhook_makes_no_call_for_a_foreign_row(): void
    {
        $provider = $this->make_provider();

        $this->seed_pending_refund();
        $this->assertTrue($provider->handle_notification($this->refund_event_body('refund.succeeded', '8-r-0123456789abcdef01234567')));
        $this->assertTrue($provider->handle_notification($this->refund_event_body('refund.succeeded', static::REFUND_REFERENCE, 'rfd/../1')));
        $this->assertTrue($provider->handle_notification($this->refund_event_body('refund.succeeded', static::REFUND_REFERENCE, null)));

        $this->order->payment_provider = 'stripe';
        $this->assertTrue($provider->handle_notification($this->refund_event_body()));

        $this->assertSame([], $this->client_calls);
        $this->assertSame([], $this->refund_updates);
    }

    public function test_completed_refund_that_fails_later_becomes_failed(): void
    {
        $this->seed_pending_refund(RefundStatus::COMPLETED);
        $this->respond_refund(['status' => 'FAILED']);

        $this->assertTrue($this->make_provider()->handle_notification($this->refund_event_body('refund.failed')));
        $this->assertSame(RefundStatus::FAILED, $this->refund_update_status());
    }

    public function test_second_refund_webhook_does_not_complete_twice(): void
    {
        $this->seed_pending_refund();
        $this->respond_refund(['status' => 'SUCCEEDED']);
        $provider = $this->make_provider();

        $this->assertTrue($provider->handle_notification($this->refund_event_body()));
        $this->assertTrue($provider->handle_notification($this->refund_event_body()));

        $this->assertCount(1, $this->refund_updates);
        $this->assertSame(RefundStatus::COMPLETED, $this->recorded_refunds[0]->status);
    }

    /**
     * @dataProvider closed_refund_statuses
     */
    public function test_refund_that_succeeds_late_is_completed(string $status): void
    {
        $this->seed_pending_refund($status);
        $this->respond_refund(['status' => 'SUCCEEDED']);

        $this->assertTrue($this->make_provider()->handle_notification($this->refund_event_body()));

        $this->assertSame(RefundStatus::COMPLETED, $this->refund_update_status());
    }

    public function closed_refund_statuses(): array
    {
        return ['cancelled' => [RefundStatus::CANCELLED], 'failed' => [RefundStatus::FAILED]];
    }

    /**
     * @dataProvider dashboard_refunds
     */
    public function test_refund_made_in_the_dashboard_is_recorded(array $overrides, string $reference, bool $is_recorded): void
    {
        $this->prepare_paid_order();
        $this->respond_refund(array_merge(['status' => 'SUCCEEDED'], $overrides));

        $this->assertTrue($this->make_provider()->handle_notification($this->refund_event_body('refund.succeeded', $reference)));

        $this->assertSame($is_recorded ? [['record_gateway_refund', [$this->order, static::REFUND_ID, 500]]] : [], $this->order_calls);
    }

    public function dashboard_refunds(): array
    {
        return [
            'no reference of the store' => [[], 'dashboard-1', true],
            'store reference with a lost answer' => [[], self::REFUND_REFERENCE, true],
            'pending' => [['status' => 'PENDING'], 'dashboard-1', false],
            'other payment' => [['payment_id' => 'py-other'], 'dashboard-1', false],
            'other currency' => [['currency' => 'IDR'], 'dashboard-1', false],
        ];
    }

    // Secrets.

    public function test_no_log_entry_or_error_holds_the_key(): void
    {
        $this->respond('create_session', new XenditRejectedException('Unauthorized. Check the secret key.'));
        $this->respond('get_session:' . static::SESSION_ID, new XenditRejectedException('Unauthorized. Check the secret key.'));
        $provider = $this->make_provider();

        try {
            $provider->pay($this->order);
        } catch (Exception $e) {
            $this->assertStringNotContainsString(static::KEY, $e->getMessage());
        }
        $provider->handle_browser_return(static::REFERENCE);
        $provider->handle_notification($this->event_body('payment_session.completed'));

        $this->assertNotEmpty($this->logs);
        foreach ($this->logs as $log) {
            $this->assertStringNotContainsString(static::KEY, $log[1]);
            $this->assertStringNotContainsString(base64_encode(static::KEY . ':'), $log[1]);
        }
    }

    public function test_no_secret_reaches_the_stored_metadata(): void
    {
        $this->respond_created_session();
        $this->make_provider()->pay($this->order);
        $this->respond_session(['reference_id' => $this->order->payment_metadata['gateway']['reference']]);
        $this->make_provider()->handle_browser_return($this->order->payment_metadata['gateway']['reference']);

        foreach ($this->calls_of('set_payment_metadata') as $call) {
            $this->assertStringNotContainsString(static::KEY, $call[1][1]);
            $this->assertStringNotContainsString('secret', $call[1][1]);
        }
        $this->assertSame(2, $this->count_order_calls('set_payment_metadata'));
    }

    // Fakes and helpers.

    /**
     * Record a client call and return its queued answer. The last queued answer repeats.
     *
     * @param string      $method
     * @param array       $arguments
     * @param string|null $key The answer key, the method name by default.
     * @return mixed
     */
    public function client_answer(string $method, array $arguments, ?string $key = null)
    {
        $this->client_calls[] = [$method, $arguments];
        $key = $key ?? $method;

        if (!isset($this->answers[$key])) {
            throw new Exception('No fake answer for ' . $key);
        }

        $answer = count($this->answers[$key]) > 1 ? array_shift($this->answers[$key]) : $this->answers[$key][0];

        if ($answer instanceof \Throwable) {
            throw $answer;
        }

        return $answer;
    }

    public function handle_order_call(string $method, array $arguments)
    {
        if ($method === $this->fail_on) {
            throw new Exception('boom');
        }

        if ($method === 'find_by_transaction_id') {
            return $arguments[0] === $this->order->payment_transaction_id ? $this->order : null;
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

            // The real method saves the row, so a later read sees the new status.
            foreach ($this->recorded_refunds as $refund) {
                if ((int) $refund->id === (int) $arguments[0]->id) {
                    $refund->status = $arguments[0]->status;
                }
            }
        }

        return true;
    }

    protected function bind_fakes(): void
    {
        $this->bind_money_dependencies('PHP');

        $test = $this;

        $this->client = new class($test) extends XenditClient {
            protected $test;

            public function __construct($test)
            {
                $this->test = $test;
            }

            public function create_session(array $payload): array
            {
                return $this->test->client_answer('create_session', [$payload]);
            }

            public function get_session(string $session_id): array
            {
                return $this->test->client_answer('get_session', [$session_id], 'get_session:' . $session_id);
            }

            public function create_refund(array $payload): array
            {
                return $this->test->client_answer('create_refund', [$payload]);
            }

            public function get_refund(string $refund_id): array
            {
                return $this->test->client_answer('get_refund', [$refund_id], 'get_refund:' . $refund_id);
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

    protected function respond(string $key, $answer): void
    {
        $this->answers[$key][] = $answer;
    }

    /**
     * Build a session as GET /sessions/{id} returns it.
     *
     * @param array    $overrides Values to replace.
     * @param string[] $without   Keys to leave out.
     * @return array
     */
    protected function session(array $overrides = [], array $without = []): array
    {
        $session = array_replace([
            'payment_session_id' => static::SESSION_ID,
            'reference_id' => static::REFERENCE,
            'session_type' => 'PAY',
            'mode' => 'PAYMENT_LINK',
            'status' => 'COMPLETED',
            'amount' => 10.5,
            'currency' => 'PHP',
            'country' => 'PH',
            'payment_link_url' => static::PAGE_URL,
            'payment_id' => static::PAYMENT_ID,
            'payment_request_id' => static::PAYMENT_REQUEST_ID,
            'customer' => ['email' => 'buyer@example.com'],
        ], $overrides);

        return array_diff_key($session, array_flip($without));
    }

    protected function respond_session(array $overrides = [], array $without = []): void
    {
        $this->respond('get_session:' . static::SESSION_ID, $this->session($overrides, $without));
    }

    protected function respond_created_session(): void
    {
        $this->respond('create_session', [
            'payment_session_id' => static::SESSION_ID,
            'status' => 'ACTIVE',
            'payment_link_url' => static::PAGE_URL,
            'expires_at' => '2026-12-11T10:00:00Z',
        ]);
    }

    protected function xendit_refund(array $overrides = []): array
    {
        return array_replace([
            'id' => static::REFUND_ID,
            'reference_id' => static::REFUND_REFERENCE,
            'payment_id' => static::PAYMENT_ID,
            'status' => 'PENDING',
            'amount' => 5.0,
            'currency' => 'PHP',
        ], $overrides);
    }

    protected function respond_refund(array $overrides = []): void
    {
        $this->respond('get_refund:' . static::REFUND_ID, $this->xendit_refund($overrides));
    }

    protected function created_payload(): array
    {
        $this->assertSame('create_session', $this->client_calls[0][0]);

        return $this->client_calls[0][1][0];
    }

    protected function event_body(string $event, array $data = []): string
    {
        return (string) wp_json_encode([
            'event' => $event,
            'business_id' => 'biz-1',
            'created' => '2026-12-10T10:05:00Z',
            'data' => array_replace([
                'payment_session_id' => static::SESSION_ID,
                'reference_id' => static::REFERENCE,
                'status' => 'COMPLETED',
                'payment_id' => static::PAYMENT_ID,
            ], $data),
        ]);
    }

    protected function refund_event_body(string $event = 'refund.succeeded', string $reference = self::REFUND_REFERENCE, ?string $refund_id = self::REFUND_ID): string
    {
        return (string) wp_json_encode([
            'event' => $event,
            'business_id' => 'biz-1',
            'data' => [
                'refund_id' => $refund_id,
                'reference_id' => $reference,
                'payment_id' => static::PAYMENT_ID,
                'status' => 'SUCCEEDED',
                'amount' => 5.0,
                'currency' => 'PHP',
            ],
        ]);
    }

    protected function settings(array $overrides = []): array
    {
        return array_merge([
            'secret_key' => static::KEY,
            'country' => 'PH',
        ], $overrides);
    }

    protected function make_provider(?array $settings = null, bool $enabled = true): Xendit
    {
        $provider = new class($this) extends Xendit {
            protected $test;

            public function __construct($test)
            {
                $this->test = $test;
                $this->id = 'xendit';
                $this->settings_key = 'xendit';
                $this->title = 'Xendit';
                $this->init_admin_fields();
            }

            public function webhook_url()
            {
                return $this->test->webhook_url;
            }

            protected function make_client(string $secret_key): XenditClient
            {
                $this->test->made_clients[] = $secret_key;

                return $this->test->client;
            }

            protected function refund_key_window(): string
            {
                return $this->test->key_window;
            }

            protected function now(): int
            {
                return $this->test->now;
            }
        };

        $base = \Kirki\Ecommerce\App\Payment\PaymentProvider::class;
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
                if ($this->test->find_throws) {
                    throw $this->test->find_throws;
                }

                if ($id !== (int) $this->test->order->id) {
                    throw new Exception('Order not found.');
                }

                return $this->test->order;
            }
        };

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
            protected $xendit_test;

            public function __construct($test = null)
            {
                parent::__construct();

                $this->xendit_test = $test;
            }

            public function refunds()
            {
                return new class($this->xendit_test) {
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
        $order->payment_provider = 'xendit';
        $order->payment_status = PaymentStatus::UNPAID;
        $order->order_status = OrderStatus::PENDING;
        $order->currency_code = 'PHP';
        $order->invoiced_total = 1050;
        $order->billing_first_name = 'Jane';
        $order->billing_last_name = 'Smith';
        $order->billing_email = 'jane@example.com';
        $order->billing_phone = '+63 917 123 4567';
        $order->shipping_first_name = 'John';
        $order->shipping_last_name = 'Doe';
        $order->shipping_email = '';
        $order->shipping_phone = '';
        $order->customer_first_name = '';
        $order->customer_last_name = '';
        $order->customer_email = '';
        $order->customer_phone = '';
        $order->payment_metadata = ['gateway' => [
            'reference' => static::REFERENCE,
            'session_id' => static::SESSION_ID,
            'amount' => 1050,
            'currency' => 'PHP',
        ]];

        return $order;
    }

    protected function make_refund(int $minor, int $id = 1): Refund
    {
        $refund = new class($this) extends Refund {
            protected $xendit_test;

            public function __construct($test = null)
            {
                parent::__construct();

                $this->xendit_test = $test;
            }

            public function update(array $attributes = [], array $options = [])
            {
                $this->xendit_test->refund_row_updates[] = $attributes;

                return true;
            }
        };

        $refund->id = $id;
        $refund->invoiced_amount = $minor;
        $refund->reason = 'Damaged item';

        return $refund;
    }

    protected function seed_pending_refund(string $status = RefundStatus::PENDING, ?string $refund_id = self::REFUND_ID): void
    {
        $this->prepare_paid_order();
        $refund = $this->make_refund(500);
        $refund->status = $status;
        $refund->refund_id = $refund_id;
        $refund->order_id = 7;
        $this->recorded_refunds = [$refund];
    }

    protected function store_gateway(array $fields): void
    {
        $metadata = $this->order->payment_metadata;
        $metadata['gateway'] = array_merge($metadata['gateway'], $fields);
        $this->order->payment_metadata = $metadata;
    }

    protected function prepare_paid_order(): void
    {
        $this->order->payment_status = PaymentStatus::PAID;
        $this->order->payment_transaction_id = static::PAYMENT_ID;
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

    protected function call(object $object, string $method, array $arguments)
    {
        $reflection = new \ReflectionMethod($object, $method);
        $reflection->setAccessible(true);

        return $reflection->invokeArgs($object, $arguments);
    }

    protected function calls_of(string $method): array
    {
        return array_values(array_filter($this->order_calls, fn($call) => $call[0] === $method));
    }

    protected function count_order_calls(string $method): int
    {
        return count($this->calls_of($method));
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
