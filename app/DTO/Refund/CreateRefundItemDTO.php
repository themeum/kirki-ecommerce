<?php

namespace Kirki\Ecommerce\App\DTO\Refund;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\Framework\DTO;

/**
 * Data object for creating an entry of a refund.
 *
 * @since 1.1.1
 */
class CreateRefundItemDTO extends DTO
{
    /** @var string A RefundItemType value. */
    public $type;

    /** @var int|null */
    public $order_item_id;

    /** @var int */
    public $quantity = 0;

    /** @var int */
    public $base_amount;

    /** @var int */
    public $invoiced_amount;

    /** @var bool */
    public $should_restock = false;
}
