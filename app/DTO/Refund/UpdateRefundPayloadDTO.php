<?php

namespace Kirki\Ecommerce\App\DTO\Refund;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\Framework\DTO;

/**
 * Input payload for updating the status of a refund.
 *
 * @since 1.0.0
 */
class UpdateRefundPayloadDTO extends DTO
{
    /** @var int */
    public $id;

    /** @var int */
    public $order_id;

    /** @var string */
    public $status;

    /** @var string|null */
    public $reason;

    /** @var string|null */
    public $refund_id;

    /** @var int|null */
    public $updated_by;

    /** @var string|null Why the refund failed or was cancelled, for the order timeline. */
    public $message;

    /** @var bool Whether a merchant asks for the change. False for a result of the gateway. */
    public $is_merchant = false;
}
