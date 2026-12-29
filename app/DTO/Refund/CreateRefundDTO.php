<?php

namespace Kirki\Ecommerce\App\DTO\Refund;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\Framework\DTO;

/**
 * Data object for creating a refund with its entries.
 *
 * @since 1.1.1
 */
class CreateRefundDTO extends DTO
{
    /** @var int */
    public $order_id;

    /** @var string A RefundStatus value. */
    public $status;

    /** @var int */
    public $base_amount;

    /** @var int */
    public $invoiced_amount;

    /** @var string|null A RefundReasonType value. */
    public $reason_type;

    /** @var string|null */
    public $reason;

    /** @var string A RefundType value. */
    public $refund_type;

    /** @var int|null */
    public $created_by;

    /** @var CreateRefundItemDTO[] */
    public $items = [];
}
