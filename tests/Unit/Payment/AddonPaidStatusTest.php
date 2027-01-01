<?php

namespace Kirki\Ecommerce\Tests\Unit\Payment;

use Kirki\Ecommerce\App\Constants\Order\PaymentStatus;
use Kirki\Ecommerce\App\Models\Order;
use Kirki\Ecommerce\Tests\Unit\TestCase;
use ReflectionClass;

/** A gateway add-on must treat a partially refunded order as paid. Spec: payment-processing-integrity. */
class AddonPaidStatusTest extends TestCase
{
    public function addons(): array
    {
        $addons = [];

        foreach (glob(dirname(__DIR__, 3) . '/payments/kirki-ecommerce-*', GLOB_ONLYDIR) as $path) {
            $addons[basename($path)] = [$path];
        }

        return $addons;
    }

    /**
     * @dataProvider addons
     */
    public function test_an_addon_does_not_compare_only_with_paid(string $path): void
    {
        $source = implode('', array_map('file_get_contents', glob($path . '/src/*.php')));

        $this->assertDoesNotMatchRegularExpression('/order->payment_status\s*[!=]==\s*PaymentStatus::PAID|PaymentStatus::PAID\s*[!=]==\s*\$order/', $source);
        $this->assertStringNotContainsString("'partially_refunded'", $source);
        $this->assertStringContainsString('PaymentStatus::get_paid_statuses()', $source);

        // An older core does not have the method.
        $header = file_get_contents($path . '/' . basename($path) . '.php');
        $this->assertSame(1, preg_match('/^ \* Requires Kirki eCommerce: +(\S+)$/m', $header, $matches));
        $this->assertTrue(version_compare($matches[1], '1.1.1', '>='));
    }

    /**
     * @dataProvider addons
     */
    public function test_a_partially_refunded_order_is_settled(string $path): void
    {
        foreach (glob($path . '/src/*.php') as $file) {
            if (strpos(file_get_contents($file), 'function is_settled(') === false) {
                continue;
            }

            $provider = (new ReflectionClass('Kirki\\Ecommerce\\Payments\\' . basename($file, '.php')))->newInstanceWithoutConstructor();
            $method = new \ReflectionMethod($provider, 'is_settled');
            $method->setAccessible(true);

            $this->assertTrue($method->invoke($provider, new Order(['payment_status' => PaymentStatus::PARTIALLY_REFUNDED])));
            $this->assertFalse($method->invoke($provider, new Order(['payment_status' => PaymentStatus::UNPAID])));
        }

        $this->addToAssertionCount(1);
    }
}
