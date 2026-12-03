<?php

namespace Kirki\Ecommerce\Tests\Unit\Payment;

use Exception;
use Kirki\Ecommerce\App\Constants\Order\OrderStatus;
use Kirki\Ecommerce\App\Constants\Order\PaymentStatus;
use Kirki\Ecommerce\App\Constants\Order\RefundStatus;
use Kirki\Ecommerce\App\Managers\MoneyManager;
use Kirki\Ecommerce\App\Managers\OrderManager;
use Kirki\Ecommerce\App\Models\Order;
use Kirki\Ecommerce\App\Models\Refund;
use Kirki\Ecommerce\Framework\Container;
use Kirki\Ecommerce\Framework\Route;
use Kirki\Ecommerce\Payments\Afterpay;
use Kirki\Ecommerce\Tests\Unit\TestCase;

foreach (['AfterpayConstant', 'AfterpayRejectedException', 'AfterpayUnknownResultException', 'AfterpayClient', 'AfterpayTransactionBuilder', 'AfterpayPaymentCheckJob', 'AfterpayRefundCheckJob', 'Afterpay'] as $afterpay_class) {
    require_once dirname(__DIR__, 3) . '/payments/kirki-ecommerce-afterpay/src/' . $afterpay_class . '.php';
}

/**
 * Fakes and helpers shared by the Afterpay unit tests.
 */
abstract class AfterpayTestCase extends TestCase
{
    const WEBHOOK_URL = 'https://shop.test/wp-json/kirki/payment/webhook/afterpay';
    const UUID = 'uuid-1';
    const TOKEN = '002.abcdefghijklmnopqrstuvwxyz0123456789';
    const AFTERPAY_ORDER_ID = '100101382341';
    const SUCCESS_URL = 'https://shop.test/checkout?order=success&uuid=uuid-1';
    const FAILED_URL = 'https://shop.test/checkout?order=failed&uuid=uuid-1';
    const HOME_URL = 'https://shop.test';
    const SANDBOX_HOST = 'https://global-api-sandbox.afterpay.com';
    const SECRET = 'sec<a>ret-KEY';
    const NOW = 1764763200;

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

    /** @var array<string, mixed> */
    public $cache = [];

    /** @var array<int, array{0: string, 1: mixed, 2: mixed}> */
    public $cache_puts = [];

    /** @var string */
    public $webhook_url = self::WEBHOOK_URL;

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
    public $key_window = '2026120310';

    /** @var int */
    public $now = self::NOW;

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
        $_POST = [];
        $_GET = [];

        parent::tearDown();
    }

    public function record_http_call(string $method, string $url, array $headers, $timeout, string $body): void
    {
        $this->http_calls[] = [
            'method' => $method,
            'url' => $url,
            'headers' => $headers,
            'timeout' => $timeout,
            'raw_body' => $body,
            'body' => $body === '' ? null : json_decode($body, true),
        ];
    }

    public function respond_to(string $url)
    {
        foreach ($this->responses as $path => $queue) {
            if (substr($url, -strlen($path)) === $path) {
                $response = count($queue) > 1 ? array_shift($this->responses[$path]) : $queue[0];

                if ($response[0] === 0) {
                    throw new Exception('cURL error 28: Operation timed out');
                }

                return $this->make_response($response[0], $response[1]);
            }
        }

        throw new Exception('No fake response for ' . $url);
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

    protected function bind_fakes(): void
    {
        $this->bind_money_dependencies('AUD');

        $test = $this;

        $http = new class($test) {
            protected $test;
            protected $headers = [];
            protected $timeout = null;
            protected $body = '';
            protected $content_type = null;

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
                $this->content_type = $type;

                return $this;
            }

            public function get(string $url, $query = null)
            {
                $this->test->record_http_call('GET', $url, $this->headers, $this->timeout, '');

                return $this->test->respond_to($url);
            }

            public function post(string $url, $data = [])
            {
                $this->test->record_http_call('POST', $url, array_merge($this->headers, ['content-type' => $this->content_type]), $this->timeout, (string) $this->body);

                return $this->test->respond_to($url);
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

        $cache = new class($test) {
            protected $test;

            public function __construct($test)
            {
                $this->test = $test;
            }

            public function get($key, $default = null)
            {
                return array_key_exists($key, $this->test->cache) ? $this->test->cache[$key] : $default;
            }

            public function put($key, $value, $ttl = null)
            {
                $this->test->cache[$key] = $value;
                $this->test->cache_puts[] = [$key, $value, $ttl];

                return true;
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

    /**
     * Queue a fake response for a path. Status 0 throws a connection error.
     */
    protected function respond(string $path, int $status, $body): void
    {
        $this->responses[$path][] = [$status, $body];
    }

    protected function error(string $code, int $status, string $message = 'Afterpay says no'): array
    {
        return ['errorCode' => $code, 'errorId' => 'e-1', 'message' => $message, 'httpStatusCode' => $status];
    }

    protected function payment(array $overrides = []): array
    {
        return array_replace_recursive([
            'id' => static::AFTERPAY_ORDER_ID,
            'token' => static::TOKEN,
            'status' => 'APPROVED',
            'paymentState' => 'CAPTURED',
            'created' => '2026-12-03T10:00:00.000Z',
            'merchantReference' => static::UUID,
            'originalAmount' => ['amount' => '250.00', 'currency' => 'AUD'],
            'openToCaptureAmount' => ['amount' => '0.00', 'currency' => 'AUD'],
            'refunds' => [],
            'orderDetails' => ['consumer' => ['email' => 'ada@example.com', 'givenNames' => 'Ada']],
        ], $overrides);
    }

    protected function configuration(string $currency = 'AUD', ?string $minimum = '1.00', string $maximum = '2000.00'): array
    {
        $configuration = ['maximumAmount' => ['amount' => $maximum, 'currency' => $currency]];

        if ($minimum !== null) {
            $configuration['minimumAmount'] = ['amount' => $minimum, 'currency' => $currency];
        }

        return $configuration;
    }

    protected function settings(): array
    {
        return [
            'region' => 'AU',
            'merchant_id' => '600032000',
            'secret_key' => static::SECRET,
            'sandbox' => true,
        ];
    }

    protected function make_provider(?array $settings = null, bool $enabled = true): Afterpay
    {
        $provider = new class($this) extends Afterpay {
            protected $test;

            public function __construct($test)
            {
                $this->test = $test;
                $this->id = 'afterpay';
                $this->title = 'Afterpay';
                $this->init_admin_fields();
            }

            public function webhook_url()
            {
                return $this->test->webhook_url;
            }

            public function brand_name(): string
            {
                return $this->brand();
            }

            public function title_name(): string
            {
                return $this->display_title();
            }

            public function brand_icon_for(string $url): string
            {
                return $this->brand_icon($url);
            }

            protected function dispatch_payment_check(int $order_id, string $token, int $check, int $delay): void
            {
                if ($this->test->dispatch_fails) {
                    throw new Exception('queue table is missing');
                }

                $this->test->scheduled_checks[] = [$order_id, $token, $check, $delay];
            }

            protected function dispatch_refund_check(int $order_id, int $refund_id, int $check, int $delay): void
            {
                $this->test->scheduled_refund_checks[] = [$order_id, $refund_id, $check, $delay];
            }

            protected function refund_key_window(): string
            {
                return $this->test->key_window;
            }

            protected function core_version(): string
            {
                return '1.0.3';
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
            protected $afterpay_test;

            public function __construct($test = null)
            {
                parent::__construct();

                $this->afterpay_test = $test;
            }

            public function refunds()
            {
                return new class($this->afterpay_test) {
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
        $order->payment_provider = 'afterpay';
        $order->payment_status = PaymentStatus::UNPAID;
        $order->order_status = OrderStatus::PENDING;
        $order->currency_code = 'AUD';
        $order->invoiced_total = 25000;
        $order->invoiced_shipping_total = 1000;
        $order->billing_email = 'ada@example.com';
        $order->billing_first_name = 'Ada';
        $order->billing_last_name = 'Lovelace';
        $order->billing_phone = '+61400000000';
        $order->billing_address_line1 = '1 George St';
        $order->billing_city = 'Sydney';
        $order->billing_state = 'NSW';
        $order->billing_postal_code = '2000';
        $order->billing_country = 'au';
        $order->payment_metadata = ['gateway' => ['token' => static::TOKEN, 'amount' => '250.00', 'currency' => 'AUD', 'started' => static::NOW - 60]];

        return $order;
    }

    protected function make_refund(int $minor, int $id = 1): Refund
    {
        $refund = new class($this) extends Refund {
            protected $afterpay_test;

            public function __construct($test = null)
            {
                parent::__construct();

                $this->afterpay_test = $test;
            }

            public function update(array $attributes = [], array $options = [])
            {
                $this->afterpay_test->refund_updates[] = $attributes;

                return true;
            }
        };

        $refund->id = $id;
        $refund->invoiced_amount = $minor;
        $refund->reason = 'Damaged item';

        return $refund;
    }

    protected function seed_pending_refund(string $status = RefundStatus::PENDING, ?string $reference = 'R1'): void
    {
        $refund = $this->make_refund(1000);
        $refund->status = $status;
        $refund->refund_id = $reference;
        $refund->order_id = 7;
        $this->recorded_refunds = [$refund];
    }

    protected function prepare_paid_order(): void
    {
        $this->order->payment_status = PaymentStatus::PAID;
        $this->order->payment_transaction_id = static::AFTERPAY_ORDER_ID;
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

    protected function assert_no_secret_anywhere(): void
    {
        $basic = base64_encode('600032000:' . static::SECRET);

        foreach ($this->logs as $log) {
            $this->assertStringNotContainsString(static::SECRET, $log[1]);
            $this->assertStringNotContainsString($basic, $log[1]);
            $this->assertStringNotContainsString('https://', $log[1]);
        }

        $this->assertStringNotContainsString(static::SECRET, (string) wp_json_encode($this->order->payment_metadata));
    }
}
