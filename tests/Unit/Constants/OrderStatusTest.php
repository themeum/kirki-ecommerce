<?php

namespace Kirki\Ecommerce\Tests\Unit\Constants;

use Kirki\Ecommerce\App\Constants\Order\OrderStatus;
use Kirki\Ecommerce\App\Constants\Order\PaymentStatus;
use Kirki\Ecommerce\Tests\Unit\TestCase;

/** Spec: order-refunds. */
class OrderStatusTest extends TestCase
{
    /** @return array<string, array<string, mixed>> */
    protected function matrix(): array
    {
        return json_decode(file_get_contents(dirname(__DIR__, 3) . '/resources/data/order-state-matrix.json'), true);
    }

    public function test_each_status_has_a_label(): void
    {
        foreach (OrderStatus::get_constant_values() as $status) {
            $this->assertArrayHasKey($status, OrderStatus::get_list());
        }

        foreach (PaymentStatus::get_constant_values() as $status) {
            $this->assertArrayHasKey($status, PaymentStatus::get_list());
        }
    }

    public function test_the_matrix_has_unique_pairs_and_known_targets(): void
    {
        $matrix = $this->matrix();
        $pairs = array_map(fn($state) => $state['fulfillment_status'] . '|' . $state['payment_status'], $matrix);

        $this->assertCount(30, $matrix);
        $this->assertSame($pairs, array_unique($pairs));

        foreach ($matrix as $status => $state) {
            $this->assertContains($status, OrderStatus::get_constant_values());
            $this->assertSame([], array_diff($state['transitions'], array_keys($matrix)));
        }
    }

    public function test_a_partially_refunded_order_has_the_actions_of_a_paid_order_and_a_refunded_order_has_none(): void
    {
        $matrix = $this->matrix();
        $find = function (string $fulfillment, string $payment) use ($matrix): array {
            return array_values(array_filter($matrix, fn($state) => $state['fulfillment_status'] === $fulfillment && $state['payment_status'] === $payment))[0];
        };

        foreach (array_filter($matrix, fn($state) => $state['payment_status'] === PaymentStatus::PAID) as $paid) {
            $partial = $find($paid['fulfillment_status'], PaymentStatus::PARTIALLY_REFUNDED);
            $refunded = $find($paid['fulfillment_status'], PaymentStatus::REFUNDED);

            foreach (['fulfillment_actions', 'payment_actions', 'order_actions'] as $group) {
                $this->assertSame($paid[$group], $partial[$group]);
            }

            $this->assertSame(array_keys($paid['transitions']), array_keys($partial['transitions']));

            foreach ($paid['transitions'] as $action => $target) {
                $this->assertSame($matrix[$target]['fulfillment_status'], $matrix[$partial['transitions'][$action]]['fulfillment_status']);
                $this->assertSame(PaymentStatus::PARTIALLY_REFUNDED, $matrix[$partial['transitions'][$action]]['payment_status']);
            }

            $this->assertSame([[], [], ['archive-order'], []], [$refunded['fulfillment_actions'], $refunded['payment_actions'], $refunded['order_actions'], $refunded['transitions']]);
        }
    }
}
