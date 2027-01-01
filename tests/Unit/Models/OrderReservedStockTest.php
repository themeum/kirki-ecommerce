<?php

namespace Kirki\Ecommerce\Tests\Unit\Models;

use Kirki\Ecommerce\App\Constants\Order\FulfillmentStatus;
use Kirki\Ecommerce\App\Constants\Order\PaymentStatus;
use Kirki\Ecommerce\App\Models\Order;
use Kirki\Ecommerce\Tests\Unit\TestCase;

class OrderReservedStockTest extends TestCase
{
    /**
     * @dataProvider order_states
     *
     * @param array<string, mixed> $attributes Order attributes.
     * @param bool                 $expected   Whether the order reserves stock.
     */
    public function test_has_reserved_stock(array $attributes, bool $expected): void
    {
        $this->assertSame($expected, (new Order($attributes))->has_reserved_stock());
    }

    /** @return array<string, array{0: array<string, mixed>, 1: bool}> */
    public static function order_states(): array
    {
        $state = static function (string $fulfillment, string $payment, array $extra = []): array {
            return ['fulfillment_status' => $fulfillment, 'payment_status' => $payment] + $extra;
        };

        return [
            'unfulfilled and unpaid' => [$state(FulfillmentStatus::UNFULFILLED, PaymentStatus::UNPAID), true],
            'unfulfilled and paid' => [$state(FulfillmentStatus::UNFULFILLED, PaymentStatus::PAID), true],
            'shipped and paid' => [$state(FulfillmentStatus::SHIPPED, PaymentStatus::PAID), true],
            'delivered and unpaid' => [$state(FulfillmentStatus::DELIVERED, PaymentStatus::UNPAID), true],
            'delivered and paid' => [$state(FulfillmentStatus::DELIVERED, PaymentStatus::PAID), false],
            'shipped and partially refunded' => [$state(FulfillmentStatus::SHIPPED, PaymentStatus::PARTIALLY_REFUNDED), true],
            'delivered and partially refunded' => [$state(FulfillmentStatus::DELIVERED, PaymentStatus::PARTIALLY_REFUNDED), false],
            'cancelled' => [$state(FulfillmentStatus::CANCELLED, PaymentStatus::PAID), false],
            'returned' => [$state(FulfillmentStatus::RETURNED, PaymentStatus::PAID), false],
            'unfulfilled and refunded' => [$state(FulfillmentStatus::UNFULFILLED, PaymentStatus::REFUNDED), false],
            'imported payment' => [$state(FulfillmentStatus::UNFULFILLED, PaymentStatus::PAID, ['payment_metadata' => ['source' => 'woocommerce']]), false],
            'imported shipping' => [$state(FulfillmentStatus::UNFULFILLED, PaymentStatus::PAID, ['shipping_metadata' => ['source' => 'woocommerce']]), false],
        ];
    }
}
