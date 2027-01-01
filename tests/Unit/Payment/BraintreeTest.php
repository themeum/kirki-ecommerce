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
use Kirki\Ecommerce\Framework\Http\RedirectResponse;
use Kirki\Ecommerce\Framework\Route;
use Kirki\Ecommerce\Payments\Braintree;
use Kirki\Ecommerce\Payments\BraintreeCheckout;
use Kirki\Ecommerce\Payments\BraintreeConstant;
use Kirki\Ecommerce\Tests\Unit\TestCase;

foreach (['BraintreeConstant', 'BraintreeQuery', 'BraintreeRejectedException', 'BraintreeUnknownResultException', 'BraintreeClient', 'BraintreeTransactionBuilder', 'BraintreeCheckout', 'BraintreeWebhookVerifier', 'BraintreePaymentCheckJob', 'BraintreeRefundCheckJob', 'Braintree'] as $braintree_class) {
    require_once dirname(__DIR__, 3) . '/payments/kirki-ecommerce-braintree/src/' . $braintree_class . '.php';
}

class BraintreeTest extends TestCase
{
    const WEBHOOK_URL = 'https://shop.test/wp-json/kirki/payment/webhook/braintree';
    const ASSET_BASE_URL = 'https://shop.test/wp-content/plugins/kirki-ecommerce-braintree/assets/';
    const UUID = 'uuid-1';
    const ATTEMPT = '7-a1b2c3d4e5f6';
    const OTHER_ATTEMPT = '7-ffffffffffff';
    const TRANSACTION_ID = 'dHJhbnNhY3Rpb25fYWJjMTIz';
    const REFUND_ID = 'cmVmdW5kXzE';
    const PAYMENT_ID = 'PAYID-1';
    const NONCE = 'tokencc_bh_abc123';
    const DEVICE_DATA = '{"correlation_id":"corr-1"}';
    const PUBLIC_KEY = 'public-key-1';
    const PRIVATE_KEY = 'private-key-SECRET-1';
    const SUCCESS_URL = 'https://shop.test/checkout?order=success&uuid=uuid-1';
    const FAILED_URL = 'https://shop.test/checkout?order=failed&uuid=uuid-1';
    const HOME_URL = 'https://shop.test';
    const UUID_PATTERN = '/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/';

    const OP_ACCOUNTS = 'KirkiBraintreeMerchantAccounts';
    const OP_CLIENT_TOKEN = 'KirkiBraintreeClientToken';
    const OP_CARD = 'KirkiBraintreeChargeCreditCard';
    const OP_PAYMENT_METHOD = 'KirkiBraintreeChargePaymentMethod';
    const OP_VAULT = 'KirkiBraintreeVaultUsBankAccount';
    const OP_BANK_CHARGE = 'KirkiBraintreeChargeUsBankAccount';
    const OP_SEARCH = 'KirkiBraintreeFindTransactions';
    const OP_NODE = 'KirkiBraintreeNode';
    const OP_REFUND = 'KirkiBraintreeRefundTransaction';
    const OP_REVERSE = 'KirkiBraintreeReverseTransaction';

    const CHARGE_FIELDS = [
        self::OP_CARD => 'chargeCreditCard',
        self::OP_PAYMENT_METHOD => 'chargePaymentMethod',
        self::OP_BANK_CHARGE => 'chargeUsBankAccount',
    ];

    /** @var array<int, array<string, mixed>> */
    public $http_calls = [];

    /** @var string[] Gateway calls and scheduled checks, in the order they happened. */
    public $events = [];

    /** @var array<string, array<int, array{0: int, 1: mixed}>> */
    public $responses = [];

    /** @var string[] Operations that were sent without a queued answer. */
    public $unanswered = [];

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

    /** @var array<int, array> */
    public $scheduled_checks = [];

    /** @var array<int, array> */
    public $scheduled_refund_checks = [];

    /** @var bool */
    public $dispatch_fails = false;

    /** @var callable|null Runs after the lock, to act as another request that finished first. */
    public $after_lock = null;

    /** @var array<int, Refund> */
    public $recorded_refunds = [];

    /** @var array<int, mixed> */
    public $refund_updates = [];

    /** @var string */
    public $key_window = '2026120210';

    /** @var array<string, mixed> */
    public $cache = [];

    /** @var array<int, array{0: string, 1: mixed, 2: mixed}> */
    public $cache_puts = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->order = $this->make_order();
        $this->bind_fakes();
    }

    protected function assertPostConditions(): void
    {
        $this->assertSame([], $this->unanswered, 'Every Braintree call must have a queued answer.');
    }

    protected function tearDown(): void
    {
        $router = new \ReflectionProperty(Route::class, 'site_router');
        $router->setAccessible(true);
        $router->setValue(null, null);
        $_POST = [];
        $_GET = [];
        unset($_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_USER_AGENT'], $GLOBALS['kirki_test_blog_name']);

        parent::tearDown();
    }

    // Provider and settings.

    public function test_provider_is_online_with_id_braintree(): void
    {
        $provider = $this->make_provider();

        $this->assertSame('braintree', $provider->id());
        $this->assertFalse($provider->is_offline());
    }

    public function test_admin_fields_define_the_keys_the_google_merchant_id_and_the_sandbox_switch(): void
    {
        $fields = [];

        foreach ($this->make_provider()->admin_fields() as $field) {
            $fields[$field['name']] = $field['type'];
        }

        $this->assertSame([
            'public_key' => 'text',
            'private_key' => 'password',
            'google_merchant_id' => 'text',
            'sandbox' => 'checkbox',
        ], $fields);
    }

    public function test_missing_sandbox_value_uses_the_sandbox_api(): void
    {
        $settings = $this->settings();
        unset($settings['sandbox']);
        $this->answer_accounts();

        $this->make_provider($settings)->supported_currencies();

        $this->assertSame(BraintreeConstant::SANDBOX_API_URL, $this->http_calls[0]['url']);
    }

    public function test_sandbox_off_uses_the_live_api(): void
    {
        $this->answer_accounts();

        $this->make_provider(array_merge($this->settings(), ['sandbox' => false]))->supported_currencies();

        $this->assertSame(BraintreeConstant::LIVE_API_URL, $this->http_calls[0]['url']);
    }

    public function test_settings_accept_partial_saves(): void
    {
        $provider = $this->make_provider();

        $this->assertTrue($this->call($provider, 'validate_settings', [[]]));
        $this->assertTrue($this->call($provider, 'validate_settings', [['public_key' => 'pk']]));
        $this->assertTrue($this->call($provider, 'validate_settings', [['sandbox' => false]]));
        $this->assertTrue($this->call($provider, 'validate_settings', [['google_merchant_id' => '']]));
    }

    public function test_settings_reject_a_key_that_is_not_text(): void
    {
        try {
            $this->call($this->make_provider(), 'validate_settings', [['private_key' => ['not', 'text']]]);
            $this->fail('A validation error was expected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('private_key', $e->get_errors());
        }
    }

    public function test_sanitize_keeps_the_private_key_as_typed(): void
    {
        // The BOOL rule needs a WordPress function that the unit suite does not load.
        $sanitized = $this->call($this->make_provider(), 'sanitize_settings', [[
            'public_key' => ' <b>pk</b> ',
            'private_key' => "  ab<c>&\"d%20e  \n",
        ]]);

        $this->assertSame('pk', $sanitized['public_key']);
        $this->assertSame('ab<c>&"d%20e', $sanitized['private_key']);
    }

    public function test_sanitize_cleans_the_google_merchant_id(): void
    {
        $sanitized = $this->call($this->make_provider(), 'sanitize_settings', [['google_merchant_id' => " <b>BCR2DN4T</b>\n"]]);

        $this->assertSame('BCR2DN4T', $sanitized['google_merchant_id']);
    }

    // Merchant accounts and currencies.

    public function test_supported_currencies_are_the_currencies_of_the_active_accounts(): void
    {
        $this->answer_accounts();

        $this->assertSame(['USD', 'EUR'], $this->make_provider()->supported_currencies());
    }

    public function test_suspended_account_is_ignored(): void
    {
        $this->answer_accounts([
            $this->account('usd-account', 'USD', true),
            $this->account('eur-account', 'EUR', false, 'SUSPENDED'),
        ]);

        $this->assertSame(['USD'], $this->make_provider()->supported_currencies());
    }

    public function test_default_account_is_chosen_for_its_currency(): void
    {
        $this->answer_accounts([
            $this->account('usd-second', 'USD', false),
            $this->account('usd-main', 'USD', true),
            $this->account('eur-first', 'EUR', false),
            $this->account('eur-second', 'EUR', false),
        ]);
        $provider = $this->make_provider();

        $this->assertSame('usd-main', $this->call($provider, 'merchant_account_for', ['USD']));
        $this->assertSame('eur-first', $this->call($provider, 'merchant_account_for', ['EUR']));
    }

    public function test_empty_credentials_give_no_restriction_without_a_call(): void
    {
        $provider = $this->make_provider(array_merge($this->settings(), ['public_key' => '']));

        $this->assertSame([], $provider->supported_currencies());
        $this->assertSame([], $this->http_calls);
    }

    public function test_failed_account_lookup_gives_no_restriction_and_is_cached_for_five_minutes(): void
    {
        $this->answer_status(self::OP_ACCOUNTS, 500);
        $provider = $this->make_provider();

        $this->assertSame([], $provider->supported_currencies());
        $this->assertSame([], $provider->supported_currencies());

        $this->assertCount(1, $this->http_calls);
        $this->assertSame([[$this->cache_key(), ['failed' => true], BraintreeConstant::CURRENCY_FAILURE_CACHE_SECONDS]], $this->cache_puts);
        $this->assertSame(300, BraintreeConstant::CURRENCY_FAILURE_CACHE_SECONDS);
        $this->assert_logged('warning', 'merchant accounts cannot be read');
    }

    public function test_account_list_is_cached_for_twelve_hours_by_environment_and_public_key(): void
    {
        $this->answer_accounts();

        $this->make_provider()->supported_currencies();

        $this->assertSame(BraintreeConstant::CURRENCY_CACHE_KEY_PREFIX . md5('sandbox|' . self::PUBLIC_KEY), $this->cache_puts[0][0]);
        $this->assertSame(43200, $this->cache_puts[0][2]);
    }

    public function test_cached_account_list_makes_no_call(): void
    {
        $this->cache[$this->cache_key()] = ['accounts' => [['id' => 'usd-account', 'currencyCode' => 'USD', 'isDefault' => true]]];

        $this->assertSame(['USD'], $this->make_provider()->supported_currencies());
        $this->assertSame([], $this->http_calls);
    }

    public function test_currency_without_an_account_is_not_supported(): void
    {
        $this->answer_accounts();
        $provider = $this->make_provider();

        $this->assertFalse($provider->supports_currency('JPY'));
        $this->assertTrue($provider->supports_currency('eur'));
    }

    // Starting a payment.

    public function test_pay_stores_the_attempt_amount_currency_and_merchant_account(): void
    {
        $this->answer_pay_calls();

        $this->make_provider()->pay($this->order);
        $stored = $this->gateway_data();

        $this->assertMatchesRegularExpression('/^7-[a-f0-9]{12}$/', $stored['attempt']);
        $this->assertSame('25.00', $stored['amount']);
        $this->assertSame('USD', $stored['currency']);
        $this->assertSame('usd-account', $stored['merchant_account_id']);
        $this->assertSame(BraintreeCheckout::ach_mandate_text('Test Store'), $stored['ach_mandate']);
    }

    public function test_pay_stores_a_jpy_amount_without_decimals_and_no_ach_mandate(): void
    {
        $this->use_jpy_order(1000);
        $this->answer_accounts([$this->account('jpy-account', 'JPY', true)]);
        $this->answer_client_token();

        $this->make_provider()->pay($this->order);
        $stored = $this->gateway_data();

        $this->assertSame('1000', $stored['amount']);
        $this->assertSame('JPY', $stored['currency']);
        $this->assertSame('jpy-account', $stored['merchant_account_id']);
        $this->assertArrayNotHasKey('ach_mandate', $stored);
    }

    public function test_pay_makes_a_new_attempt_each_time(): void
    {
        $this->answer_pay_calls();
        $provider = $this->make_provider();

        $provider->pay($this->order);
        $first = $this->gateway_data()['attempt'];
        $provider->pay($this->order);

        $this->assertNotSame($first, $this->gateway_data()['attempt']);
    }

    public function test_pay_creates_the_client_token_for_the_merchant_account_of_the_currency(): void
    {
        $this->use_eur_order();
        $this->answer_pay_calls();

        $this->make_provider()->pay($this->order);

        $this->assertSame(['input' => ['clientToken' => ['merchantAccountId' => 'eur-account']]], $this->variables_of(self::OP_CLIENT_TOKEN));
    }

    public function test_pay_creates_a_default_account_client_token_when_the_account_lookup_failed(): void
    {
        $this->answer_status(self::OP_ACCOUNTS, 500);
        $this->answer_client_token();

        $this->make_provider()->pay($this->order);

        $this->assertStringContainsString('"clientToken":{}', $this->calls_of(self::OP_CLIENT_TOKEN)[0]['raw_body']);
        $this->assertSame('', $this->gateway_data()['merchant_account_id']);
    }

    public function test_pay_returns_the_client_script_and_the_add_on_files_without_a_form(): void
    {
        $this->answer_pay_calls();

        $action = $this->make_provider()->pay($this->order);

        $this->assertSame(PaymentActionType::HTML, $action->type);
        $this->assertStringContainsString('<script src="https://js.braintreegateway.com/web/3.148.0/js/client.min.js"></script>', $action->value);
        $this->assertStringContainsString('<script src="' . self::ASSET_BASE_URL . 'checkout.js?ver=1"></script>', $action->value);
        $this->assertStringContainsString('<link rel="stylesheet" href="' . self::ASSET_BASE_URL . 'checkout.css?ver=1">', $action->value);
        $this->assertStringContainsString('<script>kirkiBraintreeCheckout(', $action->value);
        $this->assertStringNotContainsString('<form', $action->value);
    }

    public function test_pay_config_carries_the_token_attempt_amount_and_return_urls(): void
    {
        $this->answer_pay_calls();

        $config = $this->checkout_config($this->make_provider()->pay($this->order)->value);
        $attempt = $this->gateway_data()['attempt'];

        $this->assertSame('client-token-1', $config['clientToken']);
        $this->assertSame($attempt, $config['attempt']);
        $this->assertSame('25.00', $config['amount']);
        $this->assertSame('USD', $config['currency']);
        $this->assertSame(self::WEBHOOK_URL . '?braintree_return=charge', $config['chargeUrl']);
        $this->assertSame(self::WEBHOOK_URL . '?braintree_return=local_start', $config['localStartUrl']);
        $this->assertSame(self::WEBHOOK_URL . '?braintree_return=local&attempt=' . $attempt, $config['localFallbackUrl']);
        $this->assertSame(self::FAILED_URL, $config['cancelUrl']);
    }

    public function test_pay_config_lists_every_component_script_with_its_url(): void
    {
        $this->answer_pay_calls();

        $scripts = $this->checkout_config($this->make_provider()->pay($this->order)->value)['scripts'];

        foreach (BraintreeConstant::SCRIPT_COMPONENTS as $component) {
            $this->assertSame(['url' => 'https://js.braintreegateway.com/web/3.148.0/js/' . $component . '.min.js'], $scripts[$component]);
        }

        $this->assertSame(['url' => 'https://pay.google.com/gp/p/js/pay.js'], $scripts['google-pay']);
    }

    public function test_pay_config_offers_only_the_local_methods_of_the_order_currency(): void
    {
        $this->use_eur_order();
        $this->answer_pay_calls();

        $config = $this->checkout_config($this->make_provider()->pay($this->order)->value);

        $this->assertSame(['ideal', 'bancontact', 'eps', 'p24', 'mybank'], array_column($config['localMethods'], 'type'));
        $this->assertNull($config['ach']);
        $this->assertFalse($config['venmoAllowed']);
    }

    public function test_pay_config_offers_no_local_method_when_the_order_has_no_customer_name(): void
    {
        $this->use_eur_order();
        $this->order->billing_last_name = '';
        $this->order->shipping_last_name = '';
        $this->order->customer_last_name = '';
        $this->answer_pay_calls();

        $config = $this->checkout_config($this->make_provider()->pay($this->order)->value);

        $this->assertSame([], $config['localMethods']);
    }

    public function test_pay_config_for_usd_offers_ach_with_the_store_mandate_and_venmo(): void
    {
        $this->answer_pay_calls();

        $config = $this->checkout_config($this->make_provider()->pay($this->order)->value);

        $this->assertSame([], $config['localMethods']);
        $this->assertTrue($config['venmoAllowed']);
        $this->assertSame('Authorize and pay', $config['ach']['buttonLabel']);
        $this->assertStringContainsString('on behalf of Test Store', $config['ach']['mandateText']);
        $this->assertSame($this->gateway_data()['ach_mandate'], $config['ach']['mandateText']);
    }

    /**
     * @dataProvider environments
     */
    public function test_pay_config_carries_the_environment_and_the_google_merchant_id(bool $sandbox, string $environment): void
    {
        $this->answer_pay_calls();
        $settings = array_merge($this->settings(), ['sandbox' => $sandbox, 'google_merchant_id' => 'BCR2DN4T']);

        $config = $this->checkout_config($this->make_provider($settings)->pay($this->order)->value);

        $this->assertSame($environment, $config['environment']);
        $this->assertSame('BCR2DN4T', $config['googleMerchantId']);
    }

    public function environments(): array
    {
        return [
            'sandbox' => [true, 'sandbox'],
            'live' => [false, 'production'],
        ];
    }

    public function test_pay_escapes_markup_and_quotes_in_the_config(): void
    {
        $GLOBALS['kirki_test_blog_name'] = 'Ada\'s "Best" Shop';
        $name = 'Eve</script><script>alert(1)</script>"\'';
        $this->order->billing_first_name = $name;
        $this->answer_pay_calls();

        $markup = $this->make_provider()->pay($this->order)->value;
        $inline = $this->inline_config($markup);
        $config = $this->checkout_config($markup);

        $this->assertSame(3, substr_count($markup, '</script>'));
        $this->assertStringNotContainsString('<', $inline);
        $this->assertStringNotContainsString('\'', $inline);
        $this->assertStringContainsString('\\u003C/script\\u003E', $inline);
        $this->assertSame($name, $config['localPayment']['givenName']);
        $this->assertSame('Ada\'s "Best" Shop', $config['storeName']);
    }

    public function test_pay_holds_no_private_key_in_the_markup(): void
    {
        $this->answer_pay_calls();

        $markup = $this->make_provider()->pay($this->order)->value;

        $this->assertStringNotContainsString(self::PRIVATE_KEY, $markup);
        $this->assertStringNotContainsString(base64_encode(self::PUBLIC_KEY . ':' . self::PRIVATE_KEY), $markup);
    }

    /**
     * @dataProvider pay_refusals
     */
    public function test_pay_refuses_and_logs_the_reason(string $case, string $message): void
    {
        $settings = $this->settings();
        $enabled = true;

        if ($case === 'disabled') {
            $enabled = false;
        } elseif ($case === 'missing credential') {
            $settings['private_key'] = '';
        } elseif ($case === 'unsupported currency') {
            $this->use_jpy_order(1000);
            $this->answer_accounts();
        } elseif ($case === 'rejected client token') {
            $this->answer_accounts();
            $this->reject(self::OP_CLIENT_TOKEN, 'Merchant account is not active.', 'VALIDATION');
        } else {
            $this->answer_accounts();
            $this->answer_status(self::OP_CLIENT_TOKEN, 500);
        }

        try {
            $this->make_provider($settings, $enabled)->pay($this->order);
            $this->fail('An exception was expected.');
        } catch (Exception $e) {
            $this->assertStringContainsString('Braintree Payment Error', $e->getMessage());
            $this->assertStringContainsString($message, $e->getMessage());
        }

        $this->assert_logged('error', 'could not start the payment of order 7: ' . $message);
    }

    public function pay_refusals(): array
    {
        return [
            'disabled' => ['disabled', 'Braintree is not enabled.'],
            'missing credential' => ['missing credential', 'Braintree credentials are missing.'],
            'unsupported currency' => ['unsupported currency', 'Braintree is not available in JPY. Accepts: USD, EUR.'],
            'rejected client token' => ['rejected client token', 'Merchant account is not active.'],
            'unknown client token' => ['unknown client token', 'Braintree gave no clear answer.'],
        ];
    }

    // Charge path.

    public function test_card_charge_sends_one_charge_with_the_stored_payment(): void
    {
        $_SERVER['REMOTE_ADDR'] = '203.0.113.7';
        $_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 Test';
        $this->answer_charge(self::OP_CARD, $this->transaction());

        $response = $this->make_provider()->handle_charge($this->charge_post());

        $this->assert_redirect(self::SUCCESS_URL, $response);
        $this->assertSame([self::OP_CARD], array_column($this->http_calls, 'operation'));

        $input = $this->variables_of(self::OP_CARD)['input'];
        $this->assertSame(self::NONCE, $input['paymentMethodId']);
        $this->assertSame([
            'amount' => '25.00',
            'orderId' => self::ATTEMPT,
            'merchantAccountId' => 'usd-account',
            'customerDetails' => [
                'email' => 'ada@example.test',
                'phoneNumber' => '+1 555 010 0000',
                'firstName' => 'Ada',
                'lastName' => 'Lovelace',
            ],
            'riskData' => [
                'deviceData' => self::DEVICE_DATA,
                'customerIp' => '203.0.113.7',
                'customerBrowser' => 'Mozilla/5.0 Test',
            ],
        ], $input['transaction']);
        $this->assertSame(['billingAddress' => [
            'firstName' => 'Ada',
            'lastName' => 'Lovelace',
            'streetAddress' => '1 Main St',
            'extendedAddress' => 'Suite 2',
            'locality' => 'Austin',
            'region' => 'TX',
            'postalCode' => '78701',
            'countryCode' => 'US',
        ]], $input['options']);
    }

    public function test_card_charge_does_not_require_3d_secure(): void
    {
        $this->answer_charge(self::OP_CARD, $this->transaction());

        $this->make_provider()->handle_charge($this->charge_post());

        $this->assertStringNotContainsString('threeDSecureAuthentication', (string) wp_json_encode($this->variables_of(self::OP_CARD)));
    }

    public function test_charge_key_is_uuid_shaped_and_the_same_for_the_same_attempt(): void
    {
        $this->answer_charge(self::OP_CARD, $this->transaction(['status' => 'PROCESSOR_DECLINED']));
        $this->answer_charge(self::OP_PAYMENT_METHOD, $this->transaction(['status' => 'PROCESSOR_DECLINED']));
        $provider = $this->make_provider();

        $provider->handle_charge($this->charge_post());
        $this->order->payment_status = PaymentStatus::UNPAID;
        $provider->handle_charge($this->charge_post(['method' => 'paypal', 'nonce' => 'other-nonce']));

        $first = $this->variables_of(self::OP_CARD)['input']['apiRequestKey'];
        $this->assertMatchesRegularExpression(self::UUID_PATTERN, $first);
        $this->assertSame($first, $this->variables_of(self::OP_PAYMENT_METHOD)['input']['apiRequestKey']);
        $this->assertSame($this->request_key('kirki-braintree-charge|' . self::ATTEMPT), $first);
    }

    /**
     * @dataProvider nonce_methods
     */
    public function test_wallet_and_local_methods_use_the_generic_charge(string $method): void
    {
        $this->answer_charge(self::OP_PAYMENT_METHOD, $this->transaction(['paymentMethodSnapshot' => $this->paypal_snapshot()]));

        $response = $this->make_provider()->handle_charge($this->charge_post(['method' => $method]));

        $this->assert_redirect(self::SUCCESS_URL, $response);
        $this->assertSame([self::OP_PAYMENT_METHOD], array_column($this->http_calls, 'operation'));
        $input = $this->variables_of(self::OP_PAYMENT_METHOD)['input'];
        $this->assertSame(self::NONCE, $input['paymentMethodId']);
        $this->assertSame(self::ATTEMPT, $input['transaction']['orderId']);
        $this->assertArrayNotHasKey('options', $input);
    }

    public function nonce_methods(): array
    {
        return [
            'paypal' => ['paypal'],
            'venmo' => ['venmo'],
            'apple_pay' => ['apple_pay'],
            'google_pay' => ['google_pay'],
            'local' => ['local'],
        ];
    }

    /**
     * @dataProvider invalid_charge_posts
     */
    public function test_invalid_method_or_nonce_makes_no_call_and_goes_to_the_failed_page(array $overrides): void
    {
        $response = $this->make_provider()->handle_charge($this->charge_post($overrides));

        $this->assert_redirect(self::FAILED_URL, $response);
        $this->assertSame([], $this->http_calls);
        $this->assertSame([], $this->scheduled_checks);
        $this->assert_logged('warning', 'has no valid payment method');
    }

    public function invalid_charge_posts(): array
    {
        return [
            'unknown method' => [['method' => 'bitcoin']],
            'missing method' => [['method' => '']],
            'malformed nonce' => [['nonce' => 'bad nonce!']],
            'missing nonce' => [['nonce' => '']],
        ];
    }

    /**
     * @dataProvider foreign_attempts
     */
    public function test_foreign_malformed_or_stale_attempt_makes_no_call_and_goes_home(string $attempt, string $provider_id = 'braintree'): void
    {
        $this->order->payment_provider = $provider_id;

        $response = $this->make_provider()->handle_charge($this->charge_post(['attempt' => $attempt]));

        $this->assert_redirect(self::HOME_URL, $response);
        $this->assertSame([], $this->http_calls);
        $this->assertSame([], $this->order_calls);
        $this->assertSame([], $this->scheduled_checks);
    }

    public function foreign_attempts(): array
    {
        return [
            'other order' => ['8-a1b2c3d4e5f6'],
            'malformed' => ['not-an-attempt'],
            'upper-case random part' => ['7-A1B2C3D4E5F6'],
            'empty' => [''],
            'stale attempt' => [self::OTHER_ATTEMPT],
            'order of another provider' => [self::ATTEMPT, 'paypal'],
        ];
    }

    public function test_paid_order_makes_no_call_and_goes_to_the_success_page(): void
    {
        $this->order->payment_status = PaymentStatus::PAID;

        $response = $this->make_provider()->handle_charge($this->charge_post());

        $this->assert_redirect(self::SUCCESS_URL, $response);
        $this->assertSame([], $this->http_calls);
        $this->assertSame([], $this->scheduled_checks);
    }

    /**
     * @dataProvider closed_orders
     */
    public function test_failed_or_cancelled_order_makes_no_call_and_goes_to_the_failed_page(string $payment_status, string $order_status): void
    {
        $this->order->payment_status = $payment_status;
        $this->order->order_status = $order_status;

        $response = $this->make_provider()->handle_charge($this->charge_post());

        $this->assert_redirect(self::FAILED_URL, $response);
        $this->assertSame([], $this->http_calls);
        $this->assertSame([], $this->order_calls);
    }

    public function closed_orders(): array
    {
        return [
            'failed' => [PaymentStatus::FAILED, OrderStatus::FAILED_UNFULFILLED],
            'unpaid cancelled' => [PaymentStatus::UNPAID, OrderStatus::UNPAID_CANCELLED],
            'failed cancelled' => [PaymentStatus::FAILED, OrderStatus::FAILED_CANCELLED],
        ];
    }

    public function test_changed_order_total_holds_the_order_without_a_charge(): void
    {
        $this->order->invoiced_total = 3000;

        $response = $this->make_provider()->handle_charge($this->charge_post());

        $this->assert_redirect(self::FAILED_URL, $response);
        $this->assertSame([], $this->http_calls);
        $this->assertSame(['mark_as_on_hold'], $this->state_calls());
        $this->assertSame([7], $this->locked_orders);
        $this->assert_logged('critical', 'the order total changed after the payment started. Expected 25.00 USD');
    }

    public function test_changed_order_currency_holds_the_order_without_a_charge(): void
    {
        $this->order->currency_code = 'EUR';

        $this->make_provider()->handle_charge($this->charge_post());

        $this->assertSame([], $this->http_calls);
        $this->assertSame(['mark_as_on_hold'], $this->state_calls());
    }

    public function test_card_charge_schedules_check_zero_with_instant_delays_before_the_charge(): void
    {
        $this->answer_charge(self::OP_CARD, $this->transaction());

        $this->make_provider()->handle_charge($this->charge_post());

        $this->assertSame(['check#0', self::OP_CARD], $this->events);
        $this->assertSame([[7, self::ATTEMPT, 0, false, 300]], $this->scheduled_checks);
    }

    public function test_ach_charge_schedules_check_zero_with_delayed_delays_before_the_charge(): void
    {
        $this->answer_vault(true);
        $this->answer_charge(self::OP_BANK_CHARGE, $this->bank_transaction('SETTLEMENT_PENDING'));

        $this->make_provider()->handle_charge($this->charge_post(['method' => 'ach']));

        $this->assertSame(['check#0', self::OP_VAULT, self::OP_BANK_CHARGE], $this->events);
        $this->assertSame([[7, self::ATTEMPT, 0, true, 3600]], $this->scheduled_checks);
    }

    public function test_local_charge_schedules_no_check_because_the_local_start_did(): void
    {
        $this->answer_charge(self::OP_PAYMENT_METHOD, $this->transaction(['paymentMethodSnapshot' => $this->local_snapshot()]));

        $this->make_provider()->handle_charge($this->charge_post(['method' => 'local']));

        $this->assertSame([], $this->scheduled_checks);
        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
    }

    public function test_queue_error_only_logs_and_the_charge_still_runs(): void
    {
        $this->dispatch_fails = true;
        $this->answer_charge(self::OP_CARD, $this->transaction());

        $response = $this->make_provider()->handle_charge($this->charge_post());

        $this->assert_redirect(self::SUCCESS_URL, $response);
        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
        $this->assert_logged('error', 'could not schedule a check for payment ' . self::ATTEMPT);
    }

    public function test_error_inside_the_charge_path_still_redirects_to_the_success_page(): void
    {
        $this->fail_on = 'set_payment_metadata';
        $this->answer_charge(self::OP_CARD, $this->bank_transaction('SETTLEMENT_PENDING'));

        $response = $this->make_provider()->handle_charge($this->charge_post());

        $this->assert_redirect(self::SUCCESS_URL, $response);
        $this->assert_logged('critical', 'charge request failed: boom');
    }

    // Confirmation.

    /**
     * @dataProvider captured_statuses
     */
    public function test_captured_status_pays_the_order(string $status): void
    {
        $this->answer_charge(self::OP_CARD, $this->transaction(['status' => $status]));

        $response = $this->make_provider()->handle_charge($this->charge_post());

        $this->assert_redirect(self::SUCCESS_URL, $response);
        $this->assertContains(['set_transaction_id', [7, self::TRANSACTION_ID]], $this->order_calls);
        $this->assertSame(['mark_payment_as_paid'], $this->state_calls());
        $this->assertSame(PaymentStatus::PAID, $this->order->payment_status);
    }

    public function captured_statuses(): array
    {
        $cases = [];

        foreach (BraintreeConstant::CAPTURED_STATUSES as $status) {
            $cases[$status] = [$status];
        }

        return $cases;
    }

    public function test_settlement_runs_under_the_lock_and_commits(): void
    {
        $this->answer_charge(self::OP_CARD, $this->transaction());

        $this->make_provider()->handle_charge($this->charge_post());

        $this->assertSame([7], $this->locked_orders);
        $this->assertSame(['transaction', 'commit'], $this->db_calls_summary());
    }

    public function test_authorized_transaction_is_unknown_with_a_critical_log(): void
    {
        $this->answer_charge(self::OP_CARD, $this->transaction(['status' => 'AUTHORIZED']));

        $response = $this->make_provider()->handle_charge($this->charge_post());

        $this->assert_redirect(self::SUCCESS_URL, $response);
        $this->assertSame([], $this->state_calls());
        $this->assertSame(PaymentStatus::UNPAID, $this->order->payment_status);
        $this->assert_logged('critical', 'charge of order 7 has no clear result');
    }

    /**
     * @dataProvider decline_statuses
     */
    public function test_decline_fails_the_order_and_stores_the_processor_message(string $status): void
    {
        $this->answer_charge(self::OP_CARD, $this->transaction([
            'status' => $status,
            'processorAuthorizationResponse' => ['legacyCode' => '2000', 'message' => 'Do Not Honor'],
        ]));

        $response = $this->make_provider()->handle_charge($this->charge_post());

        $this->assert_redirect(self::FAILED_URL, $response);
        $this->assertSame(1, $this->count_order_calls('mark_payment_as_failed'));
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
        $this->assertSame('Do Not Honor', $this->gateway_data()['processor_message']);
        $this->assertSame($status, $this->gateway_data()['status']);
        $this->assertSame([7], $this->locked_orders);
    }

    public function decline_statuses(): array
    {
        return [
            'PROCESSOR_DECLINED' => ['PROCESSOR_DECLINED'],
            'GATEWAY_REJECTED' => ['GATEWAY_REJECTED'],
            'FAILED' => ['FAILED'],
        ];
    }

    public function test_rejected_charge_with_no_transaction_leaves_the_order_unpaid(): void
    {
        $this->reject(self::OP_CARD, 'Payment method nonce is invalid.');
        $this->answer_search();

        $response = $this->make_provider()->handle_charge($this->charge_post());

        $this->assert_redirect(self::FAILED_URL, $response);
        $this->assertSame([self::OP_CARD, self::OP_SEARCH], array_column($this->http_calls, 'operation'));
        $this->assertSame(['input' => ['orderId' => ['is' => self::ATTEMPT]], 'first' => 10], $this->variables_of(self::OP_SEARCH));
        $this->assertSame([], $this->state_calls());
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_failed'));
        $this->assert_logged('warning', 'refused the charge of order 7: Payment method nonce is invalid.');
    }

    public function test_rejected_charge_with_a_captured_transaction_in_the_search_pays(): void
    {
        $this->reject(self::OP_CARD, 'Request key was used with other inputs.');
        $this->answer_search($this->transaction(['status' => 'SETTLING']));

        $response = $this->make_provider()->handle_charge($this->charge_post());

        $this->assert_redirect(self::SUCCESS_URL, $response);
        $this->assertSame(['mark_payment_as_paid'], $this->state_calls());
    }

    public function test_unknown_charge_with_no_transaction_goes_to_the_success_page_with_a_critical_log(): void
    {
        $this->answer_status(self::OP_CARD, 500);
        $this->answer_search();

        $response = $this->make_provider()->handle_charge($this->charge_post());

        $this->assert_redirect(self::SUCCESS_URL, $response);
        $this->assertSame([], $this->state_calls());
        $this->assertSame([[7, self::ATTEMPT, 0, false, 300]], $this->scheduled_checks);
        $this->assert_logged('critical', 'charge of order 7 has no clear result');
    }

    public function test_unknown_charge_with_a_captured_transaction_in_the_search_pays(): void
    {
        $this->answer_status(self::OP_CARD, 500);
        $this->answer_search($this->transaction());

        $response = $this->make_provider()->handle_charge($this->charge_post());

        $this->assert_redirect(self::SUCCESS_URL, $response);
        $this->assertSame(['mark_payment_as_paid'], $this->state_calls());
    }

    public function test_transaction_of_another_attempt_is_not_confirmed(): void
    {
        $this->answer_charge(self::OP_CARD, $this->transaction(['orderId' => self::OTHER_ATTEMPT]));

        $response = $this->make_provider()->handle_charge($this->charge_post());

        $this->assert_redirect(self::FAILED_URL, $response);
        $this->assertSame([], $this->state_calls());
        $this->assertSame([], $this->locked_orders);
        $this->assert_logged('critical', 'does not belong to payment ' . self::ATTEMPT . ' of order 7');
    }

    /**
     * @dataProvider mismatched_amounts
     */
    public function test_amount_or_currency_mismatch_holds_the_order_unpaid(array $amount, string $received): void
    {
        $this->answer_charge(self::OP_CARD, $this->transaction(['amount' => $amount]));

        $response = $this->make_provider()->handle_charge($this->charge_post());

        $this->assert_redirect(self::SUCCESS_URL, $response);
        $this->assertSame(['mark_as_on_hold'], $this->state_calls());
        $this->assertSame(0, $this->count_order_calls('set_transaction_id'));
        $this->assert_logged('critical', 'expected 25.00 USD, received ' . $received);
    }

    public function mismatched_amounts(): array
    {
        return [
            'amount' => [['value' => '24.00', 'currencyCode' => 'USD'], '24.00 USD'],
            'currency' => [['value' => '25.00', 'currencyCode' => 'EUR'], '25.00 EUR'],
        ];
    }

    public function test_fraud_review_pays_and_holds_the_order(): void
    {
        $this->answer_charge(self::OP_CARD, $this->transaction(['riskData' => ['decision' => 'REVIEW']]));

        $response = $this->make_provider()->handle_charge($this->charge_post());

        $this->assert_redirect(self::SUCCESS_URL, $response);
        $this->assertEqualsCanonicalizing(['mark_as_on_hold', 'mark_payment_as_paid'], $this->state_calls());
        $this->assert_logged('warning', 'is under fraud review');
    }

    public function test_paypal_fee_in_the_order_currency_is_the_payment_provider_fee(): void
    {
        $this->answer_charge(self::OP_PAYMENT_METHOD, $this->transaction(['paymentMethodSnapshot' => $this->paypal_snapshot(['value' => '1.23', 'currencyCode' => 'USD'])]));

        $this->make_provider()->handle_charge($this->charge_post(['method' => 'paypal']));

        $this->assertContains(['set_payment_provider_fee', [7, 123]], $this->order_calls);
    }

    public function test_paypal_fee_in_another_currency_is_kept_only_in_the_metadata(): void
    {
        $fee = ['value' => '1.10', 'currencyCode' => 'EUR'];
        $this->answer_charge(self::OP_PAYMENT_METHOD, $this->transaction(['paymentMethodSnapshot' => $this->paypal_snapshot($fee)]));

        $this->make_provider()->handle_charge($this->charge_post(['method' => 'paypal']));

        $this->assertSame(0, $this->count_order_calls('set_payment_provider_fee'));
        $this->assertSame($fee, $this->gateway_data()['paypal_fee']);
        $this->assertSame('buyer@example.test', $this->gateway_data()['paypal_payer_email']);
    }

    public function test_order_cancelled_before_the_lock_is_not_paid(): void
    {
        $this->after_lock = function () {
            $this->order->order_status = OrderStatus::UNPAID_CANCELLED;
        };
        $this->answer_charge(self::OP_CARD, $this->transaction());

        $this->make_provider()->handle_charge($this->charge_post());

        $this->assertSame([], $this->state_calls());
        $this->assertSame(0, $this->count_order_calls('set_transaction_id'));
        $this->assert_logged('critical', 'order 7 is cancelled. Refund it in the Braintree Control Panel.');
    }

    public function test_second_transaction_on_a_paid_order_is_logged_as_a_double_payment(): void
    {
        $this->after_lock = function () {
            $this->order->payment_status = PaymentStatus::PAID;
            $this->order->payment_transaction_id = 'other-transaction';
        };
        $this->answer_charge(self::OP_CARD, $this->transaction());

        $response = $this->make_provider()->handle_charge($this->charge_post());

        $this->assert_redirect(self::SUCCESS_URL, $response);
        $this->assertSame([], $this->state_calls());
        $this->assert_logged('critical', 'Check for a double payment');
    }

    public function test_same_transaction_on_a_paid_order_is_not_logged(): void
    {
        $this->after_lock = function () {
            $this->order->payment_status = PaymentStatus::PAID;
            $this->order->payment_transaction_id = self::TRANSACTION_ID;
        };
        $this->answer_charge(self::OP_CARD, $this->transaction());

        $this->make_provider()->handle_charge($this->charge_post());

        $this->assertSame([], $this->logs_of('critical'));
    }

    public function test_settlement_merges_safe_fields_into_the_metadata(): void
    {
        $this->answer_charge(self::OP_CARD, $this->transaction());

        $this->make_provider()->handle_charge($this->charge_post());
        $stored = $this->gateway_data();

        $this->assertSame(self::ATTEMPT, $stored['attempt']);
        $this->assertSame('usd-account', $stored['merchant_account_id']);
        $this->assertSame(self::TRANSACTION_ID, $stored['transaction_id']);
        $this->assertSame('SUBMITTED_FOR_SETTLEMENT', $stored['status']);
        $this->assertSame('VISA', $stored['card_brand']);
        $this->assertSame('1111', $stored['card_last4']);
        $this->assertTrue($stored['liability_shifted']);

        $json = (string) wp_json_encode($stored);
        $this->assertStringNotContainsString(self::NONCE, $json);
        $this->assertStringNotContainsString('corr-1', $json);
        $this->assertStringNotContainsString('411111', $json);
    }

    public function test_settlement_replaces_a_provisional_local_payment_id(): void
    {
        $this->order->payment_transaction_id = 'lpm:' . self::PAYMENT_ID;
        $this->answer_charge(self::OP_PAYMENT_METHOD, $this->transaction(['paymentMethodSnapshot' => $this->local_snapshot()]));

        $this->make_provider()->handle_charge($this->charge_post(['method' => 'local']));

        $this->assertContains(['set_transaction_id', [7, self::TRANSACTION_ID]], $this->order_calls);
        $this->assertSame(self::TRANSACTION_ID, $this->order->payment_transaction_id);
        $this->assertSame('ideal', $this->gateway_data()['local_payment_type']);
        $this->assertSame([], $this->logs_of('critical'));
    }

    // Local payments.

    public function test_local_start_stores_the_payment_id_and_schedules_a_delayed_check(): void
    {
        $this->assertTrue($this->make_provider()->handle_local_start($this->local_start_post()));

        $this->assertContains(['set_transaction_id', [7, 'lpm:' . self::PAYMENT_ID]], $this->order_calls);
        $this->assertSame(self::PAYMENT_ID, $this->gateway_data()['local_payment_id']);
        $this->assertSame('local', $this->gateway_data()['method']);
        $this->assertSame(self::ATTEMPT, $this->gateway_data()['attempt']);
        $this->assertSame([[7, self::ATTEMPT, 0, true, 3600]], $this->scheduled_checks);
        $this->assertSame([], $this->http_calls);
    }

    public function test_second_local_start_schedules_no_new_check(): void
    {
        $provider = $this->make_provider();

        $provider->handle_local_start($this->local_start_post());
        $this->assertTrue($provider->handle_local_start($this->local_start_post(['payment_id' => 'PAYID-2'])));

        $this->assertCount(1, $this->scheduled_checks);
        $this->assertSame('lpm:PAYID-2', $this->order->payment_transaction_id);
    }

    /**
     * @dataProvider refused_local_starts
     */
    public function test_local_start_is_refused_without_a_change(array $overrides, string $payment_status = PaymentStatus::UNPAID): void
    {
        $this->order->payment_status = $payment_status;

        $this->assertFalse($this->make_provider()->handle_local_start($this->local_start_post($overrides)));

        $this->assertSame([], $this->order_calls);
        $this->assertSame([], $this->scheduled_checks);
        $this->assert_logged('warning', 'local payment start has no valid order or payment ID');
    }

    public function refused_local_starts(): array
    {
        return [
            'foreign attempt' => [['attempt' => self::OTHER_ATTEMPT]],
            'paid order' => [[], PaymentStatus::PAID],
            'failed order' => [[], PaymentStatus::FAILED],
            'malformed payment id' => [['payment_id' => 'PAY ID!']],
            'missing payment id' => [['payment_id' => '']],
        ];
    }

    public function test_local_fallback_with_a_captured_transaction_pays(): void
    {
        $this->answer_search($this->transaction(['paymentMethodSnapshot' => $this->local_snapshot()]));

        $response = $this->make_provider()->handle_local_fallback(['attempt' => self::ATTEMPT]);

        $this->assert_redirect(self::SUCCESS_URL, $response);
        $this->assertSame(['mark_payment_as_paid'], $this->state_calls());
    }

    public function test_local_fallback_without_a_transaction_goes_to_the_success_page_unpaid(): void
    {
        $this->answer_search();

        $response = $this->make_provider()->handle_local_fallback(['attempt' => self::ATTEMPT]);

        $this->assert_redirect(self::SUCCESS_URL, $response);
        $this->assertSame([], $this->state_calls());
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_failed'));
    }

    public function test_local_fallback_with_a_bad_attempt_goes_home(): void
    {
        $response = $this->make_provider()->handle_local_fallback(['attempt' => self::OTHER_ATTEMPT]);

        $this->assert_redirect(self::HOME_URL, $response);
        $this->assertSame([], $this->http_calls);
    }

    // ACH Direct Debit.

    public function test_verified_bank_account_is_vaulted_then_charged(): void
    {
        $mandate = $this->gateway_data()['ach_mandate'];
        $this->answer_vault(true);
        $this->answer_charge(self::OP_BANK_CHARGE, $this->bank_transaction('SETTLEMENT_PENDING'));

        $this->make_provider()->handle_charge($this->charge_post(['method' => 'ach']));

        $vault = $this->variables_of(self::OP_VAULT)['input'];
        $this->assertSame(self::NONCE, $vault['paymentMethodId']);
        $this->assertSame('NETWORK_CHECK', $vault['verificationMethod']);
        $this->assertSame($mandate, $vault['achMandate']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $vault['achMandateAcceptedAt']);
        $this->assertSame('usd-account', $vault['verificationMerchantAccountId']);

        $charge = $this->variables_of(self::OP_BANK_CHARGE)['input'];
        $this->assertSame('vaulted-pm-1', $charge['paymentMethodId']);
        $this->assertSame('STANDARD', $charge['achType']);
        $this->assertSame(['standardEntryClassCode' => 'WEB', 'achMandate' => $mandate, 'achMandateAcceptedAt' => $vault['achMandateAcceptedAt']], $charge['options']);
        $this->assertSame($this->request_key('kirki-braintree-charge|' . self::ATTEMPT), $charge['apiRequestKey']);
        $this->assertSame('25.00', $charge['transaction']['amount']);
        $this->assertSame(self::ATTEMPT, $charge['transaction']['orderId']);
    }

    public function test_unverified_bank_account_is_not_charged(): void
    {
        $this->answer_vault(false);

        $response = $this->make_provider()->handle_charge($this->charge_post(['method' => 'ach']));

        $this->assert_redirect(self::FAILED_URL, $response);
        $this->assertSame([self::OP_VAULT], array_column($this->http_calls, 'operation'));
        $this->assertSame([], $this->state_calls());
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_failed'));
        $this->assert_logged('warning', 'could not verify the bank account of order 7');
    }

    public function test_pending_bank_debit_keeps_the_order_unpaid_and_goes_to_the_success_page(): void
    {
        $this->answer_vault(true);
        $this->answer_charge(self::OP_BANK_CHARGE, $this->bank_transaction('SETTLEMENT_PENDING'));

        $response = $this->make_provider()->handle_charge($this->charge_post(['method' => 'ach']));

        $this->assert_redirect(self::SUCCESS_URL, $response);
        $this->assertSame([], $this->state_calls());
        $this->assertSame(0, $this->count_order_calls('set_transaction_id'));
        $this->assertSame('6789', $this->gateway_data()['bank_account_last4']);
        $this->assertStringNotContainsString('021000021', (string) wp_json_encode($this->gateway_data()));
    }

    public function test_settled_bank_debit_found_by_a_check_pays(): void
    {
        $this->answer_search($this->bank_transaction('SETTLED'));

        $this->make_provider()->run_payment_check(7, self::ATTEMPT, 0, true);

        $this->assertSame(['mark_payment_as_paid'], $this->state_calls());
        $this->assertContains(['set_transaction_id', [7, self::TRANSACTION_ID]], $this->order_calls);
        $this->assertSame([], $this->scheduled_checks);
    }

    public function test_settlement_declined_fails_an_unpaid_order(): void
    {
        $this->answer_search($this->bank_transaction('SETTLEMENT_DECLINED'));

        $this->make_provider()->run_payment_check(7, self::ATTEMPT, 0, true);

        $this->assertSame(1, $this->count_order_calls('mark_payment_as_failed'));
        $this->assertSame([], $this->state_calls());
        $this->assertSame([], $this->scheduled_checks);
    }

    public function test_settlement_declined_on_a_paid_order_holds_it(): void
    {
        $this->prepare_paid_order();
        $this->answer_search($this->bank_transaction('SETTLEMENT_DECLINED'));

        $result = $this->notify(BraintreeConstant::WEBHOOK_TRANSACTION_SETTLEMENT_DECLINED, $this->transaction_subject());

        $this->assertTrue($result);
        $this->assertSame(['mark_as_on_hold'], $this->state_calls());
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_failed'));
        $this->assert_logged('critical', 'The bank returned Braintree payment ' . self::TRANSACTION_ID . ' of the paid order 7');
    }

    public function test_bank_debit_is_detected_from_the_transaction_not_the_posted_method(): void
    {
        $this->answer_charge(self::OP_CARD, $this->bank_transaction('SETTLEMENT_PENDING'));

        $response = $this->make_provider()->handle_charge($this->charge_post(['method' => 'card']));

        $this->assert_redirect(self::SUCCESS_URL, $response);
        $this->assertSame([], $this->state_calls());
        $this->assertSame(PaymentStatus::UNPAID, $this->order->payment_status);
    }

    // Webhooks.

    public function test_notification_with_a_bad_signature_is_refused(): void
    {
        [, $payload] = $this->signed($this->notification_xml('check', ''));

        $result = $this->make_provider()->handle_notification(self::PUBLIC_KEY . '|' . str_repeat('0', 40), $payload);

        $this->assertFalse($result);
        $this->assertSame([], $this->http_calls);
        $this->assert_logged('warning', 'has no valid signature');
    }

    public function test_check_notification_is_acknowledged_without_a_call(): void
    {
        $this->assertTrue($this->notify(BraintreeConstant::WEBHOOK_KIND_CHECK, ''));

        $this->assertSame([], $this->http_calls);
        $this->assertSame([], $this->order_calls);
    }

    public function test_unknown_notification_kind_is_acknowledged(): void
    {
        $this->assertTrue($this->notify('subscription_charged_successfully', '<subscription><id>s1</id></subscription>'));

        $this->assertSame([], $this->http_calls);
        $this->assert_logged('info', 'subscription_charged_successfully needs no action');
    }

    public function test_local_payment_completed_charges_the_webhook_nonce_and_pays(): void
    {
        $this->prepare_local_order();
        $this->answer_charge(self::OP_PAYMENT_METHOD, $this->transaction(['paymentMethodSnapshot' => $this->local_snapshot()]));

        $this->assertTrue($this->notify(BraintreeConstant::WEBHOOK_LOCAL_COMPLETED, $this->local_completed_subject()));

        $input = $this->variables_of(self::OP_PAYMENT_METHOD)['input'];
        $this->assertSame('webhook-nonce-1', $input['paymentMethodId']);
        $this->assertSame($this->request_key('kirki-braintree-charge|' . self::ATTEMPT), $input['apiRequestKey']);
        $this->assertArrayNotHasKey('riskData', $input['transaction']);
        $this->assertSame(['mark_payment_as_paid'], $this->state_calls());
        $this->assertSame(self::TRANSACTION_ID, $this->order->payment_transaction_id);
    }

    public function test_same_local_payment_completed_webhook_twice_charges_once(): void
    {
        $this->prepare_local_order();
        $this->answer_charge(self::OP_PAYMENT_METHOD, $this->transaction(['paymentMethodSnapshot' => $this->local_snapshot()]));

        $this->assertTrue($this->notify(BraintreeConstant::WEBHOOK_LOCAL_COMPLETED, $this->local_completed_subject()));
        $this->assertTrue($this->notify(BraintreeConstant::WEBHOOK_LOCAL_COMPLETED, $this->local_completed_subject()));

        $this->assertCount(1, $this->calls_of(self::OP_PAYMENT_METHOD));
        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
    }

    public function test_local_payment_completed_with_a_transaction_runs_a_check_instead_of_a_charge(): void
    {
        $this->prepare_local_order();
        $this->answer_search($this->transaction(['paymentMethodSnapshot' => $this->local_snapshot()]));
        $subject = '<local-payment><payment-id>' . self::PAYMENT_ID . '</payment-id><payment-method-nonce>webhook-nonce-1</payment-method-nonce>'
            . '<transaction><order-id>' . self::ATTEMPT . '</order-id></transaction></local-payment>';

        $this->assertTrue($this->notify(BraintreeConstant::WEBHOOK_LOCAL_COMPLETED, $subject));

        $this->assertSame([self::OP_SEARCH], array_column($this->http_calls, 'operation'));
        $this->assertSame(['mark_payment_as_paid'], $this->state_calls());
    }

    public function test_local_payment_completed_for_an_unknown_payment_id_is_acknowledged(): void
    {
        $this->assertTrue($this->notify(BraintreeConstant::WEBHOOK_LOCAL_COMPLETED, $this->local_completed_subject()));

        $this->assertSame([], $this->http_calls);
        $this->assertSame([], $this->order_calls);
    }

    public function test_local_payment_completed_with_an_unknown_charge_result_asks_for_a_retry(): void
    {
        $this->prepare_local_order();
        $this->answer_status(self::OP_PAYMENT_METHOD, 500);
        $this->answer_search();

        $this->assertFalse($this->notify(BraintreeConstant::WEBHOOK_LOCAL_COMPLETED, $this->local_completed_subject()));

        $this->assertSame([], $this->state_calls());
    }

    public function test_transaction_settled_webhook_runs_a_search_and_pays_a_settled_bank_debit(): void
    {
        $this->answer_search($this->bank_transaction('SETTLED'));

        $this->assertTrue($this->notify(BraintreeConstant::WEBHOOK_TRANSACTION_SETTLED, $this->transaction_subject()));

        $this->assertSame([self::OP_SEARCH], array_column($this->http_calls, 'operation'));
        $this->assertSame(['mark_payment_as_paid'], $this->state_calls());
    }

    public function test_local_payment_funded_webhook_runs_a_search_and_pays(): void
    {
        $this->prepare_local_order();
        $this->answer_search($this->transaction(['status' => 'SETTLED', 'paymentMethodSnapshot' => $this->local_snapshot()]));
        $subject = '<local-payment-funded><payment-id>' . self::PAYMENT_ID . '</payment-id>'
            . '<transaction><order-id>' . self::ATTEMPT . '</order-id></transaction></local-payment-funded>';

        $this->assertTrue($this->notify(BraintreeConstant::WEBHOOK_LOCAL_FUNDED, $subject));

        $this->assertSame(['mark_payment_as_paid'], $this->state_calls());
    }

    public function test_transaction_webhook_for_another_store_is_acknowledged_without_a_call(): void
    {
        $subject = '<transaction><order-id>' . self::OTHER_ATTEMPT . '</order-id></transaction>';

        $this->assertTrue($this->notify(BraintreeConstant::WEBHOOK_TRANSACTION_SETTLED, $subject));

        $this->assertSame([], $this->http_calls);
    }

    /**
     * @dataProvider local_ended_kinds
     */
    public function test_local_payment_ended_without_a_transaction_fails_the_unpaid_order(string $kind, string $element): void
    {
        $this->prepare_local_order();
        $this->answer_search();

        $this->assertTrue($this->notify($kind, $this->local_ended_subject($element)));

        $this->assertSame(1, $this->count_order_calls('mark_payment_as_failed'));
        $this->assertSame(PaymentStatus::FAILED, $this->order->payment_status);
        $this->assert_logged('warning', 'local payment ' . self::PAYMENT_ID . ' of order 7 ended without a payment');
    }

    /**
     * @dataProvider local_ended_kinds
     */
    public function test_local_payment_ended_with_an_unknown_search_asks_for_a_retry(string $kind, string $element): void
    {
        $this->prepare_local_order();
        $this->answer_status(self::OP_SEARCH, 500);

        $this->assertFalse($this->notify($kind, $this->local_ended_subject($element)));

        $this->assertSame(0, $this->count_order_calls('mark_payment_as_failed'));
    }

    public function local_ended_kinds(): array
    {
        return [
            'reversed' => [BraintreeConstant::WEBHOOK_LOCAL_REVERSED, 'local-payment-reversed'],
            'expired' => [BraintreeConstant::WEBHOOK_LOCAL_EXPIRED, 'local-payment-expired'],
        ];
    }

    public function test_webhook_acknowledges_a_post_that_is_not_for_braintree(): void
    {
        $_POST = ['foo' => 'bar'];

        $this->assertTrue($this->make_provider()->webhook());

        $this->assertSame([], $this->http_calls);
        $this->assertSame([], $this->order_calls);
    }

    public function test_webhook_routes_a_local_start_post(): void
    {
        $_GET = ['braintree_return' => 'local_start'];
        $_POST = $this->local_start_post();

        $this->assertTrue($this->make_provider()->webhook());

        $this->assertSame('lpm:' . self::PAYMENT_ID, $this->order->payment_transaction_id);
    }

    public function test_webhook_routes_a_signed_notification(): void
    {
        [$signature, $payload] = $this->signed($this->notification_xml('check', ''));
        $provider = $this->make_provider();

        $_POST = ['bt_signature' => $signature, 'bt_payload' => $payload];
        $this->assertTrue($provider->webhook());

        $_POST = ['bt_signature' => self::PUBLIC_KEY . '|bad', 'bt_payload' => $payload];
        $this->assertFalse($provider->webhook());
    }

    // Payment checks.

    /**
     * @dataProvider closed_payment_statuses
     */
    public function test_check_of_a_settled_or_failed_order_stops_without_a_call(string $payment_status): void
    {
        $this->order->payment_status = $payment_status;

        $this->make_provider()->run_payment_check(7, self::ATTEMPT, 0, false);

        $this->assertSame([], $this->http_calls);
        $this->assertSame([], $this->scheduled_checks);
    }

    public function closed_payment_statuses(): array
    {
        return [
            'paid' => [PaymentStatus::PAID],
            'refunded' => [PaymentStatus::REFUNDED],
            'failed' => [PaymentStatus::FAILED],
        ];
    }

    public function test_check_pays_a_late_captured_transaction(): void
    {
        $this->answer_search($this->transaction());

        $this->make_provider()->run_payment_check(7, self::ATTEMPT, 1, false);

        $this->assertSame(['mark_payment_as_paid'], $this->state_calls());
        $this->assertSame([], $this->scheduled_checks);
    }

    public function test_check_prefers_a_captured_transaction_over_a_declined_one(): void
    {
        $this->answer_search($this->transaction(['id' => 'declined-1', 'status' => 'PROCESSOR_DECLINED']), $this->transaction());

        $this->make_provider()->run_payment_check(7, self::ATTEMPT, 0, false);

        $this->assertSame(['mark_payment_as_paid'], $this->state_calls());
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_failed'));
    }

    public function test_check_of_a_pending_bank_debit_schedules_the_next_check(): void
    {
        $this->answer_search($this->bank_transaction('SETTLEMENT_PENDING'));

        $this->make_provider()->run_payment_check(7, self::ATTEMPT, 0, true);

        $this->assertSame([], $this->state_calls());
        $this->assertSame([[7, self::ATTEMPT, 1, true, 18000]], $this->scheduled_checks);
    }

    public function test_check_without_a_transaction_schedules_the_next_check_and_does_not_fail(): void
    {
        $this->answer_search();

        $this->make_provider()->run_payment_check(7, self::ATTEMPT, 0, false);

        $this->assertSame([[7, self::ATTEMPT, 1, false, 600]], $this->scheduled_checks);
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_failed'));
    }

    public function test_check_of_a_stale_attempt_stops_without_a_call(): void
    {
        $this->make_provider()->run_payment_check(7, self::OTHER_ATTEMPT, 0, false);

        $this->assertSame([], $this->http_calls);
        $this->assertSame([], $this->scheduled_checks);
    }

    public function test_instant_checks_use_every_instant_delay_in_order(): void
    {
        $this->answer_status(self::OP_CARD, 500);
        $this->answer_search();
        $provider = $this->make_provider();

        $provider->handle_charge($this->charge_post());
        $this->run_scheduled_checks($provider);

        $this->assertSame([300, 600, 2700, 18000, 64800], array_column($this->scheduled_checks, 4));
        $this->assertSame([0, 1, 2, 3, 4], array_column($this->scheduled_checks, 2));
        $this->assertSame([false], array_values(array_unique(array_column($this->scheduled_checks, 3))));
        $this->assert_logged('warning', 'The scheduled checks have ended');
    }

    public function test_delayed_checks_use_every_delayed_delay_in_order(): void
    {
        $this->answer_search();
        $provider = $this->make_provider();

        $provider->handle_local_start($this->local_start_post());
        $this->run_scheduled_checks($provider);

        $this->assertSame(BraintreeConstant::DELAYED_PAYMENT_CHECK_DELAYS_SECONDS, array_column($this->scheduled_checks, 4));
        $this->assertSame(range(0, count(BraintreeConstant::DELAYED_PAYMENT_CHECK_DELAYS_SECONDS) - 1), array_column($this->scheduled_checks, 2));
        $this->assertSame([true], array_values(array_unique(array_column($this->scheduled_checks, 3))));
    }

    public function test_last_check_logs_a_warning_and_schedules_nothing(): void
    {
        $this->answer_search();

        $this->make_provider()->run_payment_check(7, self::ATTEMPT, 4, false);

        $this->assertSame([], $this->scheduled_checks);
        $this->assert_logged('warning', 'Braintree payment ' . self::ATTEMPT . ' of order 7 has no final result');
    }

    // Refunds.

    public function test_full_first_refund_reverses_the_transaction_and_stays_pending(): void
    {
        $this->prepare_paid_order();
        $refund = $this->make_refund(2500);
        $this->answer(self::OP_REVERSE, ['reverseTransaction' => ['reversal' => $this->braintree_refund('SUBMITTED_FOR_SETTLEMENT')]]);

        $this->assertTrue($this->make_provider()->refund($this->order, $refund));

        $this->assertSame([
            'transactionId' => self::TRANSACTION_ID,
            'apiRequestKey' => $this->request_key('kirki-braintree-refund|7|0|2500|2026120210'),
        ], $this->variables_of(self::OP_REVERSE)['input']);
        $this->assertSame([['refund_id' => self::REFUND_ID]], $this->refund_updates);
        $this->assertSame([[7, 1, 0, 3600]], $this->scheduled_refund_checks);
        $this->assertSame(0, $this->count_order_calls('update_refund'));
    }

    public function test_full_refund_answered_with_a_void_stores_the_payment_id(): void
    {
        $this->prepare_paid_order();
        $refund = $this->make_refund(2500);
        $this->answer(self::OP_REVERSE, ['reverseTransaction' => ['reversal' => ['__typename' => 'Transaction', 'id' => self::TRANSACTION_ID, 'status' => 'VOIDED']]]);

        $this->make_provider()->refund($this->order, $refund);

        $this->assertSame([['refund_id' => self::TRANSACTION_ID]], $this->refund_updates);
        $this->assertSame([[7, 1, 0, 3600]], $this->scheduled_refund_checks);
    }

    public function test_partial_refund_sends_the_amount_and_the_refund_reference(): void
    {
        $this->prepare_paid_order();
        $refund = $this->make_refund(1000);
        $this->answer_refund();

        $this->make_provider()->refund($this->order, $refund);

        $input = $this->variables_of(self::OP_REFUND)['input'];
        $this->assertSame(self::TRANSACTION_ID, $input['transactionId']);
        $this->assertSame(['amount' => '10.00', 'orderId' => '7-r0'], $input['refund']);
        $this->assertSame([], $this->calls_of(self::OP_REVERSE));
        $this->assertSame([['refund_id' => self::REFUND_ID]], $this->refund_updates);
    }

    public function test_partial_jpy_refund_sends_no_decimals(): void
    {
        $this->use_jpy_order(1000);
        $this->prepare_paid_order();
        $refund = $this->make_refund(300);
        $this->answer_refund();

        $this->make_provider()->refund($this->order, $refund);

        $this->assertSame('300', $this->variables_of(self::OP_REFUND)['input']['refund']['amount']);
    }

    public function test_refund_after_an_earlier_refund_is_partial_with_its_own_reference_and_key(): void
    {
        $this->prepare_paid_order();
        $first = $this->make_refund(1000, 1);
        $this->answer_refund();
        $provider = $this->make_provider();

        $provider->refund($this->order, $first);
        $second = $this->make_refund(1500, 2);
        $provider->refund($this->order, $second);

        $calls = $this->calls_of(self::OP_REFUND);
        $this->assertSame('7-r0', $calls[0]['variables']['input']['refund']['orderId']);
        $this->assertSame('7-r1', $calls[1]['variables']['input']['refund']['orderId']);
        $this->assertSame('15.00', $calls[1]['variables']['input']['refund']['amount']);
        $this->assertNotSame($calls[0]['variables']['input']['apiRequestKey'], $calls[1]['variables']['input']['apiRequestKey']);
        $this->assertSame($this->request_key('kirki-braintree-refund|7|1|1500|2026120210'), $calls[1]['variables']['input']['apiRequestKey']);
    }

    public function test_repeated_refund_in_the_same_key_window_sends_the_same_key(): void
    {
        $this->prepare_paid_order();
        $refund = $this->make_refund(1000);
        $this->answer_refund();
        $provider = $this->make_provider();

        $provider->refund($this->order, $refund);
        $provider->refund($this->order, $refund);
        $this->key_window = '2026120211';
        $provider->refund($this->order, $refund);

        $keys = array_map(fn($call) => $call['variables']['input']['apiRequestKey'], $this->calls_of(self::OP_REFUND));
        $this->assertSame($keys[0], $keys[1]);
        $this->assertNotSame($keys[0], $keys[2]);
    }

    public function test_partial_refund_of_an_unsettled_transaction_explains_the_settlement_rule(): void
    {
        $this->prepare_paid_order();
        $this->reject(self::OP_REFUND, 'Transaction can only be refunded if it is settled.', 'VALIDATION', '91506');

        $message = $this->refund_error($this->make_refund(1000));

        $this->assertStringContainsString('Braintree Refund Error: Transaction can only be refunded if it is settled.', $message);
        $this->assertStringContainsString('Braintree can refund part of a payment only after it settles', $message);
        $this->assertSame([], $this->refund_updates);
        $this->assertSame([], $this->scheduled_refund_checks);
    }

    public function test_other_rejected_refund_throws_the_braintree_message(): void
    {
        $this->prepare_paid_order();
        $this->reject(self::OP_REFUND, 'Refund amount is too large.', 'VALIDATION', '91521');

        $message = $this->refund_error($this->make_refund(1000));

        $this->assertSame('Braintree Refund Error: Refund amount is too large.', $message);
    }

    public function test_unknown_refund_result_found_in_the_transaction_refunds_is_accepted(): void
    {
        $this->prepare_paid_order();
        $this->answer_status(self::OP_REFUND, 500);
        $this->answer(self::OP_NODE, ['node' => [
            '__typename' => 'Transaction',
            'id' => self::TRANSACTION_ID,
            'status' => 'SETTLED',
            'refunds' => [
                ['id' => 'other-refund', 'status' => 'SETTLED', 'orderId' => '7-r0', 'amount' => ['value' => '9.00', 'currencyCode' => 'USD']],
                ['id' => self::REFUND_ID, 'status' => 'SUBMITTED_FOR_SETTLEMENT', 'orderId' => '7-r0', 'amount' => ['value' => '10.00', 'currencyCode' => 'USD']],
            ],
        ]]);

        $this->assertTrue($this->make_provider()->refund($this->order, $this->make_refund(1000)));

        $this->assertSame(['id' => self::TRANSACTION_ID], $this->variables_of(self::OP_NODE));
        $this->assertSame([['refund_id' => self::REFUND_ID]], $this->refund_updates);
        $this->assertSame([[7, 1, 0, 3600]], $this->scheduled_refund_checks);
    }

    public function test_unknown_refund_result_without_a_matching_refund_throws(): void
    {
        $this->prepare_paid_order();
        $this->answer_status(self::OP_REFUND, 500);
        $this->answer(self::OP_NODE, ['node' => ['__typename' => 'Transaction', 'id' => self::TRANSACTION_ID, 'status' => 'SETTLED', 'refunds' => []]]);

        $message = $this->refund_error($this->make_refund(1000));

        $this->assertStringContainsString('Braintree did not confirm the refund', $message);
        $this->assertSame([], $this->refund_updates);
    }

    /**
     * @dataProvider unrefundable_transaction_ids
     */
    public function test_refund_without_a_real_transaction_id_makes_no_call(?string $transaction_id): void
    {
        $this->order->payment_status = PaymentStatus::PAID;
        $this->order->payment_transaction_id = $transaction_id;

        $message = $this->refund_error($this->make_refund(1000));

        $this->assertSame('This order has no Braintree payment to refund.', $message);
        $this->assertSame([], $this->http_calls);
    }

    public function unrefundable_transaction_ids(): array
    {
        return [
            'missing' => [null],
            'provisional local payment id' => ['lpm:' . self::PAYMENT_ID],
        ];
    }

    // Refund checks.

    /**
     * @dataProvider done_refund_statuses
     */
    public function test_refund_check_completes_a_settling_or_settled_refund(string $status): void
    {
        $this->seed_pending_refund();
        $this->answer(self::OP_NODE, ['node' => $this->braintree_refund($status)]);

        $this->make_provider()->run_refund_check(7, 1, 0);

        $this->assertSame(['id' => self::REFUND_ID], $this->variables_of(self::OP_NODE));
        $this->assertSame(RefundStatus::COMPLETED, $this->refund_update_status());
        $this->assertSame([], $this->scheduled_refund_checks);
    }

    public function done_refund_statuses(): array
    {
        return [
            'SETTLING' => ['SETTLING'],
            'SETTLED' => ['SETTLED'],
        ];
    }

    public function test_refund_check_completes_a_voided_payment(): void
    {
        $this->seed_pending_refund(RefundStatus::PENDING, self::TRANSACTION_ID);
        $this->answer(self::OP_NODE, ['node' => ['__typename' => 'Transaction', 'id' => self::TRANSACTION_ID, 'status' => 'VOIDED', 'refunds' => []]]);

        $this->make_provider()->run_refund_check(7, 1, 0);

        $this->assertSame(RefundStatus::COMPLETED, $this->refund_update_status());
    }

    public function test_refund_check_fails_a_failed_refund_with_a_warning(): void
    {
        $this->seed_pending_refund();
        $this->answer(self::OP_NODE, ['node' => $this->braintree_refund('FAILED')]);

        $this->make_provider()->run_refund_check(7, 1, 0);

        $this->assertSame(RefundStatus::FAILED, $this->refund_update_status());
        $this->assertSame([], $this->scheduled_refund_checks);
        $this->assert_logged('warning', 'refund 1 of order 7 failed with status FAILED');
    }

    public function test_refund_check_of_a_submitted_refund_checks_again(): void
    {
        $this->seed_pending_refund();
        $this->answer(self::OP_NODE, ['node' => $this->braintree_refund('SUBMITTED_FOR_SETTLEMENT')]);

        $this->make_provider()->run_refund_check(7, 1, 0);

        $this->assertNull($this->refund_update_status());
        $this->assertSame([[7, 1, 1, 18000]], $this->scheduled_refund_checks);
    }

    public function test_refund_check_with_an_unknown_result_checks_again(): void
    {
        $this->seed_pending_refund();
        $this->answer_status(self::OP_NODE, 500);

        $this->make_provider()->run_refund_check(7, 1, 2);

        $this->assertNull($this->refund_update_status());
        $this->assertSame([[7, 1, 3, 172800]], $this->scheduled_refund_checks);
    }

    /**
     * @dataProvider unchecked_refund_rows
     */
    public function test_refund_check_without_an_open_row_does_nothing(?string $status): void
    {
        if ($status !== null) {
            $this->seed_pending_refund($status);
        }

        $this->make_provider()->run_refund_check(7, 1, 0);

        $this->assertSame([], $this->http_calls);
        $this->assertNull($this->refund_update_status());
        $this->assertSame([], $this->scheduled_refund_checks);
    }

    public function unchecked_refund_rows(): array
    {
        return [
            'missing row' => [null],
            'completed row' => [RefundStatus::COMPLETED],
            'failed row' => [RefundStatus::FAILED],
        ];
    }

    public function test_refund_check_completes_a_cancelled_refund_that_settles(): void
    {
        $this->seed_pending_refund(RefundStatus::CANCELLED);
        $this->answer(self::OP_NODE, ['node' => $this->braintree_refund('SETTLED')]);

        $this->make_provider()->run_refund_check(7, 1, 0);

        $this->assertSame(RefundStatus::COMPLETED, $this->refund_update_status());
    }

    public function test_second_try_after_a_failed_refund_sends_the_same_key(): void
    {
        $this->prepare_paid_order();
        $first = $this->make_refund(1000, 1);
        $this->answer_refund();
        $provider = $this->make_provider();

        $provider->refund($this->order, $first);
        $first->status = RefundStatus::FAILED;
        $provider->refund($this->order, $this->make_refund(1000, 2));

        $calls = $this->calls_of(self::OP_REFUND);
        $this->assertSame($calls[0]['variables']['input']['apiRequestKey'], $calls[1]['variables']['input']['apiRequestKey']);
    }

    public function test_last_refund_check_logs_a_warning_and_schedules_nothing(): void
    {
        $this->seed_pending_refund();
        $this->answer(self::OP_NODE, ['node' => $this->braintree_refund('SUBMITTED_FOR_SETTLEMENT')]);

        $this->make_provider()->run_refund_check(7, 1, 4);

        $this->assertSame([], $this->scheduled_refund_checks);
        $this->assert_logged('warning', 'Braintree refund 1 of order 7 has no final state');
    }

    // Fakes and helpers.

    public function record_http_call(string $url, array $headers, $timeout, string $body): string
    {
        $decoded = json_decode($body, true);
        $operation = preg_match('/^\s*(?:query|mutation)\s+(\w+)/', (string) ($decoded['query'] ?? ''), $matches) ? $matches[1] : '';

        $this->http_calls[] = [
            'url' => $url,
            'headers' => $headers,
            'timeout' => $timeout,
            'raw_body' => $body,
            'operation' => $operation,
            'variables' => $decoded['variables'] ?? null,
        ];
        $this->events[] = $operation;

        return $operation;
    }

    public function respond_to(string $operation)
    {
        if (empty($this->responses[$operation])) {
            $this->unanswered[] = $operation;

            throw new Exception('No fake response for ' . $operation);
        }

        // The last queued answer repeats.
        [$status, $body] = count($this->responses[$operation]) > 1 ? array_shift($this->responses[$operation]) : $this->responses[$operation][0];

        return $this->make_response($status, $body);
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

        if ($method === 'find_by_transaction_id') {
            return $arguments[0] !== '' && $arguments[0] === $this->order->payment_transaction_id ? $this->order : null;
        }

        $this->order_calls[] = [$method, $arguments];

        if ($method === 'mark_payment_as_paid') {
            $this->order->payment_status = PaymentStatus::PAID;
        }

        if ($method === 'mark_payment_as_failed') {
            $this->order->payment_status = PaymentStatus::FAILED;
        }

        if ($method === 'set_transaction_id') {
            $this->order->payment_transaction_id = $arguments[1];
        }

        if ($method === 'set_payment_metadata') {
            $this->order->payment_metadata = ['gateway' => json_decode($arguments[1], true)];
        }

        if ($method === 'update_refund') {
            $this->refund_updates[] = $arguments[0];
        }

        return true;
    }

    public function record_check(array $check): void
    {
        if ($this->dispatch_fails) {
            throw new Exception('queue table is missing');
        }

        $this->scheduled_checks[] = $check;
        $this->events[] = 'check#' . $check[2];
    }

    protected function bind_fakes(): void
    {
        $this->bind_money_dependencies('USD');
        $this->bind_fakes_after_money();
    }

    protected function bind_fakes_after_money(): void
    {
        $test = $this;

        $http = new class($test) {
            protected $test;
            protected $headers = [];
            protected $timeout = null;
            protected $body = '';

            public function __construct($test)
            {
                $this->test = $test;
            }

            public function with_headers(array $headers)
            {
                $this->headers = array_merge($this->headers, $headers);

                return $this;
            }

            public function timeout($seconds)
            {
                $this->timeout = $seconds;

                return $this;
            }

            public function with_body($content, $type = 'application/json')
            {
                $this->body = $content;

                return $this;
            }

            public function post(string $url, $data = [])
            {
                $operation = $this->test->record_http_call($url, $this->headers, $this->timeout, (string) $this->body);

                return $this->test->respond_to($operation);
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

        $cache = new class($test) {
            protected $test;

            public function __construct($test)
            {
                $this->test = $test;
            }

            public function get($key, $default = null)
            {
                return $this->test->cache[$key] ?? $default;
            }

            public function put($key, $value, $ttl = null)
            {
                $this->test->cache[$key] = $value;
                $this->test->cache_puts[] = [$key, $value, $ttl];

                return true;
            }
        };

        $container = Container::get_instance();
        $container->instance('app', $container);
        $container->bind('client-request', fn() => new $http($test));
        $container->bind('log', fn() => $log);
        $container->bind('db', fn() => $db);
        $container->bind('cache', fn() => $cache);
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

    protected function make_response(int $status, $body)
    {
        return new class($status, $body) {
            protected $status;
            protected $body;

            public function __construct($status, $body)
            {
                $this->status = $status;
                $this->body = $body;
            }

            public function status()
            {
                return $this->status;
            }

            public function json($key = null, $default = null)
            {
                return $this->body;
            }
        };
    }

    protected function answer(string $operation, array $data): void
    {
        $this->responses[$operation][] = [200, ['data' => $data]];
    }

    protected function answer_status(string $operation, int $status): void
    {
        $this->responses[$operation][] = [$status, null];
    }

    protected function reject(string $operation, string $message, string $error_class = 'VALIDATION', string $legacy_code = ''): void
    {
        $this->responses[$operation][] = [200, [
            'data' => null,
            'errors' => [['message' => $message, 'extensions' => ['errorClass' => $error_class, 'legacyCode' => $legacy_code]]],
        ]];
    }

    protected function answer_accounts(?array $accounts = null): void
    {
        $accounts = $accounts ?? [$this->account('usd-account', 'USD', true), $this->account('eur-account', 'EUR', false)];

        $this->answer(self::OP_ACCOUNTS, ['viewer' => ['merchant' => ['merchantAccounts' => ['edges' => array_map(fn($account) => ['node' => $account], $accounts)]]]]);
    }

    protected function account(string $id, string $currency, bool $is_default, string $status = 'ACTIVE'): array
    {
        return ['id' => $id, 'currencyCode' => $currency, 'isDefault' => $is_default, 'status' => $status];
    }

    protected function answer_client_token(): void
    {
        $this->answer(self::OP_CLIENT_TOKEN, ['createClientToken' => ['clientToken' => 'client-token-1']]);
    }

    protected function answer_pay_calls(): void
    {
        $this->answer_accounts();
        $this->answer_client_token();
    }

    protected function answer_charge(string $operation, array $transaction): void
    {
        $this->answer($operation, [self::CHARGE_FIELDS[$operation] => ['transaction' => $transaction]]);
    }

    protected function answer_search(array ...$transactions): void
    {
        $this->answer(self::OP_SEARCH, ['transactions' => ['edges' => array_map(fn($transaction) => ['node' => $transaction], $transactions)]]);
    }

    protected function answer_vault(bool $verified): void
    {
        $this->answer(self::OP_VAULT, ['vaultUsBankAccount' => [
            'paymentMethod' => ['id' => 'vaulted-pm-1', 'details' => ['verified' => $verified, 'last4' => '6789']],
            'verification' => ['status' => $verified ? 'VERIFIED' : 'PROCESSOR_DECLINED'],
        ]]);
    }

    protected function answer_refund(): void
    {
        $this->answer(self::OP_REFUND, ['refundTransaction' => ['refund' => $this->braintree_refund('SUBMITTED_FOR_SETTLEMENT')]]);
    }

    protected function braintree_refund(string $status): array
    {
        return [
            '__typename' => 'Refund',
            'id' => self::REFUND_ID,
            'status' => $status,
            'orderId' => '7-r0',
            'amount' => ['value' => '10.00', 'currencyCode' => 'USD'],
        ];
    }

    protected function transaction(array $overrides = []): array
    {
        return array_merge([
            'id' => self::TRANSACTION_ID,
            'legacyId' => 'abc123',
            'status' => 'SUBMITTED_FOR_SETTLEMENT',
            'orderId' => self::ATTEMPT,
            'merchantAccountId' => 'usd-account',
            'amount' => ['value' => '25.00', 'currencyCode' => 'USD'],
            'riskData' => ['decision' => 'APPROVE'],
            'processorAuthorizationResponse' => ['legacyCode' => '1000', 'message' => 'Approved'],
            'paymentMethodSnapshot' => $this->card_snapshot(),
        ], $overrides);
    }

    protected function bank_transaction(string $status): array
    {
        return $this->transaction(['status' => $status, 'paymentMethodSnapshot' => [
            '__typename' => 'UsBankAccountTransactionDetails',
            'usBankAccount' => ['last4' => '6789', 'routingNumber' => '021000021'],
        ]]);
    }

    protected function card_snapshot(): array
    {
        return [
            '__typename' => 'CreditCardTransactionDetails',
            'creditCard' => [
                'brandCode' => 'VISA',
                'last4' => '1111',
                'bin' => '411111',
                'origin' => null,
                'threeDSecure' => ['authentication' => ['liabilityShifted' => true]],
            ],
        ];
    }

    protected function paypal_snapshot(?array $fee = null): array
    {
        return ['__typename' => 'PayPalTransactionDetails', 'payer' => ['email' => 'buyer@example.test'], 'transactionFee' => $fee];
    }

    protected function local_snapshot(): array
    {
        return ['__typename' => 'LocalPaymentDetails', 'type' => 'ideal'];
    }

    protected function calls_of(string $operation): array
    {
        return array_values(array_filter($this->http_calls, fn($call) => $call['operation'] === $operation));
    }

    protected function variables_of(string $operation, int $index = 0): array
    {
        $calls = $this->calls_of($operation);
        $this->assertArrayHasKey($index, $calls, sprintf('No %s call number %d.', $operation, $index));

        return $calls[$index]['variables'];
    }

    protected function charge_post(array $overrides = []): array
    {
        return array_merge([
            'attempt' => self::ATTEMPT,
            'method' => 'card',
            'nonce' => self::NONCE,
            'device_data' => self::DEVICE_DATA,
        ], $overrides);
    }

    protected function local_start_post(array $overrides = []): array
    {
        return array_merge(['attempt' => self::ATTEMPT, 'payment_id' => self::PAYMENT_ID], $overrides);
    }

    protected function notification_xml(string $kind, string $subject): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<notification><kind>' . $kind . '</kind><timestamp type="datetime">2026-12-02T10:00:00Z</timestamp>'
            . '<subject>' . $subject . '</subject></notification>';
    }

    /**
     * @return array{0: string, 1: string} The bt_signature and bt_payload values.
     */
    protected function signed(string $xml): array
    {
        $payload = base64_encode($xml);

        return [self::PUBLIC_KEY . '|' . hash_hmac('sha1', $payload, sha1(self::PRIVATE_KEY, true)), $payload];
    }

    protected function notify(string $kind, string $subject): bool
    {
        [$signature, $payload] = $this->signed($this->notification_xml($kind, $subject));

        return $this->make_provider()->handle_notification($signature, $payload);
    }

    protected function local_completed_subject(): string
    {
        return '<local-payment><payment-id>' . self::PAYMENT_ID . '</payment-id><payer-id>PAYER1</payer-id>'
            . '<payment-method-nonce>webhook-nonce-1</payment-method-nonce></local-payment>';
    }

    protected function local_ended_subject(string $element): string
    {
        return '<' . $element . '><payment-id>' . self::PAYMENT_ID . '</payment-id></' . $element . '>';
    }

    protected function transaction_subject(): string
    {
        return '<transaction><id>abc123</id><order-id>' . self::ATTEMPT . '</order-id><status>settled</status></transaction>';
    }

    protected function settings(): array
    {
        return [
            'public_key' => self::PUBLIC_KEY,
            'private_key' => self::PRIVATE_KEY,
            'google_merchant_id' => '',
            'sandbox' => true,
        ];
    }

    protected function cache_key(): string
    {
        return BraintreeConstant::CURRENCY_CACHE_KEY_PREFIX . md5('sandbox|' . self::PUBLIC_KEY);
    }

    protected function make_provider(?array $settings = null, bool $enabled = true): Braintree
    {
        $provider = new class($this) extends Braintree {
            protected $test;

            public function __construct($test)
            {
                $this->test = $test;
                $this->id = BraintreeConstant::PROVIDER_ID;
                $this->settings_key = BraintreeConstant::PROVIDER_ID;
                $this->title = 'Braintree';
                $this->is_offline = false;
                $this->init_admin_fields();
            }

            public function webhook_url()
            {
                return BraintreeTest::WEBHOOK_URL;
            }

            protected function asset_url(string $file): string
            {
                return BraintreeTest::ASSET_BASE_URL . $file . '?ver=1';
            }

            protected function dispatch_payment_check(int $order_id, string $attempt, int $check, bool $delayed, int $delay): void
            {
                $this->test->record_check([$order_id, $attempt, $check, $delayed, $delay]);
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

                if ($this->test->after_lock) {
                    ($this->test->after_lock)();
                }
            }

            public function find_order_or_fail(int $id)
            {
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
            protected $braintree_test;

            public function __construct($test = null)
            {
                parent::__construct();

                $this->braintree_test = $test;
            }

            public function refunds()
            {
                return new class($this->braintree_test) {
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
        $order->uuid = self::UUID;
        $order->payment_provider = 'braintree';
        $order->payment_status = PaymentStatus::UNPAID;
        $order->order_status = OrderStatus::PENDING;
        $order->currency_code = 'USD';
        $order->invoiced_total = 2500;
        $order->billing_first_name = 'Ada';
        $order->billing_last_name = 'Lovelace';
        $order->billing_email = 'ada@example.test';
        $order->billing_phone = '+1 555 010 0000';
        $order->billing_address_line1 = '1 Main St';
        $order->billing_address_line2 = 'Suite 2';
        $order->billing_city = 'Austin';
        $order->billing_state = 'TX';
        $order->billing_country = 'US';
        $order->billing_postal_code = '78701';
        $order->payment_metadata = ['gateway' => [
            'attempt' => self::ATTEMPT,
            'amount' => '25.00',
            'currency' => 'USD',
            'merchant_account_id' => 'usd-account',
            'ach_mandate' => BraintreeCheckout::ach_mandate_text('Test Store'),
        ]];

        return $order;
    }

    protected function use_eur_order(): void
    {
        $this->order->currency_code = 'EUR';
        $this->order->billing_country = 'NL';
    }

    protected function use_jpy_order(int $total): void
    {
        $this->bind_money_dependencies('JPY');
        $this->bind_fakes_after_money();
        $this->order->currency_code = 'JPY';
        $this->order->invoiced_total = $total;
    }

    protected function prepare_paid_order(): void
    {
        $this->order->payment_status = PaymentStatus::PAID;
        $this->order->payment_transaction_id = self::TRANSACTION_ID;
    }

    protected function prepare_local_order(): void
    {
        $this->order->payment_transaction_id = 'lpm:' . self::PAYMENT_ID;
        $this->order->payment_metadata = ['gateway' => array_merge($this->gateway_data(), ['method' => 'local', 'local_payment_id' => self::PAYMENT_ID])];
    }

    protected function make_refund(int $minor, int $id = 1): Refund
    {
        $refund = new class($this) extends Refund {
            protected $braintree_test;

            public function __construct($test = null)
            {
                parent::__construct();

                $this->braintree_test = $test;
            }

            public function update(array $attributes = [], array $options = [])
            {
                $this->braintree_test->refund_updates[] = $attributes;

                return true;
            }
        };

        $refund->id = $id;
        $refund->order_id = 7;
        $refund->invoiced_amount = $minor;
        $refund->reason = 'Damaged item';
        $refund->status = RefundStatus::PENDING;

        if (!in_array($refund, $this->recorded_refunds, true)) {
            $this->recorded_refunds[] = $refund;
        }

        return $refund;
    }

    protected function seed_pending_refund(string $status = RefundStatus::PENDING, string $reference = self::REFUND_ID): void
    {
        $this->recorded_refunds = [];
        $refund = $this->make_refund(1000);
        $refund->status = $status;
        $refund->refund_id = $reference;
        $this->recorded_refunds = [$refund];
    }

    protected function refund_error(Refund $refund): string
    {
        try {
            $this->make_provider()->refund($this->order, $refund);
        } catch (Exception $e) {
            return $e->getMessage();
        }

        $this->fail('An exception was expected.');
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

    protected function run_scheduled_checks(Braintree $provider): void
    {
        for ($index = 0; $index < count($this->scheduled_checks); $index++) {
            [$order_id, $attempt, $check, $delayed] = $this->scheduled_checks[$index];
            $provider->run_payment_check($order_id, $attempt, $check, $delayed);
        }
    }

    protected function gateway_data(): array
    {
        return $this->order->payment_metadata['gateway'];
    }

    protected function checkout_config(string $markup): array
    {
        $config = json_decode($this->inline_config($markup), true);
        $this->assertIsArray($config);

        return $config;
    }

    protected function inline_config(string $markup): string
    {
        $this->assertSame(1, preg_match('/<script>kirkiBraintreeCheckout\((\{.*\})\);<\/script>$/s', $markup, $matches));

        return $matches[1];
    }

    protected function request_key(string $seed): string
    {
        $hash = hash('sha256', $seed);

        return sprintf('%s-%s-%s-%s-%s', substr($hash, 0, 8), substr($hash, 8, 4), substr($hash, 12, 4), substr($hash, 16, 4), substr($hash, 20, 12));
    }

    protected function assert_redirect(string $url, RedirectResponse $response): void
    {
        $this->assertSame(303, $response->get_status());
        $this->assertSame($url, $response->get_url());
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

    protected function state_calls(): array
    {
        return array_values(array_filter(array_column($this->order_calls, 0), fn($method) => in_array($method, ['mark_payment_as_paid', 'mark_as_on_hold'], true)));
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
}
