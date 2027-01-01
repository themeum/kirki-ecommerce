<?php

namespace Kirki\Ecommerce\App\Resources\Order;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Payment\LegacyPaymentGateways;
use Kirki\Ecommerce\Framework\Resource;
use Kirki\Ecommerce\App\Facades\Money;

/**
 * API resource for an order in admin list views.
 *
 * @since 1.0.0
 */
class OrderListResource extends Resource
{
    /**
     * Convert the order resource to an array.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed> The order summary, including totals, statuses and payment and shipping method details.
     */
    public function to_array()
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'order_number' => $this->order_number,
            'invoice_number' => $this->invoice_number,
            'customer_id' => $this->customer_id,
            'customer_name' => $this->resolve_customer_name(),
            'customer_email' => $this->customer_email,
            'is_manual' => $this->is_manual,
            'quantity' => $this->items_count,
            'invoiced_total' => Money::prepare_amount_from_minor($this->invoiced_total, $this->currency_code),
            'invoiced_total_money_object' => Money::prepare_amount_object_from_minor($this->invoiced_total, $this->currency_code),
            'base_total' => Money::prepare_amount_from_minor($this->base_total, $this->base_currency_code),
            'base_total_money_object' => Money::prepare_amount_object_from_minor($this->base_total, $this->base_currency_code),
            'status' => $this->order_status,
            'fulfillment_status' => $this->fulfillment_status,
            'is_refund_initiated' => $this->is_refund_initiated,
            'refund_state' => $this->get_refund_state(),
            'is_editable' => $this->is_editable(),
            'payment_status' => $this->payment_status,
            'payment_provider' => $this->payment_provider,
            'payment_provider_name' => $this->payment_metadata['payment_provider']['name'] ?? null,
            'payment_provider_icon' => LegacyPaymentGateways::icon_url($this->payment_metadata['payment_provider']['icon'] ?? null),
            'payment_provider_is_offline' => $this->payment_metadata['payment_provider']['is_offline'] ?? null,
            'shipping_method' => $this->shipping_method,
            'shipping_method_name' => $this->shipping_metadata['shipping_method']['name'] ?? null,
            'created_at' => $this->created_at,
            'archived_at' => $this->archived_at,
        ];
    }

    /**
     * Build the customer name from the customer name pair.
     *
     * @since 1.0.0
     *
     * @return string|null Null when both name parts are empty.
     */
    protected function resolve_customer_name()
    {
        $name = trim($this->customer_first_name . ' ' . $this->customer_last_name);

        return '' === $name ? null : $name;
    }
}
