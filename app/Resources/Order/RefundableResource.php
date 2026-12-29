<?php

namespace Kirki\Ecommerce\App\Resources\Order;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Facades\Money;
use Kirki\Ecommerce\App\Services\RefundService;
use Kirki\Ecommerce\Framework\Resource;
use Kirki\Ecommerce\Framework\Supports\MediaAttachment;

use function Kirki\Ecommerce\Framework\app;

/**
 * API resource for what can still be refunded on an order (admin), in the invoiced and in the base currency.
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
            'base_currency_code' => $order->base_currency_code,
            'is_refundable' => $refund_service->is_refundable($order),
            'is_gateway_refund' => $refund_service->get_refund_provider($order) !== null,
            'can_restock' => $order->can_restock_refunds(),

            'invoiced_total_money_object' => $this->prepare_invoiced($order->invoiced_total),
            'base_total_money_object' => $this->prepare_base($order->base_total),
            'invoiced_refunded_money_object' => $this->prepare_invoiced($refund_service->get_completed_total($order, RefundService::INVOICED)),
            'base_refunded_money_object' => $this->prepare_base($refund_service->get_completed_total($order, RefundService::BASE)),
            'invoiced_pending_money_object' => $this->prepare_invoiced($refund_service->get_pending_total($order, RefundService::INVOICED)),
            'base_pending_money_object' => $this->prepare_base($refund_service->get_pending_total($order, RefundService::BASE)),
            'invoiced_refundable_money_object' => $this->prepare_invoiced($refund_service->get_refundable_total($order, RefundService::INVOICED)),
            'base_refundable_money_object' => $this->prepare_base($refund_service->get_refundable_total($order, RefundService::BASE)),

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
                    'invoiced_total_money_object' => $this->prepare_invoiced($item->invoiced_total),
                    'base_total_money_object' => $this->prepare_base($item->base_total),
                    'invoiced_refundable_money_object' => $this->prepare_invoiced($refund_service->get_item_amount($order, $item, $refundable_quantity, RefundService::INVOICED)),
                    'base_refundable_money_object' => $this->prepare_base($refund_service->get_item_amount($order, $item, $refundable_quantity, RefundService::BASE)),
                ];
            })->values()->all(),

            'shipping' => [
                'is_refundable' => $refund_service->is_shipping_refundable($order),
                'invoiced_total_money_object' => $this->prepare_invoiced($order->invoiced_shipping_total),
                'base_total_money_object' => $this->prepare_base($order->base_shipping_total),
            ],
        ];
    }

    /**
     * Prepare the money object of an amount in the invoiced currency.
     *
     * @since 1.1.1
     *
     * @param int $amount Amount in minor units.
     * @return \Kirki\Ecommerce\App\DTO\MoneyDTO
     */
    protected function prepare_invoiced($amount)
    {
        return Money::prepare_amount_object_from_minor((int) $amount, $this->resource->currency_code);
    }

    /**
     * Prepare the money object of an amount in the base currency.
     *
     * @since 1.1.1
     *
     * @param int $amount Amount in minor units.
     * @return \Kirki\Ecommerce\App\DTO\MoneyDTO
     */
    protected function prepare_base($amount)
    {
        return Money::prepare_amount_object_from_minor((int) $amount, $this->resource->base_currency_code);
    }
}
