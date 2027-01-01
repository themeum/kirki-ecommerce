<?php

namespace Kirki\Ecommerce\App\Actions\Order;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\Order\FulfillmentStatus;
use Kirki\Ecommerce\App\Constants\Order\PaymentStatus;
use Kirki\Ecommerce\App\Services\CouponService;
use Kirki\Ecommerce\App\Services\OrderService;
use Kirki\Ecommerce\App\Services\VariantService;
use Kirki\Ecommerce\Framework\Collections\Collection;
use Kirki\Ecommerce\Framework\Supports\Facades\DB;
use Throwable;

/**
 * Deletes orders after giving back the stock and coupon usage they still hold.
 *
 * @since 1.0.4
 */
class DeleteOrderAction
{
    /** @var OrderService */
    protected $order_service;

    /** @var VariantService */
    protected $variant_service;

    /** @var CouponService */
    protected $coupon_service;

    /**
     * Set up the action.
     *
     * @since 1.0.4
     *
     * @param OrderService   $order_service   Locks and loads the orders.
     * @param VariantService $variant_service Updates the reserved stock.
     * @param CouponService  $coupon_service  Gives back coupon usage.
     */
    public function __construct(OrderService $order_service, VariantService $variant_service, CouponService $coupon_service)
    {
        $this->order_service = $order_service;
        $this->variant_service = $variant_service;
        $this->coupon_service = $coupon_service;
    }

    /**
     * Settle what the orders hold and delete them, in one transaction.
     *
     * The deletion is passed in, so each caller keeps its own result and errors.
     * It must delete the same orders as the IDs given here.
     *
     * @since 1.0.4
     *
     * @param int[]    $ids    IDs of the orders about to be deleted. May be empty.
     * @param callable $delete Deletes those orders.
     * @return mixed The deletion's return value.
     * @throws Throwable When settling or deleting fails; the transaction is rolled back.
     */
    public function execute(array $ids, callable $delete)
    {
        DB::begin_transaction();

        try {
            if (!empty($ids)) {
                // Wait for any action on these orders already running, then read them as they are now.
                $this->order_service->lock_orders($ids);
                $this->settle_reservations($this->order_service->get_orders_with_reservations($ids));
            }

            $result = $delete();

            DB::commit();
        } catch (Throwable $e) {
            DB::rollback();
            throw $e;
        }

        return $result;
    }

    /**
     * Settle the stock and coupon usage that orders still hold, before they are deleted.
     *
     * Goods still in the store go back on sale and the coupon usage is given back.
     * Goods that were shipped or delivered only lose their reservation. A cancelled,
     * returned or completed order holds nothing, and neither does an order migrated
     * from WooCommerce. Quantities and coupon uses are added up first, so any number
     * of orders takes at most two stock updates and one coupon update.
     *
     * @since 1.0.4
     *
     * @param Collection<Order> $orders Orders about to be deleted, with items and coupons.
     * @return void
     */
    protected function settle_reservations(Collection $orders)
    {
        $quantities_to_release = [];
        $quantities_to_confirm = [];
        $uses_by_coupon_id = [];

        foreach ($orders as $order) {
            $is_migrated = ($order->payment_metadata['source'] ?? null) === 'woocommerce'
                || ($order->shipping_metadata['source'] ?? null) === 'woocommerce';
            $is_completed = $order->fulfillment_status === FulfillmentStatus::DELIVERED && $order->payment_status === PaymentStatus::PAID;

            if ($is_migrated || $is_completed || in_array($order->fulfillment_status, [FulfillmentStatus::CANCELLED, FulfillmentStatus::RETURNED], true)) {
                continue;
            }

            $is_shipped = in_array($order->fulfillment_status, [FulfillmentStatus::SHIPPED, FulfillmentStatus::DELIVERED], true);

            foreach ($order->items as $item) {
                if (empty($item->variant_id)) {
                    continue;
                }

                if ($is_shipped) {
                    $quantities_to_confirm[$item->variant_id] = ($quantities_to_confirm[$item->variant_id] ?? 0) + $item->quantity;
                } else {
                    $quantities_to_release[$item->variant_id] = ($quantities_to_release[$item->variant_id] ?? 0) + $item->quantity;
                }
            }

            if ($is_shipped) {
                continue;
            }

            foreach ($order->order_coupons as $order_coupon) {
                if (empty($order_coupon->usage_reversed_at) && !empty($order_coupon->coupon_id)) {
                    $uses_by_coupon_id[$order_coupon->coupon_id] = ($uses_by_coupon_id[$order_coupon->coupon_id] ?? 0) + 1;
                }
            }
        }

        $this->variant_service->reduce_committed_quantities($quantities_to_release, true);
        $this->variant_service->reduce_committed_quantities($quantities_to_confirm, false);
        $this->coupon_service->reduce_usage_counts($uses_by_coupon_id);
    }
}
