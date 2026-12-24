<?php

namespace Kirki\Ecommerce\Payments;

use Kirki\Ecommerce\App\Models\Order;

defined('ABSPATH') || exit;

/**
 * Builds the Billplz create-bill payload for a store order.
 *
 * Billplz takes the amount as an integer in sen, which is the minor unit that the store keeps for MYR.
 */
class BillplzTransactionBuilder
{
    /** @var Order */
    protected Order $order;

    /**
     * @param Order $order The order to build the payload for.
     */
    public function __construct(Order $order)
    {
        $this->order = $order;
    }

    /**
     * Build the create-bill payload.
     *
     * @param string $collection_id The Billplz collection ID.
     * @param string $webhook_url   The store URL that receives the callback and the customer return.
     * @return array<string, mixed>
     */
    public function build_bill(string $collection_id, string $webhook_url): array
    {
        $order_number = (string) $this->order->order_number;

        return [
            'collection_id' => $collection_id,
            'name' => $this->cut($this->full_name(['billing', 'shipping', 'customer']), BillplzConstant::MAX_NAME_LENGTH),
            'email' => $this->first_value(['billing_email', 'shipping_email', 'customer_email']),
            'amount' => (int) $this->order->invoiced_total,
            'description' => $this->cut(
                /* translators: %s: order number. */
                sprintf(__('Order #%s', 'kirki-ecommerce-billplz'), $order_number),
                BillplzConstant::MAX_DESCRIPTION_LENGTH
            ),
            'reference_1_label' => $this->cut(__('Order', 'kirki-ecommerce-billplz'), BillplzConstant::MAX_REFERENCE_LABEL_LENGTH),
            'reference_1' => $this->cut($order_number, BillplzConstant::MAX_REFERENCE_LENGTH),
            'callback_url' => $webhook_url,
            'redirect_url' => $webhook_url,
        ];
    }

    /**
     * Get the first full name that exists, in the order of the given attribute prefixes.
     *
     * @param string[] $prefixes The order attribute prefixes, in order of preference.
     * @return string
     */
    protected function full_name(array $prefixes): string
    {
        foreach ($prefixes as $prefix) {
            $name = trim(trim((string) $this->order->{$prefix . '_first_name'}) . ' ' . trim((string) $this->order->{$prefix . '_last_name'}));

            if ($name !== '') {
                return $name;
            }
        }

        return '';
    }

    /**
     * Get the first order attribute that has a value.
     *
     * @param string[] $attributes The order attribute names, in order of preference.
     * @return string
     */
    protected function first_value(array $attributes): string
    {
        foreach ($attributes as $attribute) {
            $value = trim((string) $this->order->{$attribute});

            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }

    /**
     * Cut a value to a length limit.
     *
     * @param string $value The value.
     * @param int    $limit The maximum length.
     * @return string
     */
    protected function cut(string $value, int $limit): string
    {
        return mb_substr($value, 0, $limit);
    }
}
