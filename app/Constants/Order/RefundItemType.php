<?php

namespace Kirki\Ecommerce\App\Constants\Order;

defined('ABSPATH') || exit;

/**
 * What an entry of a refund pays back.
 *
 * @since 1.1.1
 */
final class RefundItemType
{
    const ORDER_ITEM = 'order_item';
    const SHIPPING = 'shipping';
    const CUSTOM = 'custom';
}
