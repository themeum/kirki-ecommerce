<?php

namespace Kirki\Ecommerce\App\Resources\Order;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Facades\Money;
use Kirki\Ecommerce\App\Services\RefundService;
use Kirki\Ecommerce\Framework\Resource;
use Kirki\Ecommerce\Framework\Supports\MediaAttachment;

use function Kirki\Ecommerce\Framework\app;

/**
 * API resource for what can still be refunded on an order (admin). All amounts are in the order currency.
 *
 * @since 1.1.1
 */
class RefundableResource extends Resource
{
    /**
     * Convert the refundable data of the order to an array.
     *
     * `refunded_quantity` counts the units in pending and completed refunds.
     *
     * @since 1.1.1
     *
     * @return array<string, mixed>
     */
    public function to_array()
    {
        $order = $this->resource;
        $refund_service = app(RefundService::class);

        return [
            'order_id' => $order->id,
            'currency_code' => $order->currency_code,
            'is_refundable' => $refund_service->is_refundable($order),
            'is_gateway_refund' => $refund_service->get_refund_provider($order) !== null,
            'can_restock' => $order->can_restock_refunds(),

            'invoiced_total_money_object' => $this->prepare_amount($order->invoiced_total),
            'invoiced_refunded_money_object' => $this->prepare_amount($refund_service->get_completed_total($order)),
            'invoiced_pending_money_object' => $this->prepare_amount($refund_service->get_pending_total($order)),
            'invoiced_refundable_money_object' => $this->prepare_amount($refund_service->get_refundable_total($order)),

            'items' => $order->items->map(function ($item) use ($order, $refund_service) {
                $refunded_quantity = $refund_service->get_refunded_quantity($order, $item);
                $refundable_quantity = max(0, $item->quantity - $refunded_quantity);

                return [
                    'order_item_id' => $item->id,
                    'product_name' => $item->product_name,
                    'variant_name' => $item->variant_name,
                    'product_image' => MediaAttachment::make($item->product_image),
                    'quantity' => $item->quantity,
                    'refunded_quantity' => $refunded_quantity,
                    'refundable_quantity' => $refundable_quantity,
                    'invoiced_total_money_object' => $this->prepare_amount($item->invoiced_total),
                    'invoiced_refundable_money_object' => $this->prepare_amount($refund_service->get_item_amount($order, $item, $refundable_quantity)),
                ];
            })->values()->all(),

            'shipping' => [
                'is_refundable' => $refund_service->is_shipping_refundable($order),
                'invoiced_total_money_object' => $this->prepare_amount($order->invoiced_shipping_total),
            ],
        ];
    }

    /**
     * Prepare the money object of an amount in the order currency.
     *
     * @since 1.1.1
     *
     * @param int $amount Amount in minor units.
     * @return \Kirki\Ecommerce\App\DTO\MoneyDTO
     */
    protected function prepare_amount($amount)
    {
        return Money::prepare_amount_object_from_minor((int) $amount, $this->resource->currency_code);
    }
}
