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
use Kirki\Ecommerce\App\Payment\PaymentManager;
use Kirki\Ecommerce\Framework\Container;
use Kirki\Ecommerce\Framework\Exceptions\ValidationException;
use Kirki\Ecommerce\Framework\Route;
use Kirki\Ecommerce\Payments\Omise;
use Kirki\Ecommerce\Payments\OmiseApplePay;
use Kirki\Ecommerce\Payments\OmiseClient;
use Kirki\Ecommerce\Payments\OmiseConstant;
use Kirki\Ecommerce\Payments\OmiseMethodProvider;
use Kirki\Ecommerce\Payments\OmisePaymentCheckJob;
use Kirki\Ecommerce\Payments\OmiseRejectedException;
use Kirki\Ecommerce\Payments\OmiseTransactionBuilder;
use Kirki\Ecommerce\Payments\OmiseUnknownResultException;
use Kirki\Ecommerce\Tests\Unit\TestCase;

foreach (['OmiseConstant', 'OmiseRejectedException', 'OmiseUnknownResultException', 'OmiseClient', 'OmiseTransactionBuilder', 'OmiseApplePay', 'OmiseQrPopup', 'OmisePaymentCheckJob', 'OmiseRefundCheckJob', 'Omise', 'OmiseMethodProvider'] as $omise_class) {
    require_once dirname(__DIR__, 3) . '/payments/kirki-ecommerce-omise/src/' . $omise_class . '.php';
}

/**
 * The parts of a provider that reach WordPress or the queue.
 */
trait OmiseProviderFakes
{
    public function webhook_url()
    {
        return OmiseTest::WEBHOOK_URL;
    }

    protected function script_url(string $return_type): string
    {
        return 'https://shop.test/wp-json/kirki/payment/webhook/' . $this->id() . '?omise_return=' . $return_type;
    }

    protected function allow_redirect_to(string $url): void
    {
        $this->test->allowed_redirects[] = $url;
    }

    protected function dispatch_payment_check(int $order_id, string $charge_id, int $delay): void
    {
        if ($this->test->dispatch_fails) {
            throw new Exception('queue table is missing');
        }

        $this->test->scheduled_checks[] = [$order_id, $charge_id, $delay];
    }

    protected function dispatch_refund_check(int $order_id, int $refund_id, int $check, int $delay): void
    {
        $this->test->scheduled_refund_checks[] = [$order_id, $refund_id, $check, $delay];
    }
}

class OmiseTest extends TestCase
{
    const WEBHOOK_URL = 'https://shop.test/wp-json/kirki/payment/webhook/omise';
    const UUID = 'uuid-1';
    const ATTEMPT = 'a1b2c3d4e5f60718293a4b5c6d7e8f90';
    const TOKEN = 'tokn_test_5abc123';
    const CHARGE_ID = 'chrg_test_5abc123';
    const SECRET = 'skey_test_s3cr3t';
    const SUCCESS_URL = 'https://shop.test/checkout?order=success&uuid=uuid-1';
    const FAILED_URL = 'https://shop.test/checkout?order=failed&uuid=uuid-1';
    const HOME_URL = 'https://shop.test';
    const API = 'https://api.omise.co';

    /** @var array<int, array<string, mixed>> */
    public $http_calls = [];

    /** @var array<string, array<int, array{0: int, 1: mixed}>> */
    public $responses = [];

    /** @var array<int, array{0: string, 1: array}> */
    public $order_calls = [];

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

    /** @var array<int, Refund> */
    public $recorded_refunds = [];

    /** @var array<int, mixed> */
    public $refund_updates = [];

    /** @var array<int, array> */
    public $row_updates = [];

    /** @var array<string, mixed> */
    public $cache_store = [];

    /** @var array<string, string> Temporary files that Apple Pay wrote, by path. */
    public $applepay_files = [];

    /** @var int */
    public $applepay_hooks = 0;

    /** @var int Requests that were sent as JSON. */
    public $json_requests = 0;

    /** @var string[] External URLs that the provider allowed a redirect to. */
    public $allowed_redirects = [];

    /** @var array<string, mixed> Saved WordPress options. */
    public $options = [];

    const APPLE_URL = 'https://apple-pay-gateway.apple.com/paymentservices/paymentSession';

    protected function setUp(): void
    {
        parent::setUp();

        $this->order = $this->make_order();
        $this->bind_money_dependencies('USD');
        $this->bind_fakes();
    }

    protected function tearDown(): void
    {
        $router = new \ReflectionProperty(Route::class, 'site_router');
        $router->setAccessible(true);
        $router->setValue(null, null);

        parent::tearDown();
    }

    // Provider and settings.

    public function test_provider_is_online_with_id_omise(): void
    {
        $provider = $this->make_provider();

        $this->assertSame('omise', $provider->id());
        $this->assertFalse($provider->is_offline());
    }

    /**
     * Sandbox Mode, the livemode answer of Omise (null for no answer), and whether it is accepted.
     */
    public function sandbox_cases(): array
    {
        return [
            'sandbox, test account' => [true, false, true],
            'sandbox, live account' => [true, true, false],
            'sandbox, no answer' => [true, null, false],
            'live, live account' => [false, true, true],
            'live, test account' => [false, false, false],
            'live, no answer' => [false, null, true],
        ];
    }

    /**
     * @dataProvider sandbox_cases
     */
    public function test_a_save_follows_the_live_mode_that_omise_reports(bool $sandbox, ?bool $livemode, bool $accepted): void
    {
        $this->respond_with_livemode($livemode);

        try {
            $this->call($this->make_provider(), 'validate_settings', [['sandbox' => $sandbox, 'secret_key' => 'skey_1']]);
            $this->assertTrue($accepted);
        } catch (ValidationException $e) {
            $this->assertFalse($accepted);
        }
    }

    /**
     * @dataProvider sandbox_cases
     */
    public function test_a_payment_follows_the_live_mode_that_omise_reports(bool $sandbox, ?bool $livemode, bool $accepted): void
    {
        $this->respond_with_livemode($livemode);

        try {
            $this->make_provider($this->settings() + ['sandbox' => $sandbox])->pay($this->order);
            $this->assertTrue($accepted);
        } catch (Exception $e) {
            $this->assertFalse($accepted);
            $this->assertStringContainsString('Sandbox Mode', $e->getMessage());
            $this->assertSame(0, $this->count_order_calls('set_payment_metadata'));
        }
    }

    public function test_a_partial_save_uses_the_stored_sandbox_mode(): void
    {
        $this->respond_with_livemode(true);

        $this->expectException(ValidationException::class);
        $this->call($this->make_provider($this->settings() + ['sandbox' => true]), 'validate_settings', [['secret_key' => 'skey_1']]);
    }

    public function test_the_mode_does_not_come_from_the_key_text(): void
    {
        $this->respond_with_livemode(false);

        $this->assertTrue($this->call($this->make_provider(), 'validate_settings', [['sandbox' => true, 'public_key' => 'pkey_live_1', 'secret_key' => 'skey_live_1']]));
    }

    public function test_a_return_is_not_stopped_by_sandbox_mode(): void
    {
        $this->order->payment_metadata = ['gateway' => ['attempt' => static::ATTEMPT, 'charge_id' => static::CHARGE_ID]];
        $this->respond_with_livemode(true);
        $this->respond('GET', '/charges/' . static::CHARGE_ID, 200, $this->charge());

        $this->make_provider($this->settings() + ['sandbox' => true])->handle_browser_return(['order' => static::UUID]);

        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
    }

    // Other payment methods.

    public function test_the_form_has_no_method_options_when_every_method_is_off(): void
    {
        $markup = $this->make_provider($this->settings() + ['googlepay_merchant_id' => 'BCR2DN4T'])->pay($this->order)->value;

        $this->assertArrayNotHasKey('methodOptions', $this->checkout_config($markup));
    }

    public function test_the_form_lists_the_turned_on_methods(): void
    {
        $settings = $this->settings() + ['method_grabpay' => true, 'method_googlepay' => true, 'method_dana' => false];
        $markup = $this->make_provider($settings)->pay($this->order)->value;

        $this->assertSame(['otherPaymentMethods' => 'googlepay,grabpay'], $this->checkout_config($markup)['methodOptions']);
    }

    public function test_the_google_pay_merchant_id_is_sent_when_set(): void
    {
        $settings = $this->settings() + ['method_googlepay' => true, 'googlepay_merchant_id' => 'BCR2DN4T'];
        $markup = $this->make_provider($settings)->pay($this->order)->value;

        $this->assertSame('BCR2DN4T', $this->checkout_config($markup)['methodOptions']['googlepayMerchantId']);
    }

    public function test_a_turned_on_source_is_charged_and_redirects(): void
    {
        $this->respond('GET', '/sources/src_test_1', 200, ['object' => 'source', 'type' => 'grabpay', 'amount' => 2500, 'currency' => 'USD']);
        $this->respond('POST', '/charges', 200, $this->charge(['status' => 'pending', 'paid' => false, 'authorize_uri' => 'https://pay.omise.co/offsites/ofsp_1/pay']));

        $response = $this->make_provider($this->settings() + ['method_grabpay' => true])->handle_card_submission($this->submission(['omise_token' => 'src_test_1']));

        $charge_call = $this->http_calls[count($this->http_calls) - 1];
        $this->assertSame('https://pay.omise.co/offsites/ofsp_1/pay', $response->get_url());
        $this->assertSame('src_test_1', $charge_call['data']['source']);
        $this->assertArrayNotHasKey('card', $charge_call['data']);
        $this->assertSame(['https://pay.omise.co/offsites/ofsp_1/pay'], $this->allowed_redirects);
    }

    public function refused_sources(): array
    {
        return [
            'method is off' => [200, ['type' => 'alipay_cn', 'amount' => 2500, 'currency' => 'USD']],
            'wallet that gives a token' => [200, ['type' => 'googlepay', 'amount' => 2500, 'currency' => 'USD']],
            'other amount' => [200, ['type' => 'grabpay', 'amount' => 1, 'currency' => 'USD']],
            'other currency' => [200, ['type' => 'grabpay', 'amount' => 2500, 'currency' => 'THB']],
            'source cannot be read' => [500, null],
        ];
    }

    /**
     * @dataProvider refused_sources
     */
    public function test_a_refused_source_creates_no_charge(int $status, ?array $source): void
    {
        $this->respond('GET', '/sources/src_test_1', $status, $source);
        $settings = $this->settings() + ['method_grabpay' => true, 'method_googlepay' => true];

        $response = $this->make_provider($settings)->handle_card_submission($this->submission(['omise_token' => 'src_test_1']));

        $this->assertSame(static::FAILED_URL, $response->get_url());
        $this->assertSame([], array_filter($this->http_calls, fn($call) => $call['method'] === 'POST'));
    }

    public function test_every_method_switch_reaches_the_form(): void
    {
        $switches = array_diff_key(OmiseConstant::METHOD_SETTINGS, ['method_applepay' => '']);
        $markup = $this->make_provider($this->settings() + array_fill_keys(array_keys($switches), true))->pay($this->order)->value;

        $this->assertSame(implode(',', $switches), $this->checkout_config($markup)['methodOptions']['otherPaymentMethods']);
    }

    public function mapped_sources(): array
    {
        return [
            'installment bank' => ['installment_kbank', 'method_installment'],
            'konbini' => ['econtext', 'method_konbini'],
            'pay-easy' => ['econtext', 'method_pay_easy'],
            'japan online banking' => ['econtext', 'method_net_banking'],
            'mobile banking' => ['mobile_banking_scb', 'method_mobile_banking_scb'],
        ];
    }

    /**
     * @dataProvider mapped_sources
     */
    public function test_a_source_type_is_charged_only_when_its_setting_is_on(string $type, string $setting): void
    {
        $this->respond('GET', '/sources/src_test_1', 200, ['object' => 'source', 'type' => $type, 'amount' => 2500, 'currency' => 'USD']);
        $this->respond('POST', '/charges', 200, $this->charge(['status' => 'pending', 'paid' => false, 'authorize_uri' => 'https://pay.omise.co/offsites/ofsp_1/pay']));
        $submission = $this->submission(['omise_token' => 'src_test_1']);

        $off = $this->make_provider($this->settings() + ['method_grabpay' => true])->handle_card_submission($submission);

        $this->assertSame(static::FAILED_URL, $off->get_url());

        $on = $this->make_provider($this->settings() + [$setting => true])->handle_card_submission($submission);

        $this->assertSame('https://pay.omise.co/offsites/ofsp_1/pay', $on->get_url());
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
    }

    public function test_an_installment_charge_repeats_the_interest_choice_of_its_source(): void
    {
        $this->respond('GET', '/sources/src_test_1', 200, ['object' => 'source', 'type' => 'installment_bay', 'amount' => 2500, 'currency' => 'USD', 'zero_interest_installments' => true]);
        $this->respond('POST', '/charges', 200, $this->charge(['status' => 'pending', 'paid' => false, 'authorize_uri' => 'https://pay.omise.co/offsites/ofsp_1/pay']));

        $this->make_provider($this->settings() + ['method_installment' => true])->handle_card_submission($this->submission(['omise_token' => 'src_test_1']));

        $this->assertTrue($this->http_calls[count($this->http_calls) - 1]['data']['zero_interest_installments']);
    }

    // QR popup.

    public function test_the_popup_script_is_added_only_for_a_qr_method(): void
    {
        $plain = $this->make_provider($this->settings() + ['method_grabpay' => true])->pay($this->order)->value;
        $qr = $this->make_provider($this->settings() + ['method_promptpay' => true])->pay($this->order)->value;

        $this->assertStringNotContainsString('function kirkiEcommerceOmiseQr', $plain);
        $this->assertArrayNotHasKey('qr', $this->checkout_config($plain));
        $this->assertStringContainsString('function kirkiEcommerceOmiseQr', $qr);
        $this->assertSame(['order', 'attempt'], array_keys($this->checkout_config($qr)['qr']['fields']));
    }

    public function test_a_qr_source_gets_the_qr_code_and_keeps_the_order_unpaid(): void
    {
        $this->respond('GET', '/sources/src_test_1', 200, ['object' => 'source', 'type' => 'promptpay', 'amount' => 2500, 'currency' => 'USD']);
        $this->respond('POST', '/charges', 200, $this->charge([
            'status' => 'pending',
            'paid' => false,
            'expires_at' => '2030-01-01T00:00:00Z',
            'authorize_uri' => 'https://pay.omise.co/offsites/ofsp_1/pay',
            'source' => ['type' => 'promptpay', 'scannable_code' => ['image' => ['download_uri' => 'https://api.omise.co/qr.svg']]],
        ]));

        $payment = $this->make_provider($this->settings() + ['method_promptpay' => true])->handle_script_submission($this->submission(['omise_token' => 'src_test_1']));

        $this->assertSame('https://api.omise.co/qr.svg', $payment['qr']);
        $this->assertSame('2030-01-01T00:00:00Z', $payment['expiresAt']);
        $this->assertStringContainsString('25.00', $payment['amount']);
        $this->assertStringContainsString('omise_return=status', $payment['statusUrl']);
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_paid'));
    }

    public function test_a_script_submission_without_a_qr_code_gets_the_next_page(): void
    {
        $this->respond('GET', '/sources/src_test_1', 200, ['object' => 'source', 'type' => 'grabpay', 'amount' => 2500, 'currency' => 'USD']);
        $this->respond('POST', '/charges', 200, $this->charge(['status' => 'pending', 'paid' => false, 'authorize_uri' => 'https://pay.omise.co/offsites/ofsp_1/pay']));

        $payment = $this->make_provider($this->settings() + ['method_grabpay' => true])->handle_script_submission($this->submission(['omise_token' => 'src_test_1']));

        $this->assertSame(['redirect' => 'https://pay.omise.co/offsites/ofsp_1/pay'], $payment);
    }

    public function popup_statuses(): array
    {
        return [
            'paid' => [[], 'paid', self::SUCCESS_URL],
            'pending' => [['status' => 'pending', 'paid' => false], 'pending', null],
            'expired' => [['status' => 'expired', 'paid' => false], 'failed', self::FAILED_URL],
        ];
    }

    /**
     * @dataProvider popup_statuses
     */
    public function test_the_popup_status_follows_the_charge(array $charge, string $status, ?string $url): void
    {
        $this->order->payment_metadata = ['gateway' => ['attempt' => static::ATTEMPT, 'charge_id' => static::CHARGE_ID]];
        $this->respond('GET', '/charges/' . static::CHARGE_ID, 200, $this->charge($charge));

        [$code, $body] = $this->make_provider()->handle_status_request(['order' => static::UUID, 'attempt' => static::ATTEMPT]);

        $this->assertSame(200, $code);
        $this->assertSame($status, $body['status']);
        $this->assertSame($url, $body['url'] ?? null);
        $this->assertSame($status === 'paid' ? 1 : 0, $this->count_order_calls('mark_payment_as_paid'));
    }

    public function test_the_popup_status_needs_the_attempt_token(): void
    {
        $this->order->payment_metadata = ['gateway' => ['attempt' => static::ATTEMPT, 'charge_id' => static::CHARGE_ID]];

        foreach ([['order' => static::UUID], ['order' => static::UUID, 'attempt' => 'wrong']] as $data) {
            $this->assertSame([404, []], $this->make_provider()->handle_status_request($data));
        }

        $this->assertSame([], $this->http_calls);
    }

    // Separate checkout options.

    public function test_a_method_is_registered_when_it_is_on_or_was_used(): void
    {
        $this->options['omise_ocbc'] = ['is_enabled' => true];

        $this->assertSame(['method_paypay', 'method_ocbc'], OmiseMethodProvider::registrable_switches(['method_paypay' => true, 'method_atome' => false]));
    }

    public function test_a_method_is_offered_only_when_omise_and_its_switch_are_on(): void
    {
        $this->assertTrue($this->make_method_provider('method_paypay')->enabled());
        $this->assertFalse($this->make_method_provider('method_paypay', $this->settings() + ['method_paypay' => true])->enabled());
        $this->assertFalse($this->make_method_provider('method_paypay', $this->settings() + ['is_enabled' => true])->enabled());
    }

    public function test_a_stored_disabled_state_does_not_hide_a_turned_on_method(): void
    {
        $this->options['omise_paypay'] = ['is_enabled' => false];

        $this->assertTrue($this->make_method_provider('method_paypay')->enabled());
    }

    public function test_a_method_is_not_listed_and_saves_no_keys(): void
    {
        $provider = $this->make_method_provider('method_paypay');

        $provider->save_settings(['secret_key' => 'skey_other']);

        $this->assertFalse($provider->is_listed());
        $this->assertTrue($this->make_provider()->is_listed());
        $this->assertSame(['omise_paypay' => ['used' => true]], $this->options);
        $this->assertSame([], $provider->settings());
        $this->assertSame([], $provider->admin_fields());
        $this->assertSame(['JPY'], $provider->supported_currencies());
        $this->assertFalse($provider->supports_currency('THB'));
    }

    public function redirect_methods(): array
    {
        return [
            'paypay' => ['method_paypay', '', ['type' => 'paypay']],
            'shopeepay on a computer' => ['method_shopeepay_app', 'Mozilla/5.0 (Macintosh)', ['type' => 'shopeepay_jumpapp']],
            'shopeepay on android' => ['method_shopeepay_app', 'Mozilla/5.0 (Linux; Android 14)', ['type' => 'shopeepay_jumpapp', 'platform_type' => 'ANDROID']],
            'ocbc on iphone' => ['method_ocbc', 'Mozilla/5.0 (iPhone; CPU iPhone OS 17)', ['type' => 'mobile_banking_ocbc', 'platform_type' => 'IOS']],
            'wechat pay' => ['method_wechat_pay', '', ['type' => 'wechat_pay', 'ip' => '203.0.113.9']],
        ];
    }

    /**
     * @dataProvider redirect_methods
     */
    public function test_a_redirect_method_charges_its_source_and_redirects(string $switch, string $user_agent, array $source): void
    {
        $provider = $this->make_method_provider($switch);
        $this->order->user_agent = $user_agent;
        $this->order->ip_address = '203.0.113.9';
        $this->respond('POST', '/charges', 200, $this->charge(['status' => 'pending', 'paid' => false, 'authorize_uri' => 'https://pay.omise.co/offsites/ofsp_1/pay']));

        $action = $provider->pay($this->order);

        $this->assertSame(PaymentActionType::REDIRECT, $action->type);
        $this->assertSame('https://pay.omise.co/offsites/ofsp_1/pay', $action->value);
        $this->assertSame($source, $this->http_calls[count($this->http_calls) - 1]['data']['source']);
        $this->assertSame(static::CHARGE_ID, $this->order->payment_metadata['gateway']['charge_id']);
        $this->assertNotEmpty($this->order->payment_metadata['gateway']['attempt']);
        $this->assertArrayHasKey($provider->id(), $this->options);
    }

    public function test_atome_sends_the_phone_items_and_address(): void
    {
        $provider = $this->make_method_provider('method_atome');
        $this->order->billing_phone = '+66812345678';
        $this->order->shipping_address_line1 = '1 Test Road';
        $this->order->shipping_country = 'TH';
        $this->order->billing_city = 'Bangkok';
        $this->order->items = [(object) ['sku' => '', 'product_id' => 5, 'product_name' => 'Mug', 'invoiced_price' => 2500, 'quantity' => 1]];
        $this->respond('POST', '/charges', 200, $this->charge(['status' => 'pending', 'paid' => false, 'authorize_uri' => 'https://pay.omise.co/offsites/ofsp_1/pay']));

        $provider->pay($this->order);

        $source = $this->http_calls[count($this->http_calls) - 1]['data']['source'];
        $this->assertSame('+66812345678', $source['phone_number']);
        $this->assertSame([['sku' => '5', 'name' => 'Mug', 'amount' => 2500, 'quantity' => 1]], $source['items']);
        $this->assertSame(['street1' => '1 Test Road', 'city' => 'Bangkok', 'state' => '', 'country' => 'TH', 'postal_code' => ''], $source['shipping']);
    }

    public function test_atome_without_a_phone_creates_no_charge(): void
    {
        $provider = $this->make_method_provider('method_atome');

        try {
            $provider->pay($this->order);
            $this->fail('Atome needs a phone number.');
        } catch (Exception $e) {
            $this->assertStringContainsString('phone number', $e->getMessage());
        }

        $this->assertSame([], array_filter($this->http_calls, fn($call) => $call['method'] === 'POST'));
    }

    public function test_a_method_refuses_another_currency(): void
    {
        $provider = $this->make_method_provider('method_paypay');
        $this->order->currency_code = 'THB';

        $this->expectException(Exception::class);
        $provider->pay($this->order);
    }

    public function test_a_qr_method_returns_the_popup(): void
    {
        $provider = $this->make_method_provider('method_truemoney_qr');
        $this->respond('POST', '/charges', 200, $this->charge([
            'status' => 'pending',
            'paid' => false,
            'authorize_uri' => 'https://pay.omise.co/offsites/ofsp_1/pay',
            'source' => ['type' => 'truemoney_qr', 'scannable_code' => ['image' => ['download_uri' => 'https://api.omise.co/qr.png']]],
        ]));

        $action = $provider->pay($this->order);

        $this->assertSame(PaymentActionType::HTML, $action->type);
        $this->assertStringContainsString('kirkiEcommerceOmiseQr({', $action->value);
        $this->assertStringContainsString('https://api.omise.co/qr.png', $action->value);
        $this->assertStringContainsString('omise_truemoney_qr?omise_return=status', $action->value);
        $this->assertSame([], $this->allowed_redirects);
    }

    public function test_the_webhook_of_omise_settles_an_order_of_a_method(): void
    {
        $this->order->payment_provider = 'omise_paypay';
        $this->respond('GET', '/charges/' . static::CHARGE_ID, 200, $this->charge());

        $this->make_provider()->handle_webhook_event($this->event('charge.complete'));

        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
    }

    public function test_a_method_settles_its_own_webhook_and_refunds(): void
    {
        $provider = $this->make_method_provider('method_paypay');
        $this->order->currency_code = 'USD';
        $this->respond('GET', '/charges/' . static::CHARGE_ID, 200, $this->charge());
        $this->respond('POST', '/charges/' . static::CHARGE_ID . '/refunds', 200, ['object' => 'refund', 'id' => 'rfnd_test_1']);

        $provider->handle_webhook_event($this->event('charge.complete'));

        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
        $this->assertTrue($provider->refund($this->order, $this->make_refund(1000)));
        $this->assertCount(1, $this->scheduled_refund_checks);
    }

    public function test_a_check_job_runs_the_provider_of_the_order(): void
    {
        $asked = new \ArrayObject();
        Container::get_instance()->bind(PaymentManager::class, fn() => new class($asked) {
            protected $asked;

            public function __construct($asked)
            {
                $this->asked = $asked;
            }

            public function get_provider($id)
            {
                $this->asked[] = $id;

                return null;
            }
        });

        (new OmisePaymentCheckJob(7, static::CHARGE_ID, 'omise_paypay'))->handle();
        (new OmisePaymentCheckJob(7, static::CHARGE_ID))->handle();

        $this->assertSame(['omise_paypay', 'omise'], $asked->getArrayCopy());
    }

    // Apple Pay.

    public function test_apple_pay_is_offered_only_when_it_is_set_up(): void
    {
        $ready = $this->applepay_settings();
        $markup = $this->make_provider($ready)->pay($this->order)->value;
        $options = $this->checkout_config($markup)['methodOptions'];

        $this->assertSame('applepay', $options['otherPaymentMethods']);
        $this->assertSame('merchant.shop.test', $options['applepayMerchantId']);
        $this->assertStringContainsString('omise_return=applepay', $options['applepayValidationUrl']);

        foreach (['applepay_merchant_id', 'applepay_certificate', 'applepay_private_key'] as $missing) {
            $markup = $this->make_provider(array_merge($ready, [$missing => '']))->pay($this->order)->value;

            $this->assertArrayNotHasKey('methodOptions', $this->checkout_config($markup), $missing);
        }
    }

    public function test_a_private_key_of_another_certificate_fails_the_save(): void
    {
        [$certificate, $key] = $this->certificate_pair();
        [, $other_key] = $this->certificate_pair();
        $provider = $this->make_provider();

        $this->assertTrue($this->call($provider, 'validate_settings', [['method_applepay' => true, 'applepay_certificate' => $certificate, 'applepay_private_key' => $key]]));
        $this->assertTrue($this->call($provider, 'validate_settings', [['method_applepay' => true, 'applepay_certificate' => str_replace("\n", ' ', $certificate), 'applepay_private_key' => str_replace("\n", '', $key)]]));

        $this->expectException(ValidationException::class);
        $this->call($provider, 'validate_settings', [['method_applepay' => true, 'applepay_certificate' => $certificate, 'applepay_private_key' => $other_key]]);
    }

    public function test_a_wrong_apple_pay_key_is_not_checked_while_apple_pay_is_off(): void
    {
        [$certificate] = $this->certificate_pair();
        [, $other_key] = $this->certificate_pair();

        $this->assertTrue($this->call($this->make_provider(), 'validate_settings', [['method_applepay' => false, 'applepay_certificate' => $certificate, 'applepay_private_key' => $other_key]]));
    }

    public function test_wallet_fields_follow_their_switch_and_sandbox_is_last(): void
    {
        $fields = $this->make_provider()->admin_fields();
        $names = array_column($fields, 'name');
        $show_if = array_column($fields, 'show_if', 'name');

        $this->assertSame(
            ['method_googlepay', 'googlepay_merchant_id', 'method_applepay', 'applepay_merchant_id', 'applepay_certificate', 'applepay_private_key', 'method_grabpay'],
            array_slice($names, array_search('method_googlepay', $names, true), 7)
        );
        $this->assertSame([
            'googlepay_merchant_id' => 'method_googlepay',
            'applepay_merchant_id' => 'method_applepay',
            'applepay_certificate' => 'method_applepay',
            'applepay_private_key' => 'method_applepay',
        ], $show_if);
        $this->assertSame('sandbox', end($names));
    }

    public function other_hosts(): array
    {
        return [
            'other domain' => ['https://evil.test/paymentSession'],
            'suffix trick' => ['https://apple-pay-gateway.apple.com.evil.test/paymentSession'],
            'not https' => ['http://apple-pay-gateway.apple.com/paymentSession'],
            'user part' => ['https://apple-pay-gateway.apple.com@evil.test/paymentSession'],
            'port' => ['https://apple-pay-gateway.apple.com:8443/paymentSession'],
            'backslash' => ['https://evil.test\\@apple-pay-gateway.apple.com/paymentSession'],
            'empty' => [''],
        ];
    }

    /**
     * @dataProvider other_hosts
     */
    public function test_the_certificate_is_not_sent_to_another_host(string $url): void
    {
        [$status] = $this->make_provider($this->applepay_settings())->handle_applepay_validation($url);

        $this->assertSame(400, $status);
        $this->assertSame([], $this->http_calls);
        $this->assertSame([], $this->applepay_files);
    }

    public function test_a_valid_validation_returns_the_session_and_removes_the_files(): void
    {
        $this->respond('POST', '/paymentSession', 200, ['merchantSessionIdentifier' => 'abc']);

        [$status, $session] = $this->make_provider($this->applepay_settings())->handle_applepay_validation(static::APPLE_URL);

        $this->assertSame(200, $status);
        $this->assertSame(['merchantSessionIdentifier' => 'abc'], $session);
        $this->assertSame('merchant.shop.test', $this->http_calls[0]['data']['merchantIdentifier']);
        $this->assertCount(2, $this->applepay_files);
        $this->assertSame(0, $this->applepay_hooks);

        foreach (array_keys($this->applepay_files) as $path) {
            $this->assertFileDoesNotExist($path);
        }
    }

    public function test_a_failed_validation_removes_the_files_and_logs_no_key(): void
    {
        $this->respond('POST', '/paymentSession', 400, ['statusMessage' => 'no']);
        $settings = $this->applepay_settings();

        [$status] = $this->make_provider($settings)->handle_applepay_validation(static::APPLE_URL);

        $this->assertSame(502, $status);
        $this->assertSame(0, $this->applepay_hooks);

        foreach ($this->applepay_files as $path => $mode) {
            $this->assertSame('0600', $mode);
            $this->assertFileDoesNotExist($path);
        }

        $this->assertStringNotContainsString('PRIVATE KEY', wp_json_encode($this->logs));
    }

    public function test_validation_is_refused_when_apple_pay_is_off(): void
    {
        [$status] = $this->make_provider()->handle_applepay_validation(static::APPLE_URL);

        $this->assertSame(404, $status);
        $this->assertSame([], $this->http_calls);
    }

    protected function applepay_settings(): array
    {
        [$certificate, $key] = $this->certificate_pair();

        return $this->settings() + [
            'method_applepay' => true,
            'applepay_merchant_id' => 'merchant.shop.test',
            'applepay_certificate' => $certificate,
            'applepay_private_key' => $key,
        ];
    }

    protected function certificate_pair(): array
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $request = openssl_csr_new(['commonName' => 'merchant.shop.test'], $key);
        openssl_x509_export(openssl_csr_sign($request, null, $key, 1), $certificate);
        openssl_pkey_export($key, $private_key);

        return [$certificate, $private_key];
    }

    protected function respond_with_livemode(?bool $livemode): void
    {
        if ($livemode === null) {
            $this->respond('GET', '/account', 500, null);

            return;
        }

        $this->respond('GET', '/account', 200, ['object' => 'account', 'supported_currencies' => ['USD'], 'livemode' => $livemode]);
    }

    public function test_keys_need_their_prefix(): void
    {
        foreach ([['public_key' => 'skey_test_1'], ['secret_key' => 'pkey_test_1']] as $settings) {
            try {
                $this->call($this->make_provider(), 'validate_settings', [$settings]);
                $this->fail('A wrong key prefix must fail.');
            } catch (ValidationException $e) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_matching_keys_pass_and_a_partial_save_works(): void
    {
        $provider = $this->make_provider();

        $this->assertTrue($this->call($provider, 'validate_settings', [['public_key' => 'pkey_1', 'secret_key' => 'skey_1']]));
        $this->assertTrue($this->call($provider, 'validate_settings', [['public_key' => 'pkey_test_1']]));
    }

    public function test_webhook_secret_must_be_base64(): void
    {
        $provider = $this->make_provider();

        $this->assertTrue($this->call($provider, 'validate_settings', [['webhook_secret' => base64_encode('secret')]]));
        $this->assertTrue($this->call($provider, 'validate_settings', [['webhook_secret' => '']]));

        $this->expectException(ValidationException::class);
        $this->call($provider, 'validate_settings', [['webhook_secret' => '%%%not base64%%%']]);
    }

    public function test_signature_check_passes_when_no_secret_is_set(): void
    {
        $this->assertTrue($this->make_provider()->has_valid_signature('{}', '', ''));
    }

    public function test_signature_check_accepts_a_valid_signature_and_a_rotated_pair(): void
    {
        $key = 'webhook-key';
        $provider = $this->make_provider($this->settings() + ['webhook_secret' => base64_encode($key)]);
        $body = '{"key":"charge.complete"}';
        $good = hash_hmac('sha256', '1758696391.' . $body, $key);

        $this->assertTrue($provider->has_valid_signature($body, $good, '1758696391'));
        $this->assertTrue($provider->has_valid_signature($body, str_repeat('a', 64) . ',' . strtoupper($good), '1758696391'));
    }

    public function test_signature_check_rejects_a_bad_missing_or_replayed_signature(): void
    {
        $key = 'webhook-key';
        $provider = $this->make_provider($this->settings() + ['webhook_secret' => base64_encode($key)]);
        $body = '{"key":"charge.complete"}';
        $good = hash_hmac('sha256', '1758696391.' . $body, $key);

        $this->assertFalse($provider->has_valid_signature($body, '', '1758696391'));
        $this->assertFalse($provider->has_valid_signature($body, $good, ''));
        $this->assertFalse($provider->has_valid_signature($body . ' ', $good, '1758696391'));
        $this->assertFalse($provider->has_valid_signature($body, $good, '1758696392'));
    }

    public function test_supported_currencies_come_from_the_account_and_are_cached(): void
    {
        $this->respond('GET', '/account', 200, ['object' => 'account', 'supported_currencies' => ['thb', 'JPY']]);
        $provider = $this->make_provider();

        $this->assertSame(['THB', 'JPY'], $provider->supported_currencies());
        $this->assertSame(['THB', 'JPY'], $provider->supported_currencies());
        $this->assertCount(1, $this->http_calls);
    }

    public function test_a_failed_account_read_gives_an_empty_list_that_is_cached(): void
    {
        $this->respond('GET', '/account', 500, null);
        $provider = $this->make_provider();

        $this->assertSame([], $provider->supported_currencies());
        $this->assertSame([], $provider->supported_currencies());
        $this->assertCount(1, $this->http_calls);
    }

    public function test_supported_currencies_is_empty_without_a_secret_key(): void
    {
        $this->assertSame([], $this->make_provider(['public_key' => 'pkey_test_1'])->supported_currencies());
        $this->assertSame([], $this->http_calls);
    }

    // Client.

    public function test_client_sends_auth_version_and_timeout(): void
    {
        $this->respond('GET', '/charges/' . static::CHARGE_ID, 200, $this->charge());

        (new OmiseClient(static::SECRET))->get_charge(static::CHARGE_ID);

        $call = $this->http_calls[0];
        $this->assertSame(static::API . '/charges/' . static::CHARGE_ID, $call['url']);
        $this->assertSame('Basic ' . base64_encode(static::SECRET . ':'), $call['headers']['Authorization']);
        $this->assertSame('2019-05-29', $call['headers']['Omise-Version']);
        $this->assertSame(30, $call['timeout']);
    }

    public function test_client_maps_an_error_object_to_a_rejection(): void
    {
        $this->respond('GET', '/charges/' . static::CHARGE_ID, 404, ['object' => 'error', 'code' => 'not_found', 'message' => 'charge not found']);

        try {
            (new OmiseClient(static::SECRET))->get_charge(static::CHARGE_ID);
            $this->fail('A rejection must throw.');
        } catch (OmiseRejectedException $e) {
            $this->assertSame('charge not found', $e->getMessage());
            $this->assertSame('not_found', $e->error_code());
        }
    }

    public function test_client_does_not_repeat_the_server_message_for_a_wrong_key(): void
    {
        $this->respond('GET', '/charges/' . static::CHARGE_ID, 401, ['object' => 'error', 'code' => 'authentication_failure', 'message' => 'authentication failed']);

        try {
            (new OmiseClient(static::SECRET))->get_charge(static::CHARGE_ID);
            $this->fail('A rejection must throw.');
        } catch (OmiseRejectedException $e) {
            $this->assertStringContainsString('Secret Key', $e->getMessage());
            $this->assertStringNotContainsString(static::SECRET, $e->getMessage());
        }
    }

    public function test_client_treats_a_declined_charge_as_a_rejection(): void
    {
        $this->respond('POST', '/charges', 200, $this->charge(['status' => 'failed', 'paid' => false, 'failure_code' => 'insufficient_fund', 'failure_message' => 'insufficient funds in the account']));

        try {
            (new OmiseClient(static::SECRET))->create_charge(['amount' => 2500]);
            $this->fail('A declined charge must throw.');
        } catch (OmiseRejectedException $e) {
            $this->assertSame('insufficient_fund: insufficient funds in the account', $e->getMessage());
        }
    }

    /**
     * @dataProvider unknown_results
     */
    public function test_client_maps_unclear_answers_to_an_unknown_result(int $status, $body): void
    {
        $this->respond('GET', '/charges/' . static::CHARGE_ID, $status, $body);

        $this->expectException(OmiseUnknownResultException::class);

        (new OmiseClient(static::SECRET))->get_charge(static::CHARGE_ID);
    }

    public function unknown_results(): array
    {
        return [
            'server error' => [500, ['object' => 'error', 'code' => 'internal_error', 'message' => 'x']],
            'bad gateway' => [502, null],
            'rate limit' => [429, ['object' => 'error', 'code' => 'too_many_requests', 'message' => 'x']],
            'not json' => [200, null],
            'html page' => [200, 'not json'],
        ];
    }

    public function test_client_maps_a_timeout_to_an_unknown_result_without_the_key(): void
    {
        $this->respond('POST', '/charges', 0, new Exception('cURL error 28: timed out for ' . static::SECRET));

        try {
            (new OmiseClient(static::SECRET))->create_charge(['card' => static::TOKEN]);
            $this->fail('A timeout must throw.');
        } catch (OmiseUnknownResultException $e) {
            $this->assertStringNotContainsString(static::SECRET, $e->getMessage());
            $this->assertStringNotContainsString(static::TOKEN, $e->getMessage());
        }
    }

    // Starting a payment.

    public function test_pay_returns_the_script_and_the_card_form_config(): void
    {
        $action = $this->make_provider()->pay($this->order);

        $this->assertSame(PaymentActionType::HTML, $action->type);
        $this->assertStringContainsString('<script src="https://cdn.omise.co/omise.js"></script>', $action->value);

        $config = $this->checkout_config($action->value);
        $stored = $this->order->payment_metadata['gateway'];

        $this->assertSame('pkey_test_1', $config['publicKey']);
        $this->assertSame(2500, $config['amount']);
        $this->assertSame('USD', $config['currency']);
        $this->assertSame('en', $config['locale']);
        $this->assertSame(static::WEBHOOK_URL . '?omise_return=card', $config['submitUrl']);
        $this->assertSame(static::FAILED_URL, $config['failedUrl']);
        $this->assertSame(static::UUID, $config['fields']['order']);
        $this->assertSame($stored['attempt'], $config['fields']['attempt']);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $stored['attempt']);
        $this->assertSame(2500, $stored['amount']);
        $this->assertSame('USD', $stored['currency']);
        $this->assertStringNotContainsString(static::SECRET, $action->value);
    }

    public function test_pay_sends_zero_decimal_amounts_as_they_are(): void
    {
        $this->order->currency_code = 'JPY';
        $this->order->invoiced_total = 1500;

        $config = $this->checkout_config($this->make_provider()->pay($this->order)->value);

        $this->assertSame(1500, $config['amount']);
        $this->assertSame('JPY', $config['currency']);
    }

    public function test_pay_markup_keeps_hostile_values_inside_the_json(): void
    {
        $this->order->uuid = 'x</script><script>alert(1)</script>';

        $markup = $this->make_provider()->pay($this->order)->value;

        $this->assertStringNotContainsString('</script><script>alert', $markup);
        $this->assertSame($this->order->uuid, $this->checkout_config($markup)['fields']['order']);
    }

    public function test_pay_throws_and_logs_when_disabled(): void
    {
        try {
            $this->make_provider(null, false)->pay($this->order);
            $this->fail('A disabled gateway must throw.');
        } catch (Exception $e) {
            $this->assertStringContainsString('Omise Payment Error', $e->getMessage());
        }

        $this->assert_logged('error', 'could not start the payment of order 7');
        $this->assertSame([], $this->http_calls);
    }

    public function test_pay_throws_when_a_key_is_missing(): void
    {
        $this->expectException(Exception::class);

        try {
            $this->make_provider(['public_key' => 'pkey_test_1'])->pay($this->order);
        } finally {
            $this->assertSame([], $this->http_calls);
            $this->assert_logged('error', 'keys are missing');
        }
    }

    public function test_pay_throws_for_a_currency_that_the_account_does_not_accept(): void
    {
        $this->respond('GET', '/account', 200, ['supported_currencies' => ['THB']]);

        $this->expectException(Exception::class);

        $this->make_provider()->pay($this->order);
    }

    public function test_builder_builds_the_charge_fields(): void
    {
        $fields = (new OmiseTransactionBuilder($this->order))->build_charge(static::TOKEN, static::ATTEMPT, 'https://r', static::WEBHOOK_URL);

        $this->assertSame(2500, $fields['amount']);
        $this->assertSame('usd', $fields['currency']);
        $this->assertSame(static::TOKEN, $fields['card']);
        $this->assertSame('true', $fields['capture']);
        $this->assertSame('https://r', $fields['return_uri']);
        $this->assertSame('kirki-omise-uuid-1-a1b2c3d4e5f6', $fields['ref_id']);
        $this->assertSame(['order_id' => '7', 'attempt' => static::ATTEMPT], $fields['metadata']);
        $this->assertSame([static::WEBHOOK_URL], $fields['webhook_endpoints']);
        $this->assertArrayNotHasKey('webhook_endpoints', (new OmiseTransactionBuilder($this->order))->build_charge(static::TOKEN, static::ATTEMPT, 'https://r', null));
    }

    // Card submission.

    public function test_card_submission_sends_the_shopper_to_three_d_secure(): void
    {
        $this->respond('POST', '/charges', 200, $this->charge(['status' => 'pending', 'paid' => false, 'authorize_uri' => 'https://api.omise.co/payments/p1/authorize']));

        $response = $this->make_provider()->handle_card_submission($this->submission());

        $this->assertSame(303, $response->get_status());
        $this->assertSame('https://api.omise.co/payments/p1/authorize', $response->get_url());
        $this->assertSame(static::CHARGE_ID, $this->order->payment_metadata['gateway']['charge_id']);
        $this->assertSame(static::ATTEMPT, $this->order->payment_metadata['gateway']['attempt']);
        $this->assertSame([[7, static::CHARGE_ID, 3600]], $this->scheduled_checks);
        $this->assertSame([], $this->state_calls());

        $fields = $this->http_calls[0]['data'];
        $this->assertSame(static::TOKEN, $fields['card']);
        $this->assertSame(static::WEBHOOK_URL . '?omise_return=result&order=uuid-1', $fields['return_uri']);
        $this->assertSame([static::WEBHOOK_URL], $fields['webhook_endpoints']);
        $this->assertSame(1, $this->json_requests);
    }

    public function test_card_submission_settles_an_immediate_success(): void
    {
        $this->respond('POST', '/charges', 200, $this->charge());

        $response = $this->make_provider()->handle_card_submission($this->submission());

        $this->assertSame(static::SUCCESS_URL, $response->get_url());
        $this->assertContains(['set_transaction_id', [7, static::CHARGE_ID]], $this->order_calls);
        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
        $this->assertSame(['transaction', 'commit'], array_values(array_unique($this->db_calls)));
    }

    public function test_card_submission_with_a_wrong_attempt_makes_no_call(): void
    {
        $response = $this->make_provider()->handle_card_submission($this->submission(['attempt' => 'ffffffffffffffffffffffffffffffff']));

        $this->assertSame(static::HOME_URL, $response->get_url());
        $this->assertSame([], $this->http_calls);
        $this->assertSame([], $this->state_calls());
    }

    public function test_card_submission_for_an_unknown_order_makes_no_call(): void
    {
        $response = $this->make_provider()->handle_card_submission($this->submission(['order' => 'other']));

        $this->assertSame(static::HOME_URL, $response->get_url());
        $this->assertSame([], $this->http_calls);
    }

    public function test_card_submission_for_another_provider_makes_no_call(): void
    {
        $this->order->payment_provider = 'stripe';

        $response = $this->make_provider()->handle_card_submission($this->submission());

        $this->assertSame(static::HOME_URL, $response->get_url());
        $this->assertSame([], $this->http_calls);
    }

    public function test_card_submission_with_a_bad_token_makes_no_call(): void
    {
        $response = $this->make_provider()->handle_card_submission($this->submission(['omise_token' => 'chrg_test_1']));

        $this->assertSame(static::FAILED_URL, $response->get_url());
        $this->assertSame([], $this->http_calls);
    }

    public function test_card_submission_fails_the_order_when_omise_refuses_the_charge(): void
    {
        $this->respond('POST', '/charges', 400, ['object' => 'error', 'code' => 'invalid_card', 'message' => 'card is invalid']);

        $response = $this->make_provider()->handle_card_submission($this->submission());

        $this->assertSame(static::FAILED_URL, $response->get_url());
        $this->assertSame(1, $this->count_order_calls('mark_payment_as_failed'));
    }

    public function test_card_submission_with_no_result_goes_to_the_success_page_and_keeps_the_order(): void
    {
        $this->respond('POST', '/charges', 0, new Exception('timeout'));

        $response = $this->make_provider()->handle_card_submission($this->submission());

        $this->assertSame(static::SUCCESS_URL, $response->get_url());
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_failed'));
        $this->assertSame([], $this->state_calls());
        $this->assert_logged('critical', 'kirki-omise-uuid-1-a1b2c3d4e5f6');
    }

    public function test_a_repeat_submission_reads_the_stored_charge_and_creates_no_second_charge(): void
    {
        $this->order->payment_metadata = ['gateway' => ['attempt' => static::ATTEMPT, 'charge_id' => static::CHARGE_ID]];
        $this->respond('GET', '/charges/' . static::CHARGE_ID, 200, $this->charge(['status' => 'pending', 'paid' => false]));

        $response = $this->make_provider()->handle_card_submission($this->submission());

        $this->assertSame(static::SUCCESS_URL, $response->get_url());
        $this->assertSame(['GET'], array_column($this->http_calls, 'method'));
    }

    // Return and webhook.

    public function test_return_settles_a_successful_charge(): void
    {
        $this->order->payment_metadata = ['gateway' => ['attempt' => static::ATTEMPT, 'charge_id' => static::CHARGE_ID]];
        $this->respond('GET', '/charges/' . static::CHARGE_ID, 200, $this->charge());

        $response = $this->make_provider()->handle_browser_return(['order' => static::UUID]);

        $this->assertSame(static::SUCCESS_URL, $response->get_url());
        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
        $this->assertSame([7], $this->locked_orders);
    }

    public function test_return_with_a_failed_charge_fails_the_order(): void
    {
        $this->order->payment_metadata = ['gateway' => ['attempt' => static::ATTEMPT, 'charge_id' => static::CHARGE_ID]];
        $this->respond('GET', '/charges/' . static::CHARGE_ID, 200, $this->charge(['status' => 'failed', 'paid' => false, 'failure_code' => 'failed_processing']));

        $response = $this->make_provider()->handle_browser_return(['order' => static::UUID]);

        $this->assertSame(static::FAILED_URL, $response->get_url());
        $this->assertSame(1, $this->count_order_calls('mark_payment_as_failed'));
    }

    public function test_return_with_an_expired_charge_fails_the_order(): void
    {
        $this->order->payment_metadata = ['gateway' => ['attempt' => static::ATTEMPT, 'charge_id' => static::CHARGE_ID]];
        $this->respond('GET', '/charges/' . static::CHARGE_ID, 200, $this->charge(['status' => 'expired', 'paid' => false]));

        $response = $this->make_provider()->handle_browser_return(['order' => static::UUID]);

        $this->assertSame(static::FAILED_URL, $response->get_url());
    }

    public function test_return_of_a_pending_charge_goes_to_the_success_page_and_schedules_a_check(): void
    {
        $this->order->payment_metadata = ['gateway' => ['attempt' => static::ATTEMPT, 'charge_id' => static::CHARGE_ID]];
        $this->respond('GET', '/charges/' . static::CHARGE_ID, 200, $this->charge(['status' => 'pending', 'paid' => false]));

        $response = $this->make_provider()->handle_browser_return(['order' => static::UUID]);

        $this->assertSame(static::SUCCESS_URL, $response->get_url());
        $this->assertSame([[7, static::CHARGE_ID, 3600]], $this->scheduled_checks);
        $this->assert_logged('critical', 'has no final result');
        $this->assertSame([], $this->state_calls());
    }

    public function test_return_without_a_stored_charge_or_an_order_makes_no_call(): void
    {
        $this->assertSame(static::HOME_URL, $this->make_provider()->handle_browser_return(['order' => static::UUID])->get_url());
        $this->assertSame(static::HOME_URL, $this->make_provider()->handle_browser_return(['order' => 'other'])->get_url());
        $this->assertSame(static::HOME_URL, $this->make_provider()->handle_browser_return([])->get_url());
        $this->assertSame([], $this->http_calls);
    }

    public function test_return_with_no_result_goes_to_the_success_page(): void
    {
        $this->order->payment_metadata = ['gateway' => ['attempt' => static::ATTEMPT, 'charge_id' => static::CHARGE_ID]];
        $this->respond('GET', '/charges/' . static::CHARGE_ID, 503, null);

        $response = $this->make_provider()->handle_browser_return(['order' => static::UUID]);

        $this->assertSame(static::SUCCESS_URL, $response->get_url());
        $this->assertCount(1, $this->scheduled_checks);
    }

    public function test_webhook_event_settles_a_successful_charge(): void
    {
        $this->respond('GET', '/charges/' . static::CHARGE_ID, 200, $this->charge());

        $this->assertTrue($this->make_provider()->handle_webhook_event($this->event('charge.complete')));
        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
    }

    public function test_webhook_event_does_not_trust_its_own_status(): void
    {
        $this->respond('GET', '/charges/' . static::CHARGE_ID, 200, $this->charge(['status' => 'pending', 'paid' => false]));

        $this->assertTrue($this->make_provider()->handle_webhook_event($this->event('charge.complete', ['status' => 'successful', 'paid' => true])));
        $this->assertSame([], $this->state_calls());
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_failed'));
    }

    public function test_webhook_event_for_a_charge_of_another_attempt_changes_nothing(): void
    {
        $this->respond('GET', '/charges/' . static::CHARGE_ID, 200, $this->charge(['metadata' => ['order_id' => '7', 'attempt' => 'ffffffffffffffffffffffffffffffff']]));

        $this->assertTrue($this->make_provider()->handle_webhook_event($this->event('charge.complete')));
        $this->assertSame([], $this->state_calls());
    }

    public function test_webhook_event_for_a_charge_without_an_order_is_acknowledged(): void
    {
        $this->respond('GET', '/charges/' . static::CHARGE_ID, 200, $this->charge(['metadata' => []]));

        $this->assertTrue($this->make_provider()->handle_webhook_event($this->event('charge.complete')));
        $this->assertSame([], $this->state_calls());
    }

    public function test_webhook_event_that_is_not_handled_is_acknowledged_without_a_call(): void
    {
        $this->assertTrue($this->make_provider()->handle_webhook_event(wp_json_encode(['key' => 'refund.create', 'data' => ['id' => 'rfnd_test_1']])));
        $this->assertTrue($this->make_provider()->handle_webhook_event('not json'));
        $this->assertTrue($this->make_provider()->handle_webhook_event($this->event('charge.complete', [], 'not_a_charge')));
        $this->assertSame([], $this->http_calls);
    }

    public function test_webhook_event_asks_for_a_retry_when_the_query_has_no_result(): void
    {
        $this->respond('GET', '/charges/' . static::CHARGE_ID, 500, null);

        $this->assertFalse($this->make_provider()->handle_webhook_event($this->event('charge.complete')));
    }

    public function test_webhook_event_acknowledges_a_charge_that_omise_does_not_know(): void
    {
        $this->respond('GET', '/charges/' . static::CHARGE_ID, 404, ['object' => 'error', 'code' => 'not_found', 'message' => 'not found']);

        $this->assertTrue($this->make_provider()->handle_webhook_event($this->event('charge.complete')));
    }

    // Settlement.

    public function test_settlement_merges_the_gateway_data(): void
    {
        $this->order->payment_metadata = ['gateway' => ['attempt' => static::ATTEMPT, 'charge_id' => static::CHARGE_ID, 'amount' => 2500]];
        $this->respond('GET', '/charges/' . static::CHARGE_ID, 200, $this->charge());

        $this->make_provider()->handle_browser_return(['order' => static::UUID]);

        $gateway = $this->order->payment_metadata['gateway'];
        $this->assertSame(static::ATTEMPT, $gateway['attempt']);
        $this->assertSame(static::CHARGE_ID, $gateway['charge_id']);
        $this->assertSame('USD', $gateway['currency']);
    }

    public function test_a_different_amount_holds_the_order_once(): void
    {
        $outcome = $this->settle($this->charge(['amount' => 2400]));

        $this->assertSame('held', $outcome);
        $this->assertSame(['mark_as_on_hold'], $this->state_calls());
        $this->assert_logged('critical', 'expected 2500 USD, received 2400 usd');
    }

    public function test_a_different_currency_holds_the_order(): void
    {
        $this->assertSame('held', $this->settle($this->charge(['currency' => 'thb'])));
        $this->assertSame(['mark_as_on_hold'], $this->state_calls());
    }

    public function test_an_order_that_is_on_hold_is_not_held_again(): void
    {
        $this->order->order_status = OrderStatus::ON_HOLD_UNPAID;

        $this->assertSame('held', $this->settle($this->charge(['amount' => 1])));
        $this->assertSame([], $this->state_calls());
    }

    public function test_a_repeat_confirmation_settles_once(): void
    {
        $this->settle($this->charge());
        $outcome = $this->settle($this->charge());

        $this->assertSame('already_paid', $outcome);
        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
        $this->assertSame([], $this->logs_of('critical'));
    }

    public function test_a_second_charge_on_a_settled_order_logs_a_double_payment(): void
    {
        $this->order->payment_status = PaymentStatus::PAID;
        $this->order->payment_transaction_id = 'chrg_test_other';

        $this->assertSame('already_paid', $this->settle($this->charge()));
        $this->assert_logged('critical', 'double payment');
    }

    public function test_a_refunded_order_is_not_paid_again(): void
    {
        $this->order->payment_status = PaymentStatus::REFUNDED;
        $this->order->payment_transaction_id = static::CHARGE_ID;

        $this->assertSame('already_paid', $this->settle($this->charge()));
        $this->assertSame([], $this->state_calls());
    }

    public function test_a_cancelled_order_is_not_paid_and_asks_for_a_refund(): void
    {
        $this->order->order_status = OrderStatus::UNPAID_CANCELLED;

        $this->assertSame('cancelled', $this->settle($this->charge()));
        $this->assertSame([], $this->state_calls());
        $this->assert_logged('critical', 'Refund it in the Omise dashboard');
    }

    public function test_a_charge_that_is_not_captured_is_not_paid(): void
    {
        $this->assertSame('unknown', $this->settle($this->charge(['paid' => false])));
        $this->assertSame([], $this->state_calls());
    }

    public function test_a_failure_does_not_fail_a_settled_order(): void
    {
        $this->order->payment_status = PaymentStatus::PAID;

        $this->assertSame('already_paid', $this->settle($this->charge(['status' => 'failed', 'paid' => false])));
        $this->assertSame(0, $this->count_order_calls('mark_payment_as_failed'));
    }

    // Check job.

    public function test_check_of_a_settled_order_makes_no_call(): void
    {
        $this->order->payment_status = PaymentStatus::PAID;
        $this->order->payment_metadata = ['gateway' => ['attempt' => static::ATTEMPT, 'charge_id' => static::CHARGE_ID]];

        $this->make_provider()->run_payment_check(7, static::CHARGE_ID);

        $this->assertSame([], $this->http_calls);
        $this->assertSame([], $this->scheduled_checks);
    }

    public function test_check_settles_a_late_success(): void
    {
        $this->order->payment_metadata = ['gateway' => ['attempt' => static::ATTEMPT, 'charge_id' => static::CHARGE_ID]];
        $this->respond('GET', '/charges/' . static::CHARGE_ID, 200, $this->charge());

        $this->make_provider()->run_payment_check(7, static::CHARGE_ID);

        $this->assertSame(1, $this->count_order_calls('mark_payment_as_paid'));
        $this->assertSame([], $this->scheduled_checks);
    }

    public function test_check_of_an_older_charge_stops(): void
    {
        $this->order->payment_metadata = ['gateway' => ['attempt' => static::ATTEMPT, 'charge_id' => 'chrg_test_new']];

        $this->make_provider()->run_payment_check(7, static::CHARGE_ID);

        $this->assertSame([], $this->http_calls);
        $this->assertSame([], $this->scheduled_checks);
    }

    public function test_check_of_a_pending_charge_logs_a_warning_and_schedules_nothing_more(): void
    {
        $this->order->payment_metadata = ['gateway' => ['attempt' => static::ATTEMPT, 'charge_id' => static::CHARGE_ID]];
        $this->respond('GET', '/charges/' . static::CHARGE_ID, 200, $this->charge(['status' => 'pending', 'paid' => false]));

        $this->make_provider()->run_payment_check(7, static::CHARGE_ID);

        $this->assertSame([], $this->scheduled_checks);
        $this->assertSame([], $this->state_calls());
        $this->assert_logged('warning', 'has no final result');
    }

    public function test_check_that_gets_no_result_logs_a_warning_and_schedules_nothing_more(): void
    {
        $this->order->payment_metadata = ['gateway' => ['attempt' => static::ATTEMPT, 'charge_id' => static::CHARGE_ID]];
        $this->respond('GET', '/charges/' . static::CHARGE_ID, 500, null);

        $this->make_provider()->run_payment_check(7, static::CHARGE_ID);

        $this->assertSame([], $this->scheduled_checks);
        $this->assert_logged('warning', 'has no final result');
    }

    public function test_the_check_is_scheduled_once_with_a_delay_of_one_hour(): void
    {
        $this->respond('POST', '/charges', 200, $this->charge(['status' => 'pending', 'paid' => false, 'authorize_uri' => 'https://api.omise.co/payments/p1/authorize']));

        $this->make_provider()->handle_card_submission($this->submission());

        $this->assertSame([[7, static::CHARGE_ID, 3600]], $this->scheduled_checks);
    }

    public function test_a_queue_error_does_not_stop_the_payment(): void
    {
        $this->dispatch_fails = true;
        $this->respond('POST', '/charges', 200, $this->charge(['status' => 'pending', 'paid' => false, 'authorize_uri' => 'https://api.omise.co/payments/p1/authorize']));

        $response = $this->make_provider()->handle_card_submission($this->submission());

        $this->assertSame('https://api.omise.co/payments/p1/authorize', $response->get_url());
        $this->assert_logged('error', 'could not schedule a check');
    }

    // Refunds.

    public function test_refund_sends_the_amount_and_keeps_the_row_pending(): void
    {
        $this->prepare_paid_order();
        $refund = $this->make_refund(1000);
        $this->respond('POST', '/charges/' . static::CHARGE_ID . '/refunds', 200, ['object' => 'refund', 'id' => 'rfnd_test_1', 'status' => 'closed']);

        $this->assertTrue($this->make_provider()->refund($this->order, $refund));

        $this->assertSame(1000, $this->http_calls[0]['data']['amount']);
        $this->assertSame(['refund_row_id' => '1'], $this->http_calls[0]['data']['metadata']);
        $this->assertSame([['refund_id' => 'rfnd_test_1']], $this->row_updates);
        $this->assertSame([], $this->refund_updates);
        $this->assertSame([[7, 1, 0, 3600]], $this->scheduled_refund_checks);
    }

    public function test_refund_without_a_transaction_id_throws_before_any_call(): void
    {
        $this->expectException(Exception::class);

        try {
            $this->make_provider()->refund($this->order, $this->make_refund(1000));
        } finally {
            $this->assertSame([], $this->http_calls);
        }
    }

    public function test_rejected_refund_throws_with_the_omise_message(): void
    {
        $this->prepare_paid_order();
        $this->respond('POST', '/charges/' . static::CHARGE_ID . '/refunds', 400, ['object' => 'error', 'code' => 'invalid_refund', 'message' => 'amount is too large']);

        try {
            $this->make_provider()->refund($this->order, $this->make_refund(1000));
            $this->fail('A rejected refund must throw.');
        } catch (Exception $e) {
            $this->assertStringContainsString('amount is too large', $e->getMessage());
        }

        $this->assertSame([], $this->row_updates);
        $this->assertSame([], $this->scheduled_refund_checks);
    }

    public function test_refund_with_no_result_finds_the_refund_by_its_row_id(): void
    {
        $this->prepare_paid_order();
        $this->respond('POST', '/charges/' . static::CHARGE_ID . '/refunds', 500, null);
        $this->respond('GET', '/charges/' . static::CHARGE_ID . '/refunds', 200, ['object' => 'list', 'data' => [
            ['id' => 'rfnd_test_9', 'metadata' => ['refund_row_id' => '5']],
            ['id' => 'rfnd_test_2', 'metadata' => ['refund_row_id' => '1']],
        ]]);

        $this->assertTrue($this->make_provider()->refund($this->order, $this->make_refund(1000)));
        $this->assertSame([['refund_id' => 'rfnd_test_2']], $this->row_updates);
    }

    public function test_refund_with_no_result_and_no_match_throws(): void
    {
        $this->prepare_paid_order();
        $this->respond('POST', '/charges/' . static::CHARGE_ID . '/refunds', 500, null);
        $this->respond('GET', '/charges/' . static::CHARGE_ID . '/refunds', 200, ['object' => 'list', 'data' => []]);

        try {
            $this->make_provider()->refund($this->order, $this->make_refund(1000));
            $this->fail('An unknown refund must throw.');
        } catch (Exception $e) {
            $this->assertStringContainsString('Check the Omise dashboard before you try again', $e->getMessage());
        }

        $this->assertSame([], $this->row_updates);
    }

    public function test_refund_check_completes_a_closed_refund_once(): void
    {
        $this->prepare_paid_order();
        $this->seed_pending_refund();
        $this->respond('GET', '/charges/' . static::CHARGE_ID . '/refunds/rfnd_test_1', 200, ['id' => 'rfnd_test_1', 'status' => 'closed']);

        $this->make_provider()->run_refund_check(7, 1, 0);

        $this->assertCount(1, $this->refund_updates);
        $this->assertSame(RefundStatus::COMPLETED, $this->refund_updates[0]->status);
        $this->assertSame([], $this->scheduled_refund_checks);
    }

    public function test_refund_check_keeps_another_status_pending_and_schedules_again(): void
    {
        $this->prepare_paid_order();
        $this->seed_pending_refund();
        $this->respond('GET', '/charges/' . static::CHARGE_ID . '/refunds/rfnd_test_1', 200, ['id' => 'rfnd_test_1', 'status' => 'pending']);

        $this->make_provider()->run_refund_check(7, 1, 0);

        $this->assertSame([], $this->refund_updates);
        $this->assertSame([[7, 1, 1, 21600]], $this->scheduled_refund_checks);
    }

    public function test_refund_check_skips_a_row_that_is_not_pending(): void
    {
        $this->prepare_paid_order();
        $this->seed_pending_refund(RefundStatus::COMPLETED);

        $this->make_provider()->run_refund_check(7, 1, 0);

        $this->assertSame([], $this->http_calls);
        $this->assertSame([], $this->refund_updates);
    }

    public function test_refund_check_skips_a_missing_row(): void
    {
        $this->prepare_paid_order();

        $this->make_provider()->run_refund_check(7, 1, 0);

        $this->assertSame([], $this->http_calls);
    }

    public function test_last_refund_check_ends_with_a_warning(): void
    {
        $this->prepare_paid_order();
        $this->seed_pending_refund();
        $this->respond('GET', '/charges/' . static::CHARGE_ID . '/refunds/rfnd_test_1', 200, ['status' => 'pending']);

        $this->make_provider()->run_refund_check(7, 1, 4);

        $this->assertSame([], $this->scheduled_refund_checks);
        $this->assert_logged('warning', 'is not closed');
    }

    // Fakes and helpers.

    public function record_http_call(string $method, string $url, array $headers, $timeout, array $data): void
    {
        $this->http_calls[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'timeout' => $timeout, 'data' => $data];
    }

    public function respond_to(string $method, string $url)
    {
        foreach ($this->responses as $key => $queue) {
            [$key_method, $path] = explode(' ', $key, 2);

            if ($key_method === $method && substr($url, -strlen($path)) === $path) {
                [$status, $body] = count($queue) > 1 ? array_shift($this->responses[$key]) : $queue[0];

                if ($body instanceof \Throwable) {
                    throw $body;
                }

                return $this->make_response($status, $body);
            }
        }

        throw new Exception('No fake response for ' . $method . ' ' . $url);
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

        if ($method === 'find_by_uuid') {
            return $arguments[0] === $this->order->uuid ? $this->order : null;
        }

        $this->order_calls[] = [$method, $arguments];

        if ($method === 'mark_payment_as_paid') {
            $this->order->payment_status = PaymentStatus::PAID;
        }

        if ($method === 'set_transaction_id') {
            $this->order->payment_transaction_id = $arguments[1];
        }

        if ($method === 'mark_payment_as_failed') {
            $this->order->payment_status = PaymentStatus::FAILED;
        }

        if ($method === 'set_payment_metadata') {
            $this->order->payment_metadata = ['gateway' => json_decode($arguments[1], true)];
        }

        if ($method === 'update_refund') {
            $this->refund_updates[] = $arguments[0];
        }

        return true;
    }

    protected function bind_fakes(): void
    {
        $test = $this;

        $http = new class($test) {
            protected $test;
            protected $headers = [];
            protected $timeout = null;

            public function __construct($test)
            {
                $this->test = $test;
            }

            public function with_headers(array $headers)
            {
                $this->headers = array_merge($this->headers, $headers);

                return $this;
            }

            public function accept_json()
            {
                return $this;
            }

            public function as_json()
            {
                $this->test->json_requests++;

                return $this;
            }

            public function with_options(array $options)
            {
                return $this;
            }

            public function timeout($seconds)
            {
                $this->timeout = $seconds;

                return $this;
            }

            public function get(string $url, $query = null)
            {
                $this->test->record_http_call('GET', $url, $this->headers, $this->timeout, []);

                return $this->test->respond_to('GET', $url);
            }

            public function post(string $url, $data = [])
            {
                $this->test->record_http_call('POST', $url, $this->headers, $this->timeout, $data);

                return $this->test->respond_to('POST', $url);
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
                return $this->test->cache_store[$key] ?? $default;
            }

            public function put($key, $value, $ttl = null)
            {
                $this->test->cache_store[$key] = $value;

                return true;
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
        $container->bind('client-request', fn() => new $http($test));
        $container->bind('cache', fn() => $cache);
        $container->bind('log', fn() => $log);
        $container->bind('db', fn() => $db);
        $container->bind(OrderManager::class, fn() => $orders);
        $container->bind('money', fn() => new MoneyManager());

        $option = new class($test) {
            protected $test;

            public function __construct($test)
            {
                $this->test = $test;
            }

            public function get($key, $default = null)
            {
                return $this->test->options[$key] ?? $default;
            }

            public function set($key, $value)
            {
                $this->test->options[$key] = $value;

                return true;
            }
        };

        $container->bind('option', fn() => $option);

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
                return is_array($this->body) ? $this->body : null;
            }
        };
    }

    protected function respond(string $method, string $path, int $status, $body): void
    {
        $this->responses[$method . ' ' . $path][] = [$status, $body];
    }

    protected function charge(array $overrides = []): array
    {
        return array_merge([
            'object' => 'charge',
            'id' => static::CHARGE_ID,
            'status' => 'successful',
            'paid' => true,
            'amount' => 2500,
            'currency' => 'usd',
            'failure_code' => null,
            'metadata' => ['order_id' => '7', 'attempt' => static::ATTEMPT],
        ], $overrides);
    }

    protected function event(string $key, array $charge = [], string $id = self::CHARGE_ID): string
    {
        return (string) wp_json_encode(['object' => 'event', 'key' => $key, 'data' => array_merge(['object' => 'charge', 'id' => $id], $charge)]);
    }

    protected function submission(array $overrides = []): array
    {
        return array_merge(['order' => static::UUID, 'attempt' => static::ATTEMPT, 'omise_token' => static::TOKEN], $overrides);
    }

    protected function settle(array $charge): string
    {
        return $this->call($this->make_provider(), 'confirm', [$this->order, $charge]);
    }

    protected function settings(): array
    {
        return ['public_key' => 'pkey_test_1', 'secret_key' => static::SECRET];
    }

    protected function make_provider(?array $settings = null, bool $enabled = true): Omise
    {
        $provider = new class($this) extends Omise {
            protected $test;

            public function __construct($test)
            {
                $this->test = $test;
                $this->id = 'omise';
                $this->title = 'Omise';
                $this->init_admin_fields();
            }

            use OmiseProviderFakes;

            protected function applepay(): OmiseApplePay
            {
                return new class($this->test) extends OmiseApplePay {
                    protected $test;

                    public function __construct($test)
                    {
                        $this->test = $test;
                    }

                    protected function temp_directory(): string
                    {
                        return sys_get_temp_dir();
                    }

                    protected function delete_file(string $path): void
                    {
                        $this->test->applepay_files[$path] = substr(sprintf('%o', fileperms($path)), -4);
                        unlink($path);
                    }

                    protected function add_certificate_hook(callable $hook): void
                    {
                        $this->test->applepay_hooks++;
                    }

                    protected function remove_certificate_hook(callable $hook): void
                    {
                        $this->test->applepay_hooks--;
                    }
                };
            }
        };

        return $this->with_state($provider, $settings ?? $this->settings(), $enabled);
    }

    protected function make_method_provider(string $switch, ?array $settings = null): OmiseMethodProvider
    {
        $provider = new class($this, $switch) extends OmiseMethodProvider {
            use OmiseProviderFakes;

            protected $test;

            public function __construct($test, string $switch)
            {
                $this->test = $test;
                $this->configure($switch);
            }
        };

        $this->order->payment_provider = $provider->id();
        $this->order->currency_code = $provider->supported_currencies()[0];

        return $this->with_state($provider, $settings ?? $this->settings() + ['is_enabled' => true, $switch => true], true);
    }

    protected function with_state(Omise $provider, array $settings, bool $enabled): Omise
    {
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

        foreach (['settings' => $settings, 'is_enabled' => $enabled, 'order_service' => $order_service] as $name => $value) {
            $property = new \ReflectionProperty($base, $name);
            $property->setAccessible(true);
            $property->setValue($provider, $value);
        }

        return $provider;
    }

    protected function make_order(): Order
    {
        $order = new Order();

        $order->id = 7;
        $order->uuid = static::UUID;
        $order->order_number = '1007';
        $order->payment_provider = 'omise';
        $order->payment_status = PaymentStatus::UNPAID;
        $order->order_status = OrderStatus::PENDING;
        $order->currency_code = 'USD';
        $order->invoiced_total = 2500;
        $order->payment_metadata = ['gateway' => ['attempt' => static::ATTEMPT]];

        return $order;
    }

    protected function make_refund(int $minor, int $id = 1): Refund
    {
        $refund = new class($this) extends Refund {
            protected $omise_test;

            public function __construct($test = null)
            {
                parent::__construct();

                $this->omise_test = $test;
            }

            public function update(array $attributes = [], array $options = [])
            {
                $this->omise_test->row_updates[] = $attributes;

                return true;
            }
        };

        $refund->id = $id;
        $refund->invoiced_amount = $minor;

        return $refund;
    }

    protected function seed_pending_refund(string $status = RefundStatus::PENDING): void
    {
        $refund = $this->make_refund(1000);
        $refund->status = $status;
        $refund->refund_id = 'rfnd_test_1';
        $refund->order_id = 7;
        $this->recorded_refunds = [$refund];
    }

    protected function prepare_paid_order(): void
    {
        $this->order->payment_status = PaymentStatus::PAID;
        $this->order->payment_transaction_id = static::CHARGE_ID;
    }

    protected function checkout_config(string $markup): array
    {
        $this->assertSame(1, preg_match('/var config = (.+?); var submitted = false;/s', $markup, $matches));

        $config = json_decode($matches[1], true);
        $this->assertIsArray($config);

        return $config;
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
