<?php

namespace Kirki\Ecommerce\Tests\Unit\Payment;

use Kirki\Ecommerce\App\Models\Order;
use Kirki\Ecommerce\App\Models\Refund;
use Kirki\Ecommerce\App\Payment\PaymentProvider;
use Kirki\Ecommerce\Framework\Exceptions\ValidationException;
use Kirki\Ecommerce\Tests\Unit\TestCase;

class PaymentProviderRefundSupportTest extends TestCase
{
    /**
     * Make a provider without its own refund() method.
     *
     * @return PaymentProvider
     */
    protected function provider_without_refund(): PaymentProvider
    {
        return new class extends PaymentProvider {
            public function __construct()
            {
                $this->title = 'Test Pay';
            }
        };
    }

    public function test_a_provider_with_its_own_refund_method_supports_refunds(): void
    {
        $provider = new class extends PaymentProvider {
            public function __construct() {}

            public function refund(Order $order, Refund $refund)
            {
                return true;
            }
        };

        $this->assertTrue($provider->supports_refund());
    }

    public function test_a_provider_without_a_refund_method_does_not_support_refunds(): void
    {
        $this->assertFalse($this->provider_without_refund()->supports_refund());
    }

    public function test_the_base_provider_refuses_to_cancel_a_refund(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Test Pay cannot cancel a refund that it already received.');

        $this->provider_without_refund()->cancel_refund(new Order(), new Refund());
    }
}
