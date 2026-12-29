<?php

namespace Kirki\Ecommerce\App\DTO\Refund;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\Framework\DTO;

/**
 * Input payload for creating a refund against an order.
 *
 * @since 1.0.0
 */
class CreateRefundPayloadDTO extends DTO
{
    /** @var int */
    public $order_id;

    /** @var float|null Custom amount in the base currency of the order, major units. Null for an item refund. */
    public $base_amount;

    /** @var string|null A RefundReasonType value. */
    public $reason_type;

    /** @var string|null */
    public $reason;

    /** @var int */
    public $created_by;

    /** @var array<int, array{order_item_id: int, quantity: int}>|null */
    public $items;

    /** @var bool|null */
    public $include_shipping;

    /** @var bool|null */
    public $should_restock;
}
