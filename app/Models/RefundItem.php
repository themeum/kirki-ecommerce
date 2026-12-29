<?php

namespace Kirki\Ecommerce\App\Models;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\Framework\Database\Query\Model;

/**
 * Model for an entry of a refund: units of an order item, the shipping, or a custom amount.
 *
 * @since 1.1.1
 */
class RefundItem extends Model
{
    /** @inheritDoc */
    protected $table = 'kirki_ecommerce_refund_items';

    /** @inheritDoc */
    protected $fillable = [
        'refund_id',
        'type',
        'order_item_id',
        'quantity',
        'invoiced_amount',
        'base_amount',
        'should_restock',
        'restocked_quantity',
    ];

    /** @inheritDoc */
    protected $casts = [
        'refund_id' => 'integer',
        'order_item_id' => 'integer',
        'quantity' => 'integer',
        'invoiced_amount' => 'integer',
        'base_amount' => 'integer',
        'should_restock' => 'boolean',
        'restocked_quantity' => 'integer',
    ];

    /**
     * Define the refund this entry belongs to.
     *
     * @since 1.1.1
     *
     * @return \Kirki\Ecommerce\Framework\Database\Query\Relations\BelongsTo
     */
    public function refund()
    {
        return $this->belongs_to(Refund::class, 'refund_id');
    }

    /**
     * Define the order item this entry refunds.
     *
     * @since 1.1.1
     *
     * @return \Kirki\Ecommerce\Framework\Database\Query\Relations\BelongsTo
     */
    public function order_item()
    {
        return $this->belongs_to(OrderItem::class, 'order_item_id');
    }
}
