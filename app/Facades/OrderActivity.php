<?php

namespace Kirki\Ecommerce\App\Facades;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\Framework\Facade;
use Kirki\Ecommerce\App\Managers\OrderActivityManager;

/**
 * Facade for the order activity manager.
 *
 * @since 1.0.0
 *
 * @method static \Kirki\Ecommerce\App\Models\OrderActivity log(\Kirki\Ecommerce\App\Models\Order $order, string $activity_type)
 * @method static \Kirki\Ecommerce\App\Models\OrderActivity partially_refunded(\Kirki\Ecommerce\App\Models\Order $order, \Kirki\Ecommerce\App\Models\Refund $refund, int $restocked_quantity = 0)
 * @method static \Kirki\Ecommerce\App\Models\OrderActivity refunded(\Kirki\Ecommerce\App\Models\Order $order, \Kirki\Ecommerce\App\Models\Refund $refund, int $restocked_quantity = 0)
 * @method static \Kirki\Ecommerce\App\Models\OrderActivity refund_requested(\Kirki\Ecommerce\App\Models\Order $order, \Kirki\Ecommerce\App\Models\Refund $refund)
 * @method static \Kirki\Ecommerce\App\Models\OrderActivity refund_updated(\Kirki\Ecommerce\App\Models\Order $order, \Kirki\Ecommerce\App\Models\Refund $refund)
 * @method static \Kirki\Ecommerce\App\Models\OrderActivity refund_cancelled(\Kirki\Ecommerce\App\Models\Order $order, \Kirki\Ecommerce\App\Models\Refund $refund, string $message = '')
 * @method static \Kirki\Ecommerce\App\Models\OrderActivity refund_failed(\Kirki\Ecommerce\App\Models\Order $order, \Kirki\Ecommerce\App\Models\Refund $refund, string $message = '')
 * @method static \Kirki\Ecommerce\App\Models\OrderActivity comment(int $order_id, string $message, int|null $created_by = null, bool $notify_customer = false)
 * @method static string describe(\Kirki\Ecommerce\App\Models\OrderActivity $activity)
 *
 * @see \Kirki\Ecommerce\App\Managers\OrderActivityManager
 */
class OrderActivity extends Facade
{
    /**
     * @inheritDoc
     *
     * @since 1.0.0
     */
    public static function get_accessor()
    {
        return OrderActivityManager::class;
    }
}
