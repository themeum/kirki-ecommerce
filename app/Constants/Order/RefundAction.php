<?php

namespace Kirki\Ecommerce\App\Constants\Order;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\Framework\Concerns\HasConstants;

/**
 * Actions a merchant can perform on a pending refund.
 *
 * @since 1.1.1
 */
final class RefundAction
{
    use HasConstants;

    const COMPLETE = 'complete';
    const CANCEL = 'cancel';
}
