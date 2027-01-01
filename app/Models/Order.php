<?php

namespace Kirki\Ecommerce\App\Models;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\Order\FulfillmentStatus;
use Kirki\Ecommerce\App\Constants\Order\OrderAttention;
use Kirki\Ecommerce\App\Constants\Order\OrderListStatus;
use Kirki\Ecommerce\App\Constants\Order\OrderTaxType;
use Kirki\Ecommerce\App\Constants\Order\PaymentStatus;
use Kirki\Ecommerce\App\Constants\Order\RefundStatus;
use Kirki\Ecommerce\App\Facades\Money;
use Kirki\Ecommerce\App\Concerns\HasDateRangeFilter;
use Kirki\Ecommerce\Framework\Database\Query\Model;
use Kirki\Ecommerce\Framework\Database\Query\QueryBuilder;
use Kirki\Ecommerce\Framework\Supports\Facades\DB;
use Kirki\Ecommerce\Framework\Supports\Facades\Date;

/**
 * Model for a placed order with its totals, addresses and payment and fulfillment state.
 *
 * @since 1.0.0
 */
class Order extends Model
{
    use HasDateRangeFilter;

    const EDITABLE_PAYMENT_STATUSES = [PaymentStatus::PENDING, PaymentStatus::UNPAID, PaymentStatus::FAILED];

    const EDITABLE_FULFILLMENT_STATUSES = [FulfillmentStatus::UNFULFILLED, FulfillmentStatus::PROCESSING, FulfillmentStatus::ON_HOLD];

    /**
     * SQL condition for an order paid with an offline payment method, read from its payment snapshot.
     *
     * @since 1.0.2
     */
    const PAID_OFFLINE_SQL = "JSON_UNQUOTE(JSON_EXTRACT(payment_metadata, '$.payment_provider.is_offline')) = 'true'";

    /** @inheritDoc */
    protected $table = 'kirki_ecommerce_orders';

    /** @inheritDoc */
    protected $fillable = [
        'uuid',
        'order_number',
        'invoice_number',
        'customer_id',
        'order_status',
        'fulfillment_status',
        'is_manual',
        'is_refund_initiated',
        'currency_code',
        'base_currency_code',
        'exchange_rate',
        'invoiced_subtotal',
        'base_subtotal',
        'tax_id_number',
        'tax_id_type',
        'reverse_charge',
        'invoiced_shipping_total',
        'base_shipping_total',
        'invoiced_discount_total',
        'base_discount_total',
        'invoiced_tax_total',
        'base_tax_total',
        'invoiced_shipping_tax_amount',
        'base_shipping_tax_amount',
        'is_tax_inclusive',
        'tax_destination',
        'invoiced_total',
        'base_total',
        'items_count',
        'total_weight',
        'payment_status',
        'payment_provider',
        'payment_transaction_id',
        'invoiced_payment_provider_fee',
        'base_payment_provider_fee',
        'payment_metadata',
        'shipping_method',
        'shipping_metadata',
        'shipping_carrier',
        'shipping_tracking_number',
        'shipping_tracking_url',
        'shipping_first_name',
        'shipping_last_name',
        'shipping_address_line1',
        'shipping_address_line2',
        'shipping_city',
        'shipping_state',
        'shipping_country',
        'shipping_postal_code',
        'shipping_phone',
        'shipping_email',
        'shipping_company',
        'is_billing_same_as_shipping',
        'billing_first_name',
        'billing_last_name',
        'billing_address_line1',
        'billing_address_line2',
        'billing_city',
        'billing_state',
        'billing_country',
        'billing_postal_code',
        'billing_phone',
        'billing_email',
        'billing_company',
        'customer_first_name',
        'customer_last_name',
        'customer_email',
        'customer_phone',
        'ip_address',
        'user_agent',
        'order_notes',
        'flags',
        'cancellation_reason',
        'paid_at',
        'shipped_at',
        'fulfilled_at',
        'delivered_at',
        'cancelled_at',
        'archived_at',
        'created_by',
        'updated_by',
    ];

    /** @inheritDoc */
    protected $casts = [
        'id' => 'integer',
        'customer_id' => 'integer',
        'is_manual' => 'boolean',
        'is_refund_initiated' => 'boolean',
        'exchange_rate' => 'float',
        'items_count' => 'integer',
        'total_weight' => 'float',
        'reverse_charge' => 'boolean',
        'invoiced_payment_provider_fee' => 'integer',
        'base_payment_provider_fee' => 'integer',
        'payment_metadata' => 'json',
        'shipping_metadata' => 'json',
        'invoiced_tax_total' => 'integer',
        'base_tax_total' => 'integer',
        'invoiced_shipping_tax_amount' => 'integer',
        'base_shipping_tax_amount' => 'integer',
        'is_tax_inclusive' => 'boolean',
    ];

    /**
     * Store flags as a comma separated string.
     *
     * @since 1.0.0
     *
     * @param array|string|null $value Flags to persist.
     * @return void
     */
    public function set_flags_attribute($value)
    {
        if (!is_array($value)) {
            $this->attributes['flags'] = empty($value) ? null : $value;
            return;
        }

        $flags = array_filter(array_map('trim', $value), 'strlen');

        $this->attributes['flags'] = empty($flags) ? null : implode(',', $flags);
    }

    /**
     * Expose flags as an array.
     *
     * @since 1.0.0
     *
     * @param string|null $value Stored comma separated flags.
     * @return string[]
     */
    public function get_flags_attribute($value)
    {
        if (empty($value)) {
            return [];
        }

        return array_values(array_filter(array_map('trim', explode(',', $value)), 'strlen'));
    }

    /**
     * Tell whether this order has a pending or completed refund.
     *
     * The value comes from the refunds. The stored column is not updated any more, and is used only for an
     * order that is not saved yet.
     *
     * @since 1.1.1
     *
     * @param mixed $value Stored column value.
     * @return bool
     */
    public function get_is_refund_initiated_attribute($value): bool
    {
        if (empty($this->id)) {
            return (bool) $value;
        }

        return $this->refunds->filter(fn($refund) => in_array($refund->status, [RefundStatus::PENDING, RefundStatus::COMPLETED], true))->is_not_empty();
    }

    /**
     * Get what the merchant must know about the refunds of this order.
     *
     * @since 1.1.1
     *
     * @return string|null RefundStatus::PENDING when a refund is pending, RefundStatus::FAILED when the newest refund failed, or null.
     */
    public function get_refund_state()
    {
        $statuses = [];

        foreach ($this->refunds as $refund) {
            $statuses[$refund->id] = $refund->status;
        }

        if (in_array(RefundStatus::PENDING, $statuses, true)) {
            return RefundStatus::PENDING;
        }

        ksort($statuses);

        return end($statuses) === RefundStatus::FAILED ? RefundStatus::FAILED : null;
    }

    /**
     * Define the line items of this order.
     *
     * @since 1.0.0
     *
     * @return \Kirki\Ecommerce\Framework\Database\Query\Relations\HasMany
     */
    public function items()
    {
        return $this->has_many(OrderItem::class, 'order_id');
    }

    /**
     * Define the customer who placed this order.
     *
     * @since 1.0.0
     *
     * @return \Kirki\Ecommerce\Framework\Database\Query\Relations\BelongsTo
     */
    public function customer()
    {
        return $this->belongs_to(Customer::class, 'customer_id');
    }

    /**
     * Get the WordPress user ID of the customer.
     *
     * `empty($order->customer->user_id)` is wrong here, because it is true while the relation is not loaded.
     *
     * @since 1.1.0
     *
     * @return int 0 for a customer without a login.
     */
    public function get_customer_user_id()
    {
        $customer = $this->customer_id ? $this->customer : null;

        return $customer ? (int) $customer->user_id : 0;
    }

    /**
     * Define the coupons applied to this order.
     *
     * @since 1.0.0
     *
     * @return \Kirki\Ecommerce\Framework\Database\Query\Relations\HasMany
     */
    public function order_coupons()
    {
        return $this->has_many(OrderCoupon::class, 'order_id');
    }

    /**
     * Define the refunds issued against this order.
     *
     * @since 1.0.0
     *
     * @return \Kirki\Ecommerce\Framework\Database\Query\Relations\HasMany
     */
    public function refunds()
    {
        return $this->has_many(Refund::class, 'order_id');
    }

    /**
     * Define the activity log entries of this order.
     *
     * @since 1.0.0
     *
     * @return \Kirki\Ecommerce\Framework\Database\Query\Relations\HasMany
     */
    public function activities()
    {
        return $this->has_many(OrderActivity::class, 'order_id');
    }

    /**
     * Define all tax lines of this order.
     *
     * @since 1.0.0
     *
     * @return \Kirki\Ecommerce\Framework\Database\Query\Relations\HasMany
     */
    public function taxes()
    {
        return $this->has_many(OrderTax::class, 'order_id');
    }

    /**
     * Define the shipping tax lines of this order.
     *
     * @since 1.0.0
     *
     * @return \Kirki\Ecommerce\Framework\Database\Query\Relations\HasMany
     */
    public function shipping_taxes()
    {
        return $this->has_many(OrderTax::class, 'order_id')->where('type', OrderTaxType::SHIPPING);
    }

    /**
     * Narrow the list to a merchant-facing order state.
     *
     * The states a merchant filters by cut across three columns. How far the
     * order has progressed is fulfillment_status; anything about money is
     * payment_status; a requested refund is a pending refund of the order; and
     * the other refund states exist only as a composite order_status, since
     * order_status is the (fulfillment, payment) pair and has no independent
     * column of its own.
     *
     * @since 1.0.0
     *
     * @param QueryBuilder $query  Query being scoped.
     * @param string|null  $status An OrderListStatus value; an empty or unknown value leaves the query unchanged.
     * @return QueryBuilder
     */
    public function scope_apply_status_filter(QueryBuilder $query, $status)
    {
        if (empty($status)) {
            return $query;
        }

        $fulfillment_states = [
            OrderListStatus::ORDER_PLACED => FulfillmentStatus::UNFULFILLED,
            OrderListStatus::ORDER_PROCESSING => FulfillmentStatus::PROCESSING,
            OrderListStatus::ORDER_ON_HOLD => FulfillmentStatus::ON_HOLD,
            OrderListStatus::ORDER_SHIPPED => FulfillmentStatus::SHIPPED,
            OrderListStatus::ORDER_DELIVERED => FulfillmentStatus::DELIVERED,
            OrderListStatus::ORDER_RETURNED => FulfillmentStatus::RETURNED,
            OrderListStatus::ORDER_CANCELLED => FulfillmentStatus::CANCELLED,
        ];

        if (isset($fulfillment_states[$status])) {
            return $query->where('fulfillment_status', $fulfillment_states[$status]);
        }

        $payment_states = [
            OrderListStatus::PAYMENT_FAILED => PaymentStatus::FAILED,
            OrderListStatus::PARTIALLY_REFUNDED => PaymentStatus::PARTIALLY_REFUNDED,
            OrderListStatus::REFUNDED => PaymentStatus::REFUNDED,
        ];

        if (isset($payment_states[$status])) {
            return $query->where('payment_status', $payment_states[$status]);
        }

        if ($status === OrderListStatus::REFUND_REQUESTED) {
            return $query->where_has('refunds', fn($refunds) => $refunds->where('status', RefundStatus::PENDING));
        }

        if ($status === OrderListStatus::REFUND_FAILED) {
            $orders = DB::get_table_prefix() . $this->get_table();
            $refunds = DB::get_table_prefix() . (new Refund())->get_table();

            // Same rule as get_refund_state(): the newest refund failed, and no refund is pending.
            return $query
                ->where_raw("(SELECT status FROM {$refunds} WHERE order_id = {$orders}.id ORDER BY id DESC LIMIT 1) = %s", [RefundStatus::FAILED])
                ->where_raw("NOT EXISTS (SELECT 1 FROM {$refunds} WHERE order_id = {$orders}.id AND status = %s)", [RefundStatus::PENDING]);
        }

        return $query;
    }

    /**
     * Narrow the query to orders paid with an offline payment method.
     *
     * The method is read from the payment snapshot saved on the order, so a
     * method that was deleted later still counts.
     *
     * @since 1.0.2
     *
     * @param QueryBuilder $query Query being scoped.
     * @return QueryBuilder
     */
    public function scope_only_paid_offline(QueryBuilder $query)
    {
        return $query->where_raw(static::PAID_OFFLINE_SQL);
    }

    /**
     * Narrow the query to the orders of a "Needs your attention" check.
     *
     * To ship: not archived, unfulfilled or processing, and paid, partially refunded, or unpaid
     * with an offline method. To collect: not archived, and either unpaid with an
     * offline method and not cancelled, or failed and created in the last 7 days.
     *
     * @since 1.0.2
     *
     * @param QueryBuilder $query     Query being scoped.
     * @param string|null  $attention An OrderAttention value; an empty or unknown value leaves the query unchanged.
     * @return QueryBuilder
     */
    public function scope_only_needing_attention(QueryBuilder $query, $attention)
    {
        if ($attention === OrderAttention::TO_SHIP) {
            return $query->where_null('archived_at')
                ->where_in('fulfillment_status', [FulfillmentStatus::UNFULFILLED, FulfillmentStatus::PROCESSING])
                ->where(function (QueryBuilder $query) {
                    $query->where_in('payment_status', [PaymentStatus::PAID, PaymentStatus::PARTIALLY_REFUNDED])
                        ->or_where(function (QueryBuilder $query) {
                            $query->where('payment_status', PaymentStatus::UNPAID)->where_raw(static::PAID_OFFLINE_SQL);
                        });
                });
        }

        if ($attention === OrderAttention::TO_COLLECT) {
            $failed_since = Date::now('UTC')->sub_days(7)->to_date_time_string();

            return $query->where_null('archived_at')
                ->where(function (QueryBuilder $query) use ($failed_since) {
                    $query->where(function (QueryBuilder $query) {
                        $query->where('payment_status', PaymentStatus::UNPAID)
                            ->where('fulfillment_status', '!=', FulfillmentStatus::CANCELLED)
                            ->where_raw(static::PAID_OFFLINE_SQL);
                    })->or_where(function (QueryBuilder $query) use ($failed_since) {
                        $query->where('payment_status', PaymentStatus::FAILED)
                            ->where('created_at', '>=', $failed_since);
                    });
                });
        }

        return $query;
    }

    /**
     * Tell whether an admin may edit this order.
     *
     * The order must not be paid, cancelled or shipped yet, and it must have been placed in the store's current
     * base currency.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function is_editable(): bool
    {
        return in_array($this->payment_status, static::EDITABLE_PAYMENT_STATUSES, true)
            && empty($this->cancelled_at)
            && in_array($this->fulfillment_status, static::EDITABLE_FULFILLMENT_STATUSES, true)
            && $this->base_currency_code === Money::get_base_currency();
    }

    /**
     * Tell whether this order still reserves stock for its items.
     *
     * An order gives up its reservation when it is cancelled, returned, fully refunded, or both delivered and
     * paid. An order migrated from WooCommerce never reserved stock.
     *
     * @since 1.1.1
     *
     * @return bool
     */
    public function has_reserved_stock(): bool
    {
        $is_migrated = ($this->payment_metadata['source'] ?? null) === 'woocommerce'
            || ($this->shipping_metadata['source'] ?? null) === 'woocommerce';
        $is_completed = $this->fulfillment_status === FulfillmentStatus::DELIVERED
            && in_array($this->payment_status, [PaymentStatus::PAID, PaymentStatus::PARTIALLY_REFUNDED], true);

        return !$is_migrated
            && !$is_completed
            && $this->payment_status !== PaymentStatus::REFUNDED
            && !in_array($this->fulfillment_status, [FulfillmentStatus::CANCELLED, FulfillmentStatus::RETURNED], true);
    }

    /**
     * Tell whether refunded units of this order can still go back to stock.
     *
     * A cancelled order gave its units back when it was cancelled, and an order that was fully refunded before
     * it was shipped gave them back with that refund.
     *
     * @since 1.1.1
     *
     * @return bool
     */
    public function can_restock_refunds(): bool
    {
        if ($this->payment_status === PaymentStatus::REFUNDED) {
            return in_array($this->fulfillment_status, [FulfillmentStatus::SHIPPED, FulfillmentStatus::DELIVERED, FulfillmentStatus::RETURNED], true);
        }

        return $this->fulfillment_status !== FulfillmentStatus::CANCELLED;
    }
}
