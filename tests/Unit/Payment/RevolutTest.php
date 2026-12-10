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
use Kirki\Ecommerce\Framework\Route;
use Kirki\Ecommerce\Payments\Revolut;
use Kirki\Ecommerce\Payments\RevolutClient;
use Kirki\Ecommerce\Payments\RevolutConstant;
use Kirki\Ecommerce\Payments\RevolutRejectedException;
use Kirki\Ecommerce\Payments\RevolutUnknownResultException;
use Kirki\Ecommerce\Tests\Unit\TestCase;

foreach (['RevolutConstant', 'RevolutRejectedException', 'RevolutUnknownResultException', 'RevolutClient', 'RevolutTransactionBuilder', 'RevolutPaymentCheckJob', 'RevolutRefundCheckJob', 'Revolut'] as $revolut_class) {
    require_once dirname(__DIR__, 3) . '/payments/kirki-ecommerce-revolut/src/' . $revolut_class . '.php';
}

class RevolutTest extends TestCase
{
    const WEBHOOK_URL = 'https://shop.test/wp-json/kirki/payment/webhook/revolut';
    const PLAIN_WEBHOOK_URL = 'https://shop.test/?rest_route=/kirki/payment/webhook/revolut';
    const UUID = 'uuid-1';
    const REFERENCE = '7-a1b2c3d4e5f6';
    const REVOLUT_ORDER_ID = '6516e61c-d279-a454-a837-bc52ce55ed49';
    const REFUND_ORDER_ID = '7a1b2c3d-1111-4222-8333-444455556666';
    const CHECKOUT_URL = 'https://checkout.revolut.com/payment-link/abc123';
    const KEY = 'sk_<a&b>secret';
    const SIGNING_SECRET = 'wsk_signing_secret';
    const SUCCESS_URL = 'https://shop.test/checkout?order=success&uuid=uuid-1';
    const FAILED_URL = 'https://shop.test/checkout?order=failed&uuid=uuid-1';
    const HOME_URL = 'https://shop.test';
    const EVENTS = ['ORDER_COMPLETED', 'ORDER_CANCELLED', 'ORDER_FAILED'];

    /** @var RevolutClient */
    public $client;

    /** @var array<int, array{0: string, 1: array}> */
    public $client_calls = [];

    /** @var array<string, array<int, mixed>> */
    public $answers = [];

    /** @var array<int, array{0: string, 1: bool}> */
    public $made_clients = [];

    /** @var array<int, array{0: string, 1: mixed}> */
    public $option_sets = [];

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

    /** @var array<int, array> */
    public $scheduled_checks = [];

    /** @var array<int, array> */
    public $scheduled_refund_checks = [];

    /** @var bool */
    public $dispatch_fails = false;

    /** @var array<int, Refund> */
    public $recorded_refunds = [];

    /** @var array<int, array> Updates of a refund row through Refund::update(). */
    public $refund_row_updates = [];

    /** @var array<int, mixed> Payloads of OrderManager::update_refund(). */
    public $refund_updates = [];

    /** @var string */
    public $key_window = '2026121010';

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

        parent::tearDown();
    }

    // 1. Provider and settings.

    public function test_provider_is_online_with_id_revolut(): void
    {
        $provider = $this->make_provider();

        $this->assertSame('revolut', $provider->id());
        $this->assertFalse($provider->is_offline());
    }

    public function test_supported_currencies_are_the_27_revolut_currencies(): void
    {
        $provider = $this->make_provider();

        $this->assertSame([
            'AED', 'AUD', 'BGN', 'CAD', 'CHF', 'CZK', 'DKK', 'EUR', 'GBP', 'HKD', 'HUF', 'ILS', 'ISK', 'JPY',
            'MXN', 'NOK', 'NZD', 'PLN', 'QAR', 'RON', 'SAR', 'SEK', 'SGD', 'THB', 'TRY', 'USD', 'ZAR',
        ], $provider->supported_currencies());
        $this->assertCount(27, $provider->supported_currencies());
        $this->assertTrue($provider->supports_currency('GBP'));
        $this->assertFalse($provider->supports_currency('BDT'));
    }

    public function test_missing_sandbox_value_means_sandbox(): void
    {
        $settings = $this->settings();
        unset($settings['sandbox']);
        $provider = $this->make_provider($settings);
        $this->respond_order();

        $this->assertTrue($this->call($provider, 'is_sandbox', []));

        $provider->handle_browser_return(static::REFERENCE);

        $this->assertSame([[static::KEY, true]], $this->made_clients);
    }

    public function test_sandbox_off_makes_a_live_client(): void
    {
        $provider = $this->make_provider($this->settings(['sandbox' => false]));
        $this->respond_order();

        $this->assertFalse($this->call($provider, 'is_sandbox', []));

        $provider->handle_browser_return(static::REFERENCE);

        $this->assertSame([[static::KEY, false]], $this->made_clients);
    }

    public function test_settings_keep_special_characters_in_the_key(): void
    {
        $sanitized = $this->call($this->make_provider(), 'sanitize_settings', [['secret_key' => ' sk_<a&b> ', 'sandbox' => '1']]);

        $this->assertSame('sk_<a&b>', $sanitized['secret_key']);
        $this->assertTrue($sanitized['sandbox']);
    }

    public function test_sanitize_leaves_a_missing_sandbox_out(): void
    {
        $sanitized = $this->call($this->make_provider(), 'sanitize_settings', [['secret_key' => 'sk_1']]);

        $this->assertArrayNotHasKey('sandbox', $sanitized);
    }

    public function test_settings_accept_a_partial_save(): void
    {
        $provider = $this->make_provider();

        $this->assertTrue($this->call($provider, 'validate_settings', [['sandbox' => true]]));
        $this->assertTrue($this->call($provider, 'validate_settings', [['secret_key' => 'sk_1']]));
        $this->assertTrue($this->call($provider, 'validate_settings', [[]]));
    }

    public function test_settings_reject_a_key_that_is_not_text(): void
    {
        $this->expectException(ValidationException::class);

        $this->call($this->make_provider(), 'validate_settings', [['secret_key' => ['a']]]);
    }

    public function test_admin_fields_define_the_key_the_sandbox_switch_and_the_webhook_secret(): void
    {
        $fields = array_column($this->make_provider()->admin_fields(), null, 'name');

        $this->assertSame(['secret_key', 'sandbox', 'webhook_secret'], array_keys($fields));
        $this->assertSame('password', $fields['secret_key']['type']);
        $this->assertSame('checkbox', $fields['sandbox']['type']);
        $this->assertSame('password', $fields['webhook_secret']['type']);
        $this->assertArrayNotHasKey('required', $fields['webhook_secret']);
    }

    public function test_settings_keep_special_characters_in_the_webhook_secret(): void
    {
        $sanitized = $this->call($this->make_provider(), 'sanitize_settings', [['webhook_secret' => '  wsk_<a&b>  ']]);

        $this->assertSame('wsk_<a&b>', $sanitized['webhook_secret']);
    }

    // 2. Settings save and webhook registration.

    public function test_first_save_registers_the_webhook_and_stores_the_secret(): void
    {
        $this->respond_webhooks();
        $provider = $this->make_provider([]);

        $this->assertTrue($provider->save_settings(['secret_key' => static::KEY, 'sandbox' => true]));

        $this->assertSame([[static::KEY, true]], $this->made_clients);
        $this->assertSame([
            ['list_webhooks', []],
            ['delete_webhook', ['wh-old']],
            ['create_webhook', [static::WEBHOOK_URL, static::EVENTS]],
        ], $this->client_calls);
        $this->assertCount(1, $this->option_sets);
        $this->assertSame('revolut', $this->option_sets[0][0]);

        $saved = $this->option_sets[0][1];
        $this->assertSame(static::KEY, $saved['secret_key']);
        $this->assertTrue($saved['sandbox']);
        $this->assertSame('wh-new', $saved['webhook_id']);
        $this->assertSame(static::SIGNING_SECRET, $saved['webhook_signing_secret']);
        $this->assertSame(hash('sha256', 'sandbox|' . static::KEY . '|' . static::WEBHOOK_URL), $saved['webhook_fingerprint']);
        $this->assertSame($saved['webhook_signing_secret'], $provider->settings()['webhook_signing_secret']);
    }

    public function test_save_with_the_same_key_mode_and_url_makes_no_call(): void
    {
        $this->respond_webhooks();
        $provider = $this->make_provider([]);
        $provider->save_settings(['secret_key' => static::KEY, 'sandbox' => true]);
        $this->client_calls = [];
        $this->made_clients = [];

        $provider->save_settings(['secret_key' => static::KEY, 'sandbox' => true]);

        $this->assertSame([], $this->client_calls);
        $this->assertSame([], $this->made_clients);
        $this->assertSame('wh-new', $this->option_sets[1][1]['webhook_id']);
        $this->assertSame(static::SIGNING_SECRET, $this->option_sets[1][1]['webhook_signing_secret']);
        $this->assertSame($this->option_sets[0][1]['webhook_fingerprint'], $this->option_sets[1][1]['webhook_fingerprint']);
    }

    /**
     * @dataProvider changed_settings
     */
    public function test_a_changed_key_mode_or_url_registers_again(array $second, ?string $second_url): void
    {
        $this->respond_webhooks();
        $provider = $this->make_provider([]);
        $provider->save_settings(['secret_key' => static::KEY, 'sandbox' => true]);
        $this->client_calls = [];
        $this->made_clients = [];

        if ($second_url !== null) {
            $this->webhook_url = $second_url;
        }

        $provider->save_settings(array_merge(['secret_key' => static::KEY, 'sandbox' => true], $second));

        $expected_key = $second['secret_key'] ?? static::KEY;
        $expected_sandbox = $second['sandbox'] ?? true;
        $this->assertSame([[$expected_key, $expected_sandbox]], $this->made_clients);
        $this->assertSame('create_webhook', $this->client_calls[count($this->client_calls) - 1][0]);
        $this->assertSame($this->webhook_url, $this->client_calls[count($this->client_calls) - 1][1][0]);
        $this->assertSame(
            hash('sha256', ($expected_sandbox ? 'sandbox' : 'live') . '|' . $expected_key . '|' . $this->webhook_url),
            $this->option_sets[1][1]['webhook_fingerprint']
        );
    }

    public function changed_settings(): array
    {
        return [
            'new key' => [['secret_key' => 'sk_new'], null],
            'mode change' => [['sandbox' => false], null],
            'new webhook url' => [[], 'https://new-domain.test/wp-json/kirki/payment/webhook/revolut'],
        ];
    }

    public function test_save_keeps_webhooks_of_other_urls(): void
    {
        $this->respond('list_webhooks', [
            ['id' => 'wh-a', 'url' => 'https://other.test/hook', 'events' => static::EVENTS],
            ['id' => 'wh-b', 'url' => 'https://another.test/hook', 'events' => static::EVENTS],
        ]);
        $this->respond('create_webhook', $this->created_webhook());

        $this->make_provider([])->save_settings(['secret_key' => static::KEY, 'sandbox' => true]);

        $this->assertSame(['list_webhooks', 'create_webhook'], array_column($this->client_calls, 0));
    }

    public function test_incoming_webhook_values_are_ignored(): void
    {
        $this->respond_webhooks();
        $fingerprint = hash('sha256', 'sandbox|' . static::KEY . '|' . static::WEBHOOK_URL);

        $this->make_provider([])->save_settings([
            'secret_key' => static::KEY,
            'sandbox' => true,
            'webhook_id' => 'wh-forged',
            'webhook_signing_secret' => 'forged',
            'webhook_fingerprint' => $fingerprint,
        ]);

        $this->assertSame('create_webhook', $this->client_calls[2][0]);
        $this->assertSame('wh-new', $this->option_sets[0][1]['webhook_id']);
        $this->assertSame(static::SIGNING_SECRET, $this->option_sets[0][1]['webhook_signing_secret']);
    }

    public function test_enable_and_disable_keep_the_webhook(): void
    {
        $this->respond_webhooks();
        $provider = $this->make_provider([]);
        $provider->save_settings(['secret_key' => static::KEY, 'sandbox' => true]);
        $this->client_calls = [];

        $provider->set_is_enabled(false);

        $this->assertSame([], $this->client_calls);
        $saved = $this->option_sets[1][1];
        $this->assertFalse($saved['is_enabled']);
        $this->assertSame('wh-new', $saved['webhook_id']);
        $this->assertSame(static::SIGNING_SECRET, $saved['webhook_signing_secret']);
    }

    /**
     * @dataProvider refused_registrations
     */
    public function test_refused_registration_throws_and_saves_nothing(string $method, $answer, string $message): void
    {
        $this->respond('list_webhooks', [['id' => 'wh-old', 'url' => static::WEBHOOK_URL]]);
        $this->respond('create_webhook', $this->created_webhook());
        $this->answers[$method] = [$answer];

        try {
            $this->make_provider([])->save_settings(['secret_key' => static::KEY, 'sandbox' => true]);
            $this->fail('save_settings() did not throw.');
        } catch (Exception $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }

        $this->assertSame([], $this->option_sets);
    }

    public function refused_registrations(): array
    {
        return [
            'rejected key (401)' => ['list_webhooks', new RevolutRejectedException('Unauthorized. Check the secret key and Sandbox Mode.'), 'did not register the webhook: Unauthorized'],
            '10-webhook limit (422)' => ['create_webhook', new RevolutRejectedException('Maximum number of webhooks reached'), 'did not register the webhook: Maximum number of webhooks reached'],
            'unknown result' => ['create_webhook', new RevolutUnknownResultException('Revolut did not give a clear result.'), 'did not register the webhook'],
            'no signing secret' => ['create_webhook', ['id' => 'wh-new', 'url' => self::WEBHOOK_URL, 'events' => self::EVENTS], 'did not return the webhook signing secret'],
        ];
    }

    public function test_refused_registration_logs_an_error(): void
    {
        $this->respond('list_webhooks', new RevolutRejectedException('Unauthorized'));

        try {
            $this->make_provider([])->save_settings(['secret_key' => static::KEY, 'sandbox' => true]);
        } catch (Exception $e) {
            // Checked in the test above.
        }

        $this->assert_logged('error', 'did not register the webhook: Unauthorized');
    }

    public function test_manual_webhook_secret_saves_without_any_webhook_call(): void
    {
        $this->respond_webhooks();

        $this->assertTrue($this->make_provider([])->save_settings(['secret_key' => static::KEY, 'sandbox' => true, 'webhook_secret' => 'wsk_manual']));

        $this->assertSame([], $this->client_calls);
        $this->assertSame([], $this->made_clients);
        $saved = $this->option_sets[0][1];
        $this->assertSame('wsk_manual', $saved['webhook_secret']);
        $this->assertArrayNotHasKey('webhook_id', $saved);
        $this->assertArrayNotHasKey('webhook_signing_secret', $saved);
        $this->assertArrayNotHasKey('webhook_fingerprint', $saved);
    }

    public function test_switching_to_a_manual_webhook_drops_the_registered_one(): void
    {
        $this->respond_webhooks();
        $provider = $this->make_provider([]);
        $provider->save_settings(['secret_key' => static::KEY, 'sandbox' => true]);
        $this->client_calls = [];

        $provider->save_settings(['secret_key' => static::KEY, 'sandbox' => true, 'webhook_secret' => 'wsk_manual']);

        $this->assertSame([], $this->client_calls);
        $this->assertSame('wsk_manual', $this->option_sets[1][1]['webhook_secret']);
        $this->assertArrayNotHasKey('webhook_signing_secret', $this->option_sets[1][1]);
    }

    public function test_clearing_the_manual_webhook_secret_registers_the_webhook(): void
    {
        $this->respond_webhooks();
        $provider = $this->make_provider([]);
        $provider->save_settings(['secret_key' => static::KEY, 'sandbox' => true, 'webhook_secret' => 'wsk_manual']);

        $provider->save_settings(['secret_key' => static::KEY, 'sandbox' => true, 'webhook_secret' => '']);

        $this->assertSame(['list_webhooks', 'delete_webhook', 'create_webhook'], array_column($this->client_calls, 0));
        $this->assertSame(static::SIGNING_SECRET, $this->option_sets[1][1]['webhook_signing_secret']);
    }

    public function test_save_without_a_key_makes_no_webhook_call(): void
    {
        $this->assertTrue($this->make_provider([])->save_settings(['secret_key' => '', 'sandbox' => true]));

        $this->assertSame([], $this->client_calls);
        $this->assertSame([], $this->made_clients);
        $this->assertCount(1, $this->option_sets);
        $this->assertArrayNotHasKey('webhook_id', $this->option_sets[0][1]);
    }

    // 3. Starting a payment.

    public function test_pay_creates_the_revolut_order_and_redirects(): void
    {
        $this->respond_created_order();

        $action = $this->make_provider()->pay($this->order);

        $this->assertSame(PaymentActionType::REDIRECT, $action->type);
        $this->assertSame(static::CHECKOUT_URL, $action->value);
        $this->assertSame([[static::KEY, true]], $this->made_clients);

        $payload = $this->created_payload();
        $reference = $payload['merchant_order_data']['reference'];

        $this->assertSame(1050, $payload['amount']);
        $this->assertSame('GBP', $payload['currency']);
        $this->assertSame('Order #1007', $payload['description']);
        $this->assertMatchesRegularExpression('/^\d+-[a-f0-9]{12}$/', $reference);
        $this->assertStringStartsWith('7-', $reference);
        $this->assertSame(static::WEBHOOK_URL . '?revolut_return=1&reference=' . $reference, $payload['redirect_url']);
        $this->assertSame('PT12H', $payload['expire_pending_after']);
        $this->assertSame([
            'reference' => $reference,
            'revolut_order_id' => static::REVOLUT_ORDER_ID,
            'amount' => 1050,
            'currency' => 'GBP',
            'sandbox' => true,
        ], $this->order->payment_metadata['gateway']);
        $this->assertSame([[7, $reference, static::REVOLUT_ORDER_ID, 0, 300]], $this->scheduled_checks);
    }

    public function test_pay_sends_line_items_that_add_up(): void
    {
        $this->respond_created_order();

        $this->make_provider()->pay($this->order);

        $this->assertSame([
            ['name' => 'T-shirt', 'type' => 'physical', 'quantity' => ['value' => 2], 'unit_price_amount' => 300, 'total_amount' => 600],
            ['name' => 'Gift card', 'type' => 'service', 'quantity' => ['value' => 1], 'unit_price_amount' => 250, 'total_amount' => 250],
            ['name' => 'Shipping', 'type' => 'service', 'quantity' => ['value' => 1], 'unit_price_amount' => 200, 'total_amount' => 200],
        ], $this->created_payload()['line_items']);
    }

    public function test_pay_sends_one_total_line_when_the_lines_do_not_add_up(): void
    {
        $this->order->invoiced_total = 900;
        $this->respond_created_order();

        $this->make_provider()->pay($this->order);

        $payload = $this->created_payload();
        $this->assertSame(900, $payload['amount']);
        $this->assertSame([
            ['name' => 'Order #1007', 'type' => 'service', 'quantity' => ['value' => 1], 'unit_price_amount' => 900, 'total_amount' => 900],
        ], $payload['line_items']);
    }

    public function test_pay_sends_jpy_as_an_integer_without_decimals(): void
    {
        $this->order->currency_code = 'JPY';
        $this->order->invoiced_total = 1500;
        $this->order->invoiced_shipping_total = 0;
        $this->order->items = [
            (object) ['product_name' => 'Tea', 'is_physical_product' => true, 'quantity' => 1, 'invoiced_price' => 1500, 'invoiced_total' => 1500],
        ];
        $this->respond_created_order();

        $this->make_provider()->pay($this->order);

        $payload = $this->created_payload();
        $this->assertSame(1500, $payload['amount']);
        $this->assertSame('JPY', $payload['currency']);
        $this->assertSame([
            ['name' => 'Tea', 'type' => 'physical', 'quantity' => ['value' => 1], 'unit_price_amount' => 1500, 'total_amount' => 1500],
        ], $payload['line_items']);
        $this->assertSame(1500, $this->order->payment_metadata['gateway']['amount']);
        $this->assertSame('JPY', $this->order->payment_metadata['gateway']['currency']);
    }

    public function test_pay_sends_the_customer_and_a_complete_shipping_address(): void
    {
        $this->respond_created_order();

        $this->make_provider()->pay($this->order);

        $payload = $this->created_payload();
        $this->assertSame(['full_name' => 'Jane Smith', 'email' => 'jane@example.com', 'phone' => '+447700900123'], $payload['customer']);
        $this->assertSame([
            'address' => [
                'street_line_1' => '1 High Street',
                'street_line_2' => 'Flat 2',
                'region' => 'Greater London',
                'city' => 'London',
                'country_code' => 'GB',
                'postcode' => 'SW1A 1AA',
            ],
            'contact' => ['name' => 'John Doe', 'email' => 'jane@example.com', 'phone' => '+447700900123'],
        ], $payload['shipping']);
    }

    /**
     * @dataProvider incomplete_shipping
     */
    public function test_pay_leaves_out_an_incomplete_shipping_address(array $fields): void
    {
        foreach ($fields as $field => $value) {
            $this->order->{$field} = $value;
        }
        $this->respond_created_order();

        $this->make_provider()->pay($this->order);

        $this->assertArrayNotHasKey('shipping', $this->created_payload());
    }

    public function incomplete_shipping(): array
    {
        return [
            'no street' => [['shipping_address_line1' => '']],
            'no city' => [['shipping_city' => ' ']],
            'no postcode' => [['shipping_postal_code' => '']],
            'no country' => [['shipping_country' => '']],
            'three-letter country' => [['shipping_country' => 'GBR']],
            'no email and no phone' => [['billing_email' => '', 'shipping_email' => '', 'customer_email' => '', 'billing_phone' => '', 'shipping_phone' => '', 'customer_phone' => '']],
        ];
    }

    public function test_shipping_contact_with_only_a_phone_is_complete(): void
    {
        $this->order->billing_email = '';
        $this->respond_created_order();

        $this->make_provider()->pay($this->order);

        $this->assertSame(['name' => 'John Doe', 'phone' => '+447700900123'], $this->created_payload()['shipping']['contact']);
    }

    /**
     * @dataProvider phones
     */
    public function test_phone_is_sent_only_in_e164(string $phone, ?string $expected): void
    {
        $this->order->billing_phone = $phone;
        $this->respond_created_order();

        $this->make_provider()->pay($this->order);

        $customer = $this->created_payload()['customer'];

        if ($expected === null) {
            $this->assertArrayNotHasKey('phone', $customer);
            $this->assertArrayNotHasKey('phone', $this->created_payload()['shipping']['contact']);
        } else {
            $this->assertSame($expected, $customer['phone']);
        }
    }

    public function phones(): array
    {
        return [
            'spaces and dashes' => ['+44 7700-900 123', '+447700900123'],
            'brackets and dots' => ['+1 (555) 123.4567', '+15551234567'],
            'no plus' => ['07700 900123', null],
            'leading zero after plus' => ['+0447700900123', null],
            'too short' => ['+44123', null],
            'letters' => ['+44 7700 ABC123', null],
        ];
    }

    public function test_customer_falls_back_to_shipping_then_customer(): void
    {
        foreach (['billing_first_name', 'billing_last_name', 'billing_email', 'billing_phone'] as $field) {
            $this->order->{$field} = '';
        }
        $this->order->shipping_phone = '+15551234567';
        $this->order->customer_email = 'customer@example.com';
        $this->respond_created_order();

        $this->make_provider()->pay($this->order);

        $this->assertSame(['full_name' => 'John Doe', 'email' => 'customer@example.com', 'phone' => '+15551234567'], $this->created_payload()['customer']);

        $this->order->shipping_first_name = '';
        $this->order->shipping_last_name = '';
        $this->order->customer_first_name = 'Cara';
        $this->order->customer_last_name = 'Lee';

        $this->make_provider()->pay($this->order);

        $this->assertSame('Cara Lee', $this->client_calls[1][1][0]['customer']['full_name']);
    }

    public function test_customer_without_any_value_is_left_out(): void
    {
        foreach (['billing', 'shipping', 'customer'] as $prefix) {
            foreach (['first_name', 'last_name', 'email', 'phone'] as $field) {
                $this->order->{$prefix . '_' . $field} = '';
            }
        }
        $this->respond_created_order();

        $this->make_provider()->pay($this->order);

        $this->assertArrayNotHasKey('customer', $this->created_payload());
        $this->assertArrayNotHasKey('shipping', $this->created_payload());
    }

    public function test_pay_cuts_names_and_addresses(): void
    {
        $this->order->billing_first_name = str_repeat('N', 300);
        $this->order->billing_last_name = '';
        $this->order->shipping_first_name = str_repeat('S', 300);
        $this->order->shipping_address_line1 = str_repeat('A', 150);
        $this->order->shipping_city = str_repeat('C', 150);
        $this->order->items = [
            (object) ['product_name' => str_repeat('P', 300), 'is_physical_product' => true, 'quantity' => 2, 'invoiced_price' => 300, 'invoiced_total' => 600],
            (object) ['product_name' => 'Gift card', 'is_physical_product' => false, 'quantity' => 1, 'invoiced_price' => 250, 'invoiced_total' => 250],
        ];
        $this->respond_created_order();

        $this->make_provider()->pay($this->order);

        $payload = $this->created_payload();
        $this->assertSame(str_repeat('N', 250), $payload['customer']['full_name']);
        $this->assertSame(250, mb_strlen($payload['shipping']['contact']['name']));
        $this->assertSame(str_repeat('A', 100), $payload['shipping']['address']['street_line_1']);
        $this->assertSame(str_repeat('C', 100), $payload['shipping']['address']['city']);
        $this->assertSame(str_repeat('P', 250), $payload['line_items'][0]['name']);
    }

    public function test_pay_makes_a_new_reference_each_time(): void
    {
        $this->respond_created_order();
        $provider = $this->make_provider();

        $provider->pay($this->order);
        $provider->pay($this->order);

        $first = $this->client_calls[0][1][0]['merchant_order_data']['reference'];
        $second = $this->client_calls[1][1][0]['merchant_order_data']['reference'];
        $this->assertNotSame($first, $second);
        $this->assertSame($second, $this->order->payment_metadata['gateway']['reference']);
    }

    public function test_redirect_url_keeps_the_route_on_plain_permalinks(): void
    {
        $this->webhook_url = static::PLAIN_WEBHOOK_URL;
        $this->respond_created_order();

        $this->make_provider()->pay($this->order);

        $payload = $this->created_payload();
        $this->assertSame(
            static::PLAIN_WEBHOOK_URL . '&revolut_return=1&reference=' . $payload['merchant_order_data']['reference'],
            $payload['redirect_url']
        );
    }

    /**
     * @dataProvider failed_creates
     */
    public function test_pay_fails_when_the_create_fails($answer, string $message): void
    {
        $this->respond('create_order', $answer);

        try {
            $this->make_provider()->pay($this->order);
            $this->fail('pay() did not throw.');
        } catch (Exception $e) {
            $this->assertStringContainsString('Revolut Payment Error', $e->getMessage());
            $this->assertStringContainsString($message, $e->getMessage());
        }

        $this->assertSame(0, $this->count_order_calls('set_payment_metadata'));
        $this->assertSame([], $this->scheduled_checks);
        $this->assert_logged('error', 'could not start the payment of order 7: ');
        $this->assert_logged('error', $message);
    }

    public function failed_creates(): array
    {
        return [
            'rejected' => [new RevolutRejectedException('Currency is not supported'), 'Currency is not supported'],
            'unknown result' => [new RevolutUnknownResultException('Revolut did not give a clear result.'), 'did not give a clear result'],
            'no id' => [['checkout_url' => self::CHECKOUT_URL, 'state' => 'pending'], 'did not return a checkout page'],
            'non-https page' => [['id' => self::REVOLUT_ORDER_ID, 'checkout_url' => 'http://checkout.revolut.com/x'], 'did not return a checkout page'],
            'no page' => [['id' => self::REVOLUT_ORDER_ID], 'did not return a checkout page'],
        ];
    }

    /**
     * @dataProvider pay_refusals
     */
    public function test_pay_refuses_and_logs_before_any_call(string $case, string $message): void
    {
        $settings = $this->settings();
        $enabled = true;

        if ($case === 'disabled') {
            $enabled = false;
        } elseif ($case === 'no key') {
            $settings['secret_key'] = '';
        } else {
            $this->order->currency_code = 'BDT';
        }

        try {
            $this->make_provider($settings, $enabled)->pay($this->order);
            $this->fail('pay() did not throw.');
        } catch (Exception $e) {
            $this->assertStringContainsString('Revolut Payment Error', $e->getMessage());
            $this->assertStringContainsString($message, $e->getMessage());
        }

        $this->assertSame([], $this->client_calls);
        $this->assertSame([], $this->made_clients);
        $this->assertSame([], $this->scheduled_checks);
        $this->assert_logged('error', 'could not start the payment of order 7');
    }

    public function pay_refusals(): array
    {
        return [
            'disabled' => ['disabled', 'not enabled'],
            'no key' => ['no key', 'secret key is missing'],
            'unsupported currency' => ['currency', 'BDT'],
        ];
    }

    public function test_queue_error_does_not_stop_the_payment(): void
    {
        $this->respond_created_order();
        $this->dispatch_fails = true;

        $action = $this->make_provider()->pay($this->order);

        $this->assertSame(PaymentActionType::REDIRECT, $action->type);
        $this->assertSame(1, $this->count_order_calls('set_payment_metadata'));
        $this->assert_logged('error', 'could not schedule a check for order 7');
    }

    // 4. Confirmation and settlement.

    public function test_completed_matching_order_is_paid_with_the_fee_in_the_order_currency(): void
    {
        $this->respond_order();

        $response = $this->make_provider()->handle_browser_return(static::REFERENCE);

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame([['get_order', [static::REVOLUT_ORDER_ID]]], $this->client_calls);
        $this->assertSame(['transaction', 'commit'], $this->db_calls_summary());
        $this->assertSame([7], $this->locked_orders);
        $this->assertContains(['set_transaction_id', [7, static::REVOLUT_ORDER_ID]], $this->order_calls);
        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
        $this->assertSame([['set_payment_provider_fee', [7, 35]]], $this->calls_of('set_payment_provider_fee'));
    }

    public function test_settlement_merges_safe_fields_into_the_metadata(): void
    {
        $this->respond_order();

        $this->make_provider()->handle_browser_return(static::REFERENCE);

        $this->assertSame([
            'reference' => static::REFERENCE,
            'revolut_order_id' => static::REVOLUT_ORDER_ID,
            'amount' => 1050,
            'currency' => 'GBP',
            'sandbox' => true,
            'state' => 'completed',
            'paid_amount' => '1050',
            'paid_currency' => 'GBP',
            'payment_id' => 'pay-1',
            'payment_state' => 'completed',
            'payment_method' => 'card',
            'risk_level' => 'low',
        ], $this->order->payment_metadata['gateway']);
    }

    public function test_completed_order_without_a_completed_payment_is_paid_without_a_fee(): void
    {
        $this->respond_order(['payments' => [['id' => 'pay-0', 'state' => 'declined', 'fees' => [['amount' => 10, 'currency' => 'GBP']]]]]);

        $response = $this->make_provider()->handle_browser_return(static::REFERENCE);

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
        $this->assertSame(0, $this->count_order_calls('set_payment_provider_fee'));
        $this->assertSame('', $this->order->payment_metadata['gateway']['payment_id']);
    }

    public function test_order_without_a_reference_echo_is_still_the_attempt(): void
    {
        $this->respond_order(['merchant_order_data' => null]);

        $this->make_provider()->handle_browser_return(static::REFERENCE);

        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
    }

    /**
     * @dataProvider mismatched_orders
     */
    public function test_amount_or_currency_mismatch_holds_once_and_goes_to_the_success_page(array $overrides, string $received): void
    {
        $this->respond_order($overrides);
        $provider = $this->make_provider();

        $response = $provider->handle_browser_return(static::REFERENCE);
        $provider->handle_browser_return(static::REFERENCE);

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
        $this->assertSame(0, $this->count_order_calls('set_transaction_id'));
        $this->assertSame(1, $this->count_order_calls('mark_as_on_hold'));
        $this->assert_logged('critical', 'expected 1050 GBP, received ' . $received);
        $this->assertSame([], $this->logs_of('error'));
    }

    public function mismatched_orders(): array
    {
        return [
            'smaller amount' => [['amount' => 1000], '1000 GBP'],
            'other currency' => [['currency' => 'EUR'], '1050 EUR'],
            'amount as a string' => [['amount' => '1050'], '1050 GBP'],
        ];
    }

    /**
     * @dataProvider other_orders
     */
    public function test_revolut_order_that_is_not_the_attempt_changes_nothing(array $overrides): void
    {
        $this->respond_order($overrides);

        $response = $this->make_provider()->handle_browser_return(static::REFERENCE);

        $this->assert_redirect($response, static::FAILED_URL);
        $this->assertSame([], $this->order_calls);
        $this->assertSame([], $this->db_calls);
        $this->assert_logged('warning', 'is not the payment order of the latest attempt of order 7');
    }

    public function other_orders(): array
    {
        return [
            'another revolut order id' => [['id' => '00000000-0000-4000-8000-000000000000']],
            'refund order' => [['type' => 'refund']],
            'reference of another attempt' => [['merchant_order_data' => ['reference' => '7-ffffffffffff']]],
        ];
    }

    public function test_repeat_on_a_paid_order_is_already_paid(): void
    {
        $this->prepare_paid_order();
        $this->respond_order();

        $response = $this->make_provider()->handle_browser_return(static::REFERENCE);

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame([], $this->order_calls);
        $this->assertSame([], $this->logs_of('critical'));
    }

    public function test_another_transaction_id_on_a_paid_order_is_logged(): void
    {
        $this->prepare_paid_order();
        $this->order->payment_transaction_id = '11111111-2222-4333-8444-555555555555';
        $this->respond_order();

        $response = $this->make_provider()->handle_browser_return(static::REFERENCE);

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
        $this->assert_logged('critical', 'Check for a double payment');
    }

    /**
     * @dataProvider settled_statuses
     */
    public function test_refunding_or_refunded_order_is_already_paid(string $status): void
    {
        $this->prepare_paid_order();
        $this->order->payment_status = $status;
        $this->respond_order();

        $response = $this->make_provider()->handle_browser_return(static::REFERENCE);

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame([], $this->order_calls);
    }

    public function settled_statuses(): array
    {
        return [
            'refunding' => [PaymentStatus::REFUNDING],
            'refunded' => [PaymentStatus::REFUNDED],
        ];
    }

    /**
     * @dataProvider cancelled_statuses
     */
    public function test_completed_payment_for_a_cancelled_order_is_not_paid(string $status): void
    {
        $this->order->order_status = $status;
        $this->respond_order();

        $response = $this->make_provider()->handle_browser_return(static::REFERENCE);

        $this->assert_redirect($response, static::FAILED_URL);
        $this->assertSame([], $this->order_calls);
        $this->assert_logged('critical', 'order 7 is cancelled. Refund it in Revolut Business');
    }

    public function cancelled_statuses(): array
    {
        return [
            'unpaid cancelled' => [OrderStatus::UNPAID_CANCELLED],
            'failed cancelled' => [OrderStatus::FAILED_CANCELLED],
        ];
    }

    public function test_settlement_error_rolls_back_and_is_unknown(): void
    {
        $this->respond_order();
        $this->fail_on = 'mark_payment_as_paid';

        $response = $this->make_provider()->handle_browser_return(static::REFERENCE);

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame(['transaction', 'rollback'], $this->db_calls_summary());
        $this->assert_logged('critical', 'did not update');
    }

    /**
     * @dataProvider open_states
     */
    public function test_open_state_changes_nothing(string $state): void
    {
        $this->respond_order(['state' => $state, 'payments' => []]);

        $response = $this->make_provider()->handle_browser_return(static::REFERENCE);

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame([], $this->order_calls);
        $this->assertSame([], $this->db_calls);
    }

    public function open_states(): array
    {
        return [
            'pending' => ['pending'],
            'processing' => ['processing'],
            'authorised' => ['authorised'],
        ];
    }

    /**
     * @dataProvider failed_states
     */
    public function test_failed_or_cancelled_state_fails_the_payment(string $state): void
    {
        $this->respond_order(['state' => $state, 'payments' => []]);

        $response = $this->make_provider()->handle_browser_return(static::REFERENCE);

        $this->assert_redirect($response, static::FAILED_URL);
        $this->assertSame([['mark_payment_as_failed', [7]]], $this->order_calls);
        $this->assertSame([7], $this->locked_orders);
        $this->assertSame(['transaction', 'commit'], $this->db_calls_summary());
    }

    public function failed_states(): array
    {
        return [
            'failed' => ['failed'],
            'cancelled' => ['cancelled'],
        ];
    }

    public function test_failed_state_on_a_paid_order_keeps_it_paid(): void
    {
        $this->prepare_paid_order();
        $this->respond_order(['state' => 'failed', 'payments' => []]);

        $response = $this->make_provider()->handle_browser_return(static::REFERENCE);

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_failed'));
    }

    public function test_unexpected_state_changes_nothing_and_is_logged(): void
    {
        $this->respond_order(['state' => 'odd']);

        $response = $this->make_provider()->handle_browser_return(static::REFERENCE);

        $this->assert_redirect($response, static::FAILED_URL);
        $this->assertSame([], $this->order_calls);
        $this->assert_logged('warning', 'has the state odd');
    }

    // 5. Customer return.

    public function test_return_with_an_unknown_reference_goes_home_without_a_call(): void
    {
        $provider = $this->make_provider();

        foreach (['', '7-ffffffffffff', '8-a1b2c3d4e5f6', '7-a1b2c3d4e5f6x', '7-r-' . str_repeat('a', 24)] as $reference) {
            $this->assert_redirect($provider->handle_browser_return($reference), static::HOME_URL);
        }

        $this->assertSame([], $this->client_calls);
        $this->assertSame([], $this->order_calls);
    }

    public function test_return_for_an_order_of_another_provider_goes_home(): void
    {
        $this->order->payment_provider = 'stripe';

        $this->assert_redirect($this->make_provider()->handle_browser_return(static::REFERENCE), static::HOME_URL);
        $this->assertSame([], $this->client_calls);
    }

    public function test_return_with_an_unknown_result_goes_to_the_success_page(): void
    {
        $this->respond('get_order:' . static::REVOLUT_ORDER_ID, new RevolutUnknownResultException('Revolut did not give a clear result.'));

        $response = $this->make_provider()->handle_browser_return(static::REFERENCE);

        $this->assert_redirect($response, static::SUCCESS_URL);
        $this->assertSame([], $this->order_calls);
        $this->assert_logged('critical', 'order 7 has no confirmed result');
    }

    public function test_return_with_a_rejected_read_goes_to_the_failed_page(): void
    {
        $this->respond('get_order:' . static::REVOLUT_ORDER_ID, new RevolutRejectedException('Order not found'));

        $response = $this->make_provider()->handle_browser_return(static::REFERENCE);

        $this->assert_redirect($response, static::FAILED_URL);
        $this->assertSame([], $this->order_calls);
        $this->assert_logged('warning', 'cannot be read: Order not found');
    }

    public function test_return_of_a_held_payment_goes_to_the_success_page(): void
    {
        $this->respond_order(['amount' => 1]);

        $this->assert_redirect($this->make_provider()->handle_browser_return(static::REFERENCE), static::SUCCESS_URL);
        $this->assertSame(1, $this->count_order_calls('mark_as_on_hold'));
    }

    public function test_any_error_in_the_return_goes_home(): void
    {
        $this->find_throws = new \Error('database is down');

        $response = $this->make_provider()->handle_browser_return(static::REFERENCE);

        $this->assert_redirect($response, static::HOME_URL);
        $this->assert_logged('critical', 'browser return failed: database is down');
    }

    // 6. Webhook.

    public function test_webhook_with_a_valid_signature_settles(): void
    {
        $this->respond_order();
        $body = $this->event_body('ORDER_COMPLETED');
        $timestamp = '1765360800000';

        $handled = $this->make_provider($this->settings(['webhook_signing_secret' => static::SIGNING_SECRET]))
            ->handle_notification($body, $this->signature($body, $timestamp), $timestamp);

        $this->assertTrue($handled);
        $this->assertSame([], $this->logs_of('warning'));
        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
    }

    public function test_webhook_signature_list_matches_on_the_second_value(): void
    {
        $this->respond_order();
        $body = $this->event_body('ORDER_COMPLETED');
        $timestamp = '1765360800000';
        $header = 'v1=' . hash_hmac('sha256', 'v1.' . $timestamp . '.' . $body, 'old_secret') . ', ' . $this->signature($body, $timestamp);

        $this->make_provider($this->settings(['webhook_signing_secret' => static::SIGNING_SECRET]))
            ->handle_notification($body, $header, $timestamp);

        $this->assertSame([], $this->logs_of('warning'));
    }

    /**
     * @dataProvider wrong_signatures
     */
    public function test_wrong_signature_is_logged_and_the_api_decides(string $signature, string $timestamp): void
    {
        $this->respond_order();

        $handled = $this->make_provider($this->settings(['webhook_signing_secret' => static::SIGNING_SECRET]))
            ->handle_notification($this->event_body('ORDER_COMPLETED'), $signature, $timestamp);

        $this->assertTrue($handled);
        $this->assert_logged('warning', 'has no valid signature');
        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
    }

    public function wrong_signatures(): array
    {
        return [
            'wrong value' => ['v1=00', '1765360800000'],
            'signed with another timestamp' => ['v1=' . hash_hmac('sha256', 'v1.1.' . '{}', self::SIGNING_SECRET), '1765360800000'],
            'no header' => ['', ''],
        ];
    }

    public function test_manual_webhook_secret_checks_the_signature(): void
    {
        $this->respond_order();
        $body = $this->event_body('ORDER_COMPLETED');
        $timestamp = '1765360800000';
        $signature = 'v1=' . hash_hmac('sha256', 'v1.' . $timestamp . '.' . $body, 'wsk_manual');

        $this->make_provider($this->settings(['webhook_secret' => 'wsk_manual']))->handle_notification($body, $signature, $timestamp);

        $this->assertSame([], $this->logs_of('warning'));
        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
    }

    public function test_manual_webhook_secret_wins_over_a_registered_one(): void
    {
        $this->respond_order();
        $body = $this->event_body('ORDER_COMPLETED');
        $timestamp = '1765360800000';

        $this->make_provider($this->settings(['webhook_secret' => 'wsk_manual', 'webhook_signing_secret' => static::SIGNING_SECRET]))
            ->handle_notification($body, $this->signature($body, $timestamp), $timestamp);

        $this->assert_logged('warning', 'has no valid signature');
    }

    public function test_no_stored_secret_means_no_signature_check(): void
    {
        $this->respond_order();

        $this->make_provider()->handle_notification($this->event_body('ORDER_COMPLETED'), 'v1=00', '1');

        $this->assertSame([], $this->logs_of('warning'));
        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
    }

    public function test_order_failed_webhook_fails_the_payment(): void
    {
        $this->respond_order(['state' => 'failed', 'payments' => []]);

        $this->assertTrue($this->make_provider()->handle_notification($this->event_body('ORDER_FAILED'), '', ''));
        $this->assertSame([['mark_payment_as_failed', [7]]], $this->order_calls);
    }

    public function test_order_cancelled_webhook_fails_the_payment(): void
    {
        $this->respond_order(['state' => 'cancelled', 'payments' => []]);

        $this->assertTrue($this->make_provider()->handle_notification($this->event_body('ORDER_CANCELLED'), '', ''));
        $this->assertSame(1, $this->count_order_calls('mark_payment_as_failed'));
    }

    public function test_other_event_types_are_acknowledged_without_a_call(): void
    {
        $provider = $this->make_provider();

        $this->assertTrue($provider->handle_notification($this->event_body('ORDER_PAYMENT_DECLINED'), '', ''));
        $this->assertTrue($provider->handle_notification($this->event_body('ORDER_AUTHORISED'), '', ''));
        $this->assertSame([], $this->client_calls);
        $this->assertSame([], $this->order_calls);
    }

    public function test_refund_order_webhook_is_acknowledged_without_a_call(): void
    {
        $body = (string) wp_json_encode(['event' => 'ORDER_COMPLETED', 'order_id' => static::REFUND_ORDER_ID, 'merchant_order_ext_ref' => '7-r-' . str_repeat('a', 24)]);

        $this->assertTrue($this->make_provider()->handle_notification($body, '', ''));
        $this->assertSame([], $this->client_calls);
        $this->assertSame([], $this->order_calls);
    }

    public function test_webhook_for_another_revolut_order_is_acknowledged_without_a_call(): void
    {
        $body = (string) wp_json_encode(['event' => 'ORDER_COMPLETED', 'order_id' => '00000000-0000-4000-8000-000000000000', 'merchant_order_ext_ref' => static::REFERENCE]);

        $this->assertTrue($this->make_provider()->handle_notification($body, '', ''));
        $this->assertSame([], $this->client_calls);
        $this->assert_logged('warning', 'names another Revolut order than order 7 stores');
    }

    /**
     * @dataProvider bodies_without_an_event
     */
    public function test_body_without_an_event_is_acknowledged(string $body): void
    {
        $this->assertTrue($this->make_provider()->handle_notification($body, '', ''));
        $this->assertSame([], $this->client_calls);
    }

    public function bodies_without_an_event(): array
    {
        return [
            'not json' => ['event=ORDER_COMPLETED'],
            'empty' => [''],
            'no event' => ['{"order_id":"x"}'],
        ];
    }

    public function test_webhook_with_an_unknown_result_asks_for_a_retry(): void
    {
        $this->respond('get_order:' . static::REVOLUT_ORDER_ID, new RevolutUnknownResultException('Revolut did not give a clear result.'));

        $this->assertFalse($this->make_provider()->handle_notification($this->event_body('ORDER_COMPLETED'), '', ''));
        $this->assertSame([], $this->order_calls);
    }

    // 7. Payment checks.

    public function test_check_of_a_settled_order_makes_no_call_and_stops(): void
    {
        $this->prepare_paid_order();

        $this->make_provider()->run_payment_check(7, static::REFERENCE, static::REVOLUT_ORDER_ID, 0);

        $this->assertSame([], $this->client_calls);
        $this->assertSame([], $this->scheduled_checks);
    }

    public function test_check_settles_a_late_completion(): void
    {
        $this->respond_order();

        $this->make_provider()->run_payment_check(7, static::REFERENCE, static::REVOLUT_ORDER_ID, 2);

        $this->assertContains(['set_transaction_id', [7, static::REVOLUT_ORDER_ID]], $this->order_calls);
        $this->assertSame([], $this->scheduled_checks);
    }

    public function test_check_fails_a_failed_payment_and_stops(): void
    {
        $this->respond_order(['state' => 'failed', 'payments' => []]);

        $this->make_provider()->run_payment_check(7, static::REFERENCE, static::REVOLUT_ORDER_ID, 0);

        $this->assertSame([['mark_payment_as_failed', [7]]], $this->order_calls);
        $this->assertSame([], $this->scheduled_checks);
    }

    public function test_check_of_a_processing_payment_schedules_the_next_check(): void
    {
        $this->respond_order(['state' => 'processing', 'payments' => []]);

        $this->make_provider()->run_payment_check(7, static::REFERENCE, static::REVOLUT_ORDER_ID, 0);

        $this->assertSame([], $this->order_calls);
        $this->assertSame([[7, static::REFERENCE, static::REVOLUT_ORDER_ID, 1, 600]], $this->scheduled_checks);
    }

    public function test_check_with_an_unknown_result_schedules_the_next_check(): void
    {
        $this->respond('get_order:' . static::REVOLUT_ORDER_ID, new RevolutUnknownResultException('Revolut did not give a clear result.'));

        $this->make_provider()->run_payment_check(7, static::REFERENCE, static::REVOLUT_ORDER_ID, 3);

        $this->assertSame([[7, static::REFERENCE, static::REVOLUT_ORDER_ID, 4, 64800]], $this->scheduled_checks);
    }

    public function test_check_of_an_older_attempt_stops_and_reports_a_completed_order(): void
    {
        $old_id = '99999999-8888-4777-8666-555555555555';
        $this->respond('get_order:' . $old_id, $this->revolut_order(['id' => $old_id, 'merchant_order_data' => ['reference' => '7-ffffffffffff']]));

        $this->make_provider()->run_payment_check(7, '7-ffffffffffff', $old_id, 0);

        $this->assertSame([['get_order', [$old_id]]], $this->client_calls);
        $this->assertSame([], $this->order_calls);
        $this->assertSame([], $this->scheduled_checks);
        $this->assert_logged('critical', 'older attempt of order 7 is completed');
    }

    public function test_check_of_an_older_open_attempt_stops_without_a_log(): void
    {
        $old_id = '99999999-8888-4777-8666-555555555555';
        $this->respond('get_order:' . $old_id, $this->revolut_order(['id' => $old_id, 'state' => 'pending']));

        $this->make_provider()->run_payment_check(7, '7-ffffffffffff', $old_id, 0);

        $this->assertSame([], $this->scheduled_checks);
        $this->assertSame([], $this->logs_of('critical'));
    }

    public function test_check_of_a_missing_order_stops(): void
    {
        $this->make_provider()->run_payment_check(8, '8-a1b2c3d4e5f6', static::REVOLUT_ORDER_ID, 0);

        $this->assertSame([], $this->client_calls);
        $this->assertSame([], $this->scheduled_checks);
        $this->assert_logged('warning', 'found no order 8');
    }

    public function test_checks_use_all_five_delays_and_the_last_one_logs(): void
    {
        $this->respond_created_order();
        // The new attempt has a new reference, so this answer has no reference echo.
        $this->respond_order(['state' => 'pending', 'payments' => [], 'merchant_order_data' => null]);
        $provider = $this->make_provider();

        $provider->pay($this->order);
        [, $reference, $revolut_order_id] = $this->scheduled_checks[0];

        for ($check = 0; $check < count(RevolutConstant::PAYMENT_CHECK_DELAYS_SECONDS); $check++) {
            $provider->run_payment_check(7, $reference, $revolut_order_id, $check);
        }

        $this->assertSame([300, 600, 2700, 18000, 64800], array_column($this->scheduled_checks, 4));
        $this->assertSame([0, 1, 2, 3, 4], array_column($this->scheduled_checks, 3));
        $this->assert_logged('warning', 'The scheduled checks have ended');
    }

    // 8. Refunds.

    /**
     * @dataProvider refund_amounts
     */
    public function test_refund_sends_the_amount_and_stays_pending(string $currency, int $total, int $amount): void
    {
        $this->order->currency_code = $currency;
        $this->order->invoiced_total = $total;
        $this->prepare_paid_order();
        $refund = $this->make_refund($amount);
        $this->recorded_refunds = [$refund];
        $this->respond('create_refund', $this->refund_order(['amount' => $amount, 'currency' => $currency]));

        $this->assertTrue($this->make_provider()->refund($this->order, $refund));

        [$method, [$revolut_order_id, $payload, $key]] = $this->client_calls[0];
        $this->assertSame('create_refund', $method);
        $this->assertSame(static::REVOLUT_ORDER_ID, $revolut_order_id);
        $this->assertSame([
            'amount' => $amount,
            'currency' => $currency,
            'description' => 'Refund for order #1007',
            'merchant_order_data' => ['reference' => $key],
        ], $payload);
        $this->assertMatchesRegularExpression('/^7-r-[a-f0-9]{24}$/', $key);
        $this->assertSame([['refund_id' => static::REFUND_ORDER_ID]], $this->refund_row_updates);
        $this->assertSame([[7, 1, 0, 60]], $this->scheduled_refund_checks);
        $this->assertSame([], $this->refund_updates);
    }

    public function refund_amounts(): array
    {
        return [
            'full GBP' => ['GBP', 1050, 1050],
            'partial GBP' => ['GBP', 1050, 500],
            'full JPY' => ['JPY', 1500, 1500],
            'partial JPY' => ['JPY', 1500, 400],
        ];
    }

    public function test_refund_with_a_declined_payment_throws_the_decline_reason(): void
    {
        $this->prepare_paid_order();
        $this->respond('create_refund', $this->refund_order(['payments' => [['id' => 'rp-1', 'state' => 'declined', 'decline_reason' => 'insufficient_balance']]]));

        try {
            $this->make_provider()->refund($this->order, $this->make_refund(500));
            $this->fail('refund() did not throw.');
        } catch (Exception $e) {
            $this->assertStringContainsString('Revolut declined the refund: insufficient_balance', $e->getMessage());
        }

        $this->assertSame([], $this->refund_row_updates);
        $this->assertSame([], $this->scheduled_refund_checks);
    }

    public function test_refund_order_in_a_failed_state_throws_the_state(): void
    {
        $this->prepare_paid_order();
        $this->respond('create_refund', $this->refund_order(['state' => 'failed']));

        $this->expectExceptionMessage('Revolut declined the refund: failed');

        $this->make_provider()->refund($this->order, $this->make_refund(500));
    }

    /**
     * @dataProvider rejected_refunds
     */
    public function test_rejected_refund_throws_the_revolut_message(string $message): void
    {
        $this->prepare_paid_order();
        $this->respond('create_refund', new RevolutRejectedException($message));

        try {
            $this->make_provider()->refund($this->order, $this->make_refund(500));
            $this->fail('refund() did not throw.');
        } catch (Exception $e) {
            $this->assertStringContainsString('Revolut Refund Error: ' . $message, $e->getMessage());
        }

        $this->assertSame([], $this->refund_row_updates);
        $this->assertSame([], $this->scheduled_refund_checks);
    }

    public function rejected_refunds(): array
    {
        return [
            '400 declined card refund' => ['The refund was declined by the card issuer'],
            '409 conflict' => ['Order is in a state that does not allow refunds'],
            '422 amount too large' => ['Refund amount exceeds the remaining amount'],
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
            $this->assertStringContainsString('did not confirm the refund. Try again in the same hour', $e->getMessage());
        }

        $this->assertSame([], $this->refund_row_updates);
        $this->assertSame([], $this->scheduled_refund_checks);
    }

    public function unclear_refunds(): array
    {
        return [
            'unknown result' => [new RevolutUnknownResultException('Revolut did not give a clear result.')],
            'no id' => [['state' => 'processing']],
            'id that is not a uuid' => [['id' => 'abc', 'state' => 'processing']],
        ];
    }

    public function test_refund_key_is_the_same_on_a_repeat_in_the_same_hour_only(): void
    {
        $this->prepare_paid_order();
        $this->respond('create_refund', $this->refund_order());
        $provider = $this->make_provider();

        $provider->refund($this->order, $this->make_refund(500));
        $provider->refund($this->order, $this->make_refund(500));
        $this->key_window = '2026121011';
        $provider->refund($this->order, $this->make_refund(500));

        $keys = array_map(fn($call) => $call[1][2], $this->client_calls);
        $references = array_map(fn($call) => $call[1][1]['merchant_order_data']['reference'], $this->client_calls);
        $this->assertSame($keys, $references);
        $this->assertSame($keys[0], $keys[1]);
        $this->assertNotSame($keys[0], $keys[2]);
    }

    public function test_second_partial_refund_gets_a_new_key(): void
    {
        $this->prepare_paid_order();
        $this->respond('create_refund', $this->refund_order());
        $provider = $this->make_provider();

        $provider->refund($this->order, $this->make_refund(500, 1));
        $this->recorded_refunds = [$this->make_refund(500, 1)];
        $provider->refund($this->order, $this->make_refund(500, 2));

        $this->assertNotSame($this->client_calls[0][1][2], $this->client_calls[1][1][2]);
    }

    /**
     * @dataProvider missing_transaction_ids
     */
    public function test_refund_without_a_revolut_order_id_throws_without_a_call(?string $transaction_id): void
    {
        $this->prepare_paid_order();
        $this->order->payment_transaction_id = $transaction_id;

        try {
            $this->make_provider()->refund($this->order, $this->make_refund(500));
            $this->fail('refund() did not throw.');
        } catch (Exception $e) {
            $this->assertStringContainsString('no Revolut payment to refund', $e->getMessage());
        }

        $this->assertSame([], $this->client_calls);
    }

    public function missing_transaction_ids(): array
    {
        return [
            'missing' => [null],
            'empty' => [''],
            'not a uuid' => ['12345'],
        ];
    }

    // Refund checks.

    public function test_refund_check_completes_a_completed_refund(): void
    {
        $this->seed_pending_refund();
        $this->respond('get_order:' . static::REFUND_ORDER_ID, $this->refund_order(['state' => 'completed']));

        $this->make_provider()->run_refund_check(7, 1, 0);

        $this->assertSame([['get_order', [static::REFUND_ORDER_ID]]], $this->client_calls);
        $this->assertSame(RefundStatus::COMPLETED, $this->refund_update_status());
        $this->assertSame([], $this->scheduled_refund_checks);
    }

    /**
     * @dataProvider declined_refund_orders
     */
    public function test_refund_check_cancels_a_declined_refund(array $overrides, string $reason): void
    {
        $this->seed_pending_refund();
        $this->respond('get_order:' . static::REFUND_ORDER_ID, $this->refund_order($overrides));

        $this->make_provider()->run_refund_check(7, 1, 0);

        $this->assertSame(RefundStatus::CANCELLED, $this->refund_update_status());
        $this->assertSame([], $this->scheduled_refund_checks);
        $this->assert_logged('warning', 'declined refund 1 of order 7: ' . $reason);
    }

    public function declined_refund_orders(): array
    {
        return [
            'failed' => [['state' => 'failed'], 'failed'],
            'cancelled' => [['state' => 'cancelled'], 'cancelled'],
            'declined payment' => [['payments' => [['id' => 'rp-1', 'state' => 'declined', 'decline_reason' => 'refund_window_expired']]], 'refund_window_expired'],
        ];
    }

    public function test_refund_check_of_a_processing_refund_checks_again(): void
    {
        $this->seed_pending_refund();
        $this->respond('get_order:' . static::REFUND_ORDER_ID, $this->refund_order());

        $this->make_provider()->run_refund_check(7, 1, 1);

        $this->assertSame([], $this->refund_updates);
        $this->assertSame([[7, 1, 2, 18000]], $this->scheduled_refund_checks);
    }

    public function test_refund_check_with_an_unknown_result_checks_again(): void
    {
        $this->seed_pending_refund();
        $this->respond('get_order:' . static::REFUND_ORDER_ID, new RevolutUnknownResultException('Revolut did not give a clear result.'));

        $this->make_provider()->run_refund_check(7, 1, 0);

        $this->assertSame([], $this->refund_updates);
        $this->assertSame([[7, 1, 1, 3600]], $this->scheduled_refund_checks);
        $this->assert_logged('warning', 'refund check for refund 1 has no result');
    }

    public function test_refund_check_stops_for_a_missing_or_settled_row(): void
    {
        $provider = $this->make_provider();

        $provider->run_refund_check(7, 1, 0);
        $this->seed_pending_refund(RefundStatus::COMPLETED);
        $provider->run_refund_check(7, 1, 0);
        $this->seed_pending_refund(RefundStatus::CANCELLED);
        $provider->run_refund_check(7, 1, 0);
        $this->seed_pending_refund(RefundStatus::PENDING, null);
        $provider->run_refund_check(7, 1, 0);
        $provider->run_refund_check(8, 1, 0);

        $this->assertSame([], $this->client_calls);
        $this->assertSame([], $this->scheduled_refund_checks);
        $this->assertSame([], $this->refund_updates);
    }

    public function test_last_refund_check_logs_a_warning(): void
    {
        $this->seed_pending_refund();
        $this->respond('get_order:' . static::REFUND_ORDER_ID, $this->refund_order());

        $this->make_provider()->run_refund_check(7, 1, count(RevolutConstant::REFUND_CHECK_DELAYS_SECONDS) - 1);

        $this->assertSame([], $this->scheduled_refund_checks);
        $this->assert_logged('warning', 'refund 1 of order 7 has no final state');
    }

    public function test_refund_checks_use_all_six_delays(): void
    {
        $this->prepare_paid_order();
        $refund = $this->make_refund(500);
        $this->recorded_refunds = [$refund];
        $this->respond('create_refund', $this->refund_order());
        $this->respond('get_order:' . static::REFUND_ORDER_ID, $this->refund_order());
        $provider = $this->make_provider();

        $provider->refund($this->order, $refund);
        $refund->status = RefundStatus::PENDING;
        $refund->refund_id = static::REFUND_ORDER_ID;

        for ($check = 0; $check < count(RevolutConstant::REFUND_CHECK_DELAYS_SECONDS); $check++) {
            $provider->run_refund_check(7, 1, $check);
        }

        $this->assertSame([60, 3600, 18000, 64800, 172800, 345600], array_column($this->scheduled_refund_checks, 3));
        $this->assert_logged('warning', 'has no final state');
    }

    // Secrets.

    public function test_no_log_entry_holds_the_key_or_the_signing_secret(): void
    {
        $this->respond('create_order', new RevolutRejectedException('Unauthorized'));
        $this->respond('get_order:' . static::REVOLUT_ORDER_ID, new RevolutUnknownResultException('Revolut did not give a clear result.'));
        $provider = $this->make_provider($this->settings(['webhook_signing_secret' => static::SIGNING_SECRET]));

        try {
            $provider->pay($this->order);
        } catch (Exception $e) {
            $this->assertStringNotContainsString(static::KEY, $e->getMessage());
        }
        $provider->handle_browser_return(static::REFERENCE);
        $provider->handle_notification($this->event_body('ORDER_COMPLETED'), 'v1=00', '1');

        $this->assertNotEmpty($this->logs);
        foreach ($this->logs as $log) {
            $this->assertStringNotContainsString(static::KEY, $log[1]);
            $this->assertStringNotContainsString(static::SIGNING_SECRET, $log[1]);
        }
    }

    // Fakes and helpers.

    /**
     * Record a client call and return its queued answer. The last queued answer repeats.
     *
     * @param string     $method
     * @param array      $arguments
     * @param string     $key      The answer key, the method name by default.
     * @param mixed|null $fallback The answer when none is queued.
     * @return mixed
     */
    public function client_answer(string $method, array $arguments, ?string $key = null, $fallback = null)
    {
        $this->client_calls[] = [$method, $arguments];
        $key = $key ?? $method;

        if (!isset($this->answers[$key])) {
            if ($fallback !== null) {
                return $fallback;
            }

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

    protected function bind_fakes(): void
    {
        $this->bind_money_dependencies('GBP');

        $test = $this;

        $this->client = new class($test) extends RevolutClient {
            protected $test;

            public function __construct($test)
            {
                $this->test = $test;
            }

            public function create_order(array $payload): array
            {
                return $this->test->client_answer('create_order', [$payload]);
            }

            public function get_order(string $order_id): array
            {
                return $this->test->client_answer('get_order', [$order_id], 'get_order:' . $order_id);
            }

            public function create_refund(string $order_id, array $payload, string $idempotency_key): array
            {
                return $this->test->client_answer('create_refund', [$order_id, $payload, $idempotency_key]);
            }

            public function list_webhooks(): array
            {
                return $this->test->client_answer('list_webhooks', [], null, []);
            }

            public function create_webhook(string $url, array $events): array
            {
                return $this->test->client_answer('create_webhook', [$url, $events]);
            }

            public function delete_webhook(string $webhook_id): void
            {
                $this->test->client_answer('delete_webhook', [$webhook_id], null, []);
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

        $option = new class($test) {
            protected $test;

            public function __construct($test)
            {
                $this->test = $test;
            }

            public function set($name, $value, $autoload = null, $with_prefix = true)
            {
                $this->test->option_sets[] = [$name, $value];

                return true;
            }

            public function get($name, $default = null, $with_prefix = true)
            {
                return $default;
            }
        };

        $container = Container::get_instance();
        $container->instance('app', $container);
        $container->bind('log', fn() => $log);
        $container->bind('db', fn() => $db);
        $container->bind('option', fn() => $option);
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

    protected function revolut_order(array $overrides = []): array
    {
        return array_replace([
            'id' => static::REVOLUT_ORDER_ID,
            'token' => 'public-token',
            'type' => 'payment',
            'state' => 'completed',
            'amount' => 1050,
            'currency' => 'GBP',
            'outstanding_amount' => 0,
            'merchant_order_data' => ['reference' => static::REFERENCE],
            'customer' => ['email' => 'buyer@example.com', 'full_name' => 'Jane Smith'],
            'payments' => [
                [
                    'id' => 'pay-0',
                    'state' => 'declined',
                    'decline_reason' => 'insufficient_funds',
                    'fees' => [['type' => 'acquiring', 'amount' => 99, 'currency' => 'GBP']],
                ],
                [
                    'id' => 'pay-1',
                    'state' => 'completed',
                    'risk_level' => 'low',
                    'payment_method' => ['type' => 'card', 'card_last_four' => '4242', 'card_brand' => 'visa'],
                    'fees' => [
                        ['type' => 'acquiring', 'amount' => 25, 'currency' => 'GBP'],
                        ['type' => 'fx', 'amount' => 10, 'currency' => 'gbp'],
                        ['type' => 'acquiring', 'amount' => 7, 'currency' => 'EUR'],
                        ['type' => 'odd', 'amount' => '3', 'currency' => 'GBP'],
                    ],
                ],
            ],
        ], $overrides);
    }

    protected function respond_order(array $overrides = []): void
    {
        $this->respond('get_order:' . static::REVOLUT_ORDER_ID, $this->revolut_order($overrides));
    }

    protected function respond_created_order(): void
    {
        $this->respond('create_order', [
            'id' => static::REVOLUT_ORDER_ID,
            'token' => 'public-token',
            'type' => 'payment',
            'state' => 'pending',
            'amount' => 1050,
            'currency' => 'GBP',
            'checkout_url' => static::CHECKOUT_URL,
        ]);
    }

    protected function refund_order(array $overrides = []): array
    {
        return array_replace([
            'id' => static::REFUND_ORDER_ID,
            'type' => 'refund',
            'state' => 'processing',
            'amount' => 500,
            'currency' => 'GBP',
            'payments' => [],
        ], $overrides);
    }

    protected function created_webhook(): array
    {
        return ['id' => 'wh-new', 'url' => $this->webhook_url, 'events' => static::EVENTS, 'signing_secret' => static::SIGNING_SECRET];
    }

    protected function respond_webhooks(): void
    {
        $this->respond('list_webhooks', [
            ['id' => 'wh-old', 'url' => static::WEBHOOK_URL, 'events' => static::EVENTS],
            ['id' => 'wh-other', 'url' => 'https://other.test/hook', 'events' => static::EVENTS],
        ]);
        $this->respond('create_webhook', $this->created_webhook());
    }

    protected function created_payload(): array
    {
        $this->assertSame('create_order', $this->client_calls[0][0]);

        return $this->client_calls[0][1][0];
    }

    protected function event_body(string $event): string
    {
        return (string) wp_json_encode(['event' => $event, 'order_id' => static::REVOLUT_ORDER_ID, 'merchant_order_ext_ref' => static::REFERENCE]);
    }

    protected function signature(string $body, string $timestamp): string
    {
        return 'v1=' . hash_hmac('sha256', 'v1.' . $timestamp . '.' . $body, static::SIGNING_SECRET);
    }

    protected function settings(array $overrides = []): array
    {
        return array_merge([
            'secret_key' => static::KEY,
            'sandbox' => true,
        ], $overrides);
    }

    protected function make_provider(?array $settings = null, bool $enabled = true): Revolut
    {
        $provider = new class($this) extends Revolut {
            protected $test;

            public function __construct($test)
            {
                $this->test = $test;
                $this->id = 'revolut';
                $this->settings_key = 'revolut';
                $this->title = 'Revolut';
                $this->init_admin_fields();
            }

            public function webhook_url()
            {
                return $this->test->webhook_url;
            }

            protected function make_client(string $secret_key, bool $sandbox): RevolutClient
            {
                $this->test->made_clients[] = [$secret_key, $sandbox];

                return $this->test->client;
            }

            protected function dispatch_payment_check(int $order_id, string $reference, string $revolut_order_id, int $check, int $delay): void
            {
                if ($this->test->dispatch_fails) {
                    throw new Exception('queue table is missing');
                }

                $this->test->scheduled_checks[] = [$order_id, $reference, $revolut_order_id, $check, $delay];
            }

            protected function dispatch_refund_check(int $order_id, int $refund_id, int $check, int $delay): void
            {
                $this->test->scheduled_refund_checks[] = [$order_id, $refund_id, $check, $delay];
            }

            protected function refund_key_window(): string
            {
                return $this->test->key_window;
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
            protected $revolut_test;

            public function __construct($test = null)
            {
                parent::__construct();

                $this->revolut_test = $test;
            }

            public function refunds()
            {
                return new class($this->revolut_test) {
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
        $order->payment_provider = 'revolut';
        $order->payment_status = PaymentStatus::UNPAID;
        $order->order_status = OrderStatus::PENDING;
        $order->currency_code = 'GBP';
        $order->invoiced_total = 1050;
        $order->invoiced_shipping_total = 200;
        $order->billing_first_name = 'Jane';
        $order->billing_last_name = 'Smith';
        $order->billing_email = 'jane@example.com';
        $order->billing_phone = '+44 7700 900123';
        $order->shipping_first_name = 'John';
        $order->shipping_last_name = 'Doe';
        $order->shipping_email = '';
        $order->shipping_phone = '';
        $order->shipping_address_line1 = '1 High Street';
        $order->shipping_address_line2 = 'Flat 2';
        $order->shipping_state = 'Greater London';
        $order->shipping_city = 'London';
        $order->shipping_country = 'gb';
        $order->shipping_postal_code = 'SW1A 1AA';
        $order->customer_first_name = '';
        $order->customer_last_name = '';
        $order->customer_email = '';
        $order->customer_phone = '';
        $order->items = [
            (object) ['product_name' => 'T-shirt', 'is_physical_product' => true, 'quantity' => 2, 'invoiced_price' => 300, 'invoiced_total' => 600],
            (object) ['product_name' => 'Gift card', 'is_physical_product' => false, 'quantity' => 1, 'invoiced_price' => 250, 'invoiced_total' => 250],
        ];
        $order->payment_metadata = ['gateway' => [
            'reference' => static::REFERENCE,
            'revolut_order_id' => static::REVOLUT_ORDER_ID,
            'amount' => 1050,
            'currency' => 'GBP',
            'sandbox' => true,
        ]];

        return $order;
    }

    protected function make_refund(int $minor, int $id = 1): Refund
    {
        $refund = new class($this) extends Refund {
            protected $revolut_test;

            public function __construct($test = null)
            {
                parent::__construct();

                $this->revolut_test = $test;
            }

            public function update(array $attributes = [], array $options = [])
            {
                $this->revolut_test->refund_row_updates[] = $attributes;

                return true;
            }
        };

        $refund->id = $id;
        $refund->invoiced_amount = $minor;
        $refund->reason = 'Damaged item';

        return $refund;
    }

    protected function seed_pending_refund(string $status = RefundStatus::PENDING, ?string $refund_order_id = self::REFUND_ORDER_ID): void
    {
        $this->prepare_paid_order();
        $refund = $this->make_refund(500);
        $refund->status = $status;
        $refund->refund_id = $refund_order_id;
        $refund->order_id = 7;
        $this->recorded_refunds = [$refund];
    }

    protected function prepare_paid_order(): void
    {
        $this->order->payment_status = PaymentStatus::PAID;
        $this->order->payment_transaction_id = static::REVOLUT_ORDER_ID;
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
