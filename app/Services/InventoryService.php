<?php

namespace Kirki\Ecommerce\App\Services;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\Order\FulfillmentStatus;
use Kirki\Ecommerce\App\Constants\Order\RefundStatus;
use Kirki\Ecommerce\App\Events\Inventory\VariantsLowStockEvent;
use Kirki\Ecommerce\App\Events\Inventory\VariantsOutOfStockEvent;
use Kirki\Ecommerce\App\Models\Order;
use Kirki\Ecommerce\App\Models\OrderItem;
use Kirki\Ecommerce\App\Models\Refund;
use Kirki\Ecommerce\App\Models\Variant;
use Kirki\Ecommerce\App\Supports\Facades\Settings;
use Kirki\Ecommerce\Framework\Exceptions\NotFoundException;
use Kirki\Ecommerce\Framework\Exceptions\ValidationException;
use Kirki\Ecommerce\Framework\Http\Response;

use function Kirki\Ecommerce\Framework\throw_if;

/**
 * Checks and adjusts variant stock: availability, limits and reservations.
 *
 * @since 1.0.0
 */
class InventoryService
{
    /** @var VariantService */
    protected $variant_service;

    /** @var AvailabilityService */
    protected $availability_service;

    /**
     * Stock-level crossings buffered by collect_stock_alerts(), keyed by level then variant ID; null outside a collect scope.
     *
     * @var array{low: array<int, int>, out: array<int, int>}|null
     */
    protected $pending_stock_alerts = null;

    /**
     * Set up the service with the variant and availability services.
     *
     * @since 1.0.0
     *
     * @param VariantService      $variant_service      Variant lookup and quantity updates.
     * @param AvailabilityService $availability_service Low-stock threshold resolution.
     */
    public function __construct(VariantService $variant_service, AvailabilityService $availability_service)
    {
        $this->variant_service = $variant_service;
        $this->availability_service = $availability_service;
    }

    /**
     * Check whether enough stock exists for a quantity of a variant.
     *
     * Untracked variants follow their in_stock flag. Tracked variants ignore it and are always true when they allow back orders.
     *
     * @since 1.0.0
     *
     * @param int $variant_id Variant ID.
     * @param int $quantity   Quantity wanted.
     * @return bool False when the variant does not exist.
     */
    public function has_stock(int $variant_id, int $quantity)
    {
        $variant = $this->variant_service->find_or_null($variant_id);

        if (empty($variant)) {
            return false;
        }

        return $variant->has_stock($quantity);
    }

    /**
     * Check whether a quantity is within the variant's per-order limit.
     *
     * @since 1.0.0
     *
     * @param int $variant_id Variant ID.
     * @param int $quantity   Quantity wanted.
     * @return bool False when the variant does not exist.
     */
    public function is_within_limit(int $variant_id, int $quantity)
    {
        $variant = $this->variant_service->find_or_null($variant_id);

        if (empty($variant)) {
            return false;
        }

        if (!$variant->has_limit_per_order) {
            return true;
        }

        return $variant->max_per_order >= $quantity;
    }

    /**
     * Lower a quantity to the most stock and the per-order limit allow.
     *
     * Applies the same rules as has_stock() and is_within_limit(). Never raises the quantity.
     *
     * @since 1.0.0
     *
     * @param int $variant_id Variant ID.
     * @param int $quantity   Quantity wanted.
     * @return int The allowed quantity, from 0 up to $quantity; $quantity itself when the variant does not exist.
     */
    public function max_purchasable_quantity(int $variant_id, int $quantity)
    {
        $variant = $this->variant_service->find_or_null($variant_id);

        if (empty($variant)) {
            return $quantity;
        }

        $allowed = $quantity;

        if (!$variant->has_unlimited_stock()) {
            $allowed = min($allowed, max(0, $variant->available_quantity));
        }

        if ($variant->has_limit_per_order) {
            $allowed = min($allowed, max(0, $variant->max_per_order));
        }

        return $allowed;
    }

    /**
     * Increase the available quantity of a variant.
     *
     * @since 1.0.0
     *
     * @param int $variant_id Variant ID.
     * @param int $quantity   Amount to add.
     * @return bool True when a row was updated.
     * @throws NotFoundException When the variant does not exist.
     */
    public function increment_stock(int $variant_id, int $quantity)
    {
        $variant = $this->variant_service->find_or_null($variant_id);

        /* translators: %s: variant ID */
        throw_if(empty($variant), sprintf(__('Variant with id %s could not be found.', 'kirki-ecommerce'), $variant_id), NotFoundException::class, Response::NOT_FOUND);

        return $this->variant_service->increment($variant_id, 'available_quantity', $quantity);
    }

    /**
     * Decrease the available quantity of a variant.
     *
     * @since 1.0.0
     *
     * @param int $variant_id Variant ID.
     * @param int $quantity   Amount to subtract.
     * @return bool True when a row was updated.
     * @throws NotFoundException When the variant does not exist.
     * @throws ValidationException When a tracked variant without back orders lacks the stock.
     */
    public function decrement_stock(int $variant_id, int $quantity)
    {
        $variant = $this->variant_service->find_or_null($variant_id);

        /* translators: %s: variant ID */
        throw_if(empty($variant), sprintf(__('Variant with id %s could not be found.', 'kirki-ecommerce'), $variant_id), NotFoundException::class, Response::NOT_FOUND);

        $require_stock = $variant->track_inventory && !$variant->allow_back_order;

        throw_if($require_stock && $variant->available_quantity < $quantity, __('Insufficient stock.', 'kirki-ecommerce'), ValidationException::class, Response::UNPROCESSABLE_ENTITY);

        $is_decremented = $this->variant_service->decrement_available($variant_id, $quantity, $require_stock);

        // The read above can be stale: another request may have taken the stock before this update ran.
        throw_if(!$is_decremented && $require_stock && $quantity > 0, __('Insufficient stock.', 'kirki-ecommerce'), ValidationException::class, Response::UNPROCESSABLE_ENTITY);

        if ($is_decremented) {
            $this->record_stock_level_crossing($variant, $quantity);
        }

        return $is_decremented;
    }

    /**
     * Reserve stock: move quantity from available to committed.
     *
     * Does nothing for variants that do not track inventory.
     *
     * @since 1.0.0
     *
     * @param int $variant_id Variant ID.
     * @param int $quantity   Amount to reserve.
     * @return bool True when the quantities were updated, or the variant is untracked.
     * @throws NotFoundException When the variant does not exist.
     * @throws ValidationException When the variant lacks the stock and does not allow back orders.
     */
    public function reserve_stock(int $variant_id, int $quantity)
    {
        $variant = $this->variant_service->find_or_null($variant_id);

        /* translators: %s: variant ID */
        throw_if(empty($variant), sprintf(__('Variant with id %s could not be found.', 'kirki-ecommerce'), $variant_id), NotFoundException::class, Response::NOT_FOUND);

        if (!$variant->track_inventory) {
            return true;
        }

        $require_stock = !$variant->allow_back_order;

        throw_if($require_stock && $variant->available_quantity < $quantity, __('Insufficient stock to reserve.', 'kirki-ecommerce'), ValidationException::class, Response::UNPROCESSABLE_ENTITY);

        $is_reserved = $this->variant_service->reserve_available($variant_id, $quantity, $require_stock);

        // The read above can be stale: another request may have taken the stock before this update ran.
        throw_if(!$is_reserved && $require_stock && $quantity > 0, __('Insufficient stock to reserve.', 'kirki-ecommerce'), ValidationException::class, Response::UNPROCESSABLE_ENTITY);

        if ($is_reserved) {
            $this->record_stock_level_crossing($variant, $quantity);
        }

        return $is_reserved;
    }

    /**
     * Release reserved stock: move quantity from committed back to available.
     *
     * Releases at most the currently committed quantity. Does nothing for
     * variants that do not track inventory.
     *
     * @since 1.0.0
     *
     * @param int $variant_id Variant ID.
     * @param int $quantity   Amount to release.
     * @return bool True when the quantities were updated, or the variant is untracked.
     * @throws NotFoundException When the variant does not exist.
     */
    public function release_reserved_stock(int $variant_id, int $quantity)
    {
        $variant = $this->variant_service->find_or_null($variant_id);

        /* translators: %s: variant ID */
        throw_if(empty($variant), sprintf(__('Variant with id %s could not be found.', 'kirki-ecommerce'), $variant_id), NotFoundException::class, Response::NOT_FOUND);

        if (!$variant->track_inventory) {
            return true;
        }

        return $this->variant_service->release_committed($variant_id, $quantity);
    }

    /**
     * Confirm reserved stock: decrease committed quantity (e.g. order fulfilled).
     *
     * Confirms at most the currently committed quantity. Does nothing for
     * variants that do not track inventory.
     *
     * @since 1.0.0
     *
     * @param int $variant_id Variant ID.
     * @param int $quantity   Amount to confirm.
     * @return bool True when the quantity was updated, or the variant is untracked.
     * @throws NotFoundException When the variant does not exist.
     */
    public function confirm_reserved_stock(int $variant_id, int $quantity)
    {
        $variant = $this->variant_service->find_or_null($variant_id);

        /* translators: %s: variant ID */
        throw_if(empty($variant), sprintf(__('Variant with id %s could not be found.', 'kirki-ecommerce'), $variant_id), NotFoundException::class, Response::NOT_FOUND);

        if (!$variant->track_inventory) {
            return true;
        }

        return $this->variant_service->confirm_committed($variant_id, $quantity);
    }

    /**
     * Release the reserved stock of every item in an order.
     *
     * Units that a refund already restocked are left out. Items whose variant was deleted are
     * skipped, since there is no stock left to give back.
     *
     * @since 1.0.0
     *
     * @param Order $order Order whose items are released.
     * @return void
     */
    public function release_all_reserved_stock(Order $order)
    {
        $order->items->each(function ($item) {
            if (empty($item->variant_id)) {
                return;
            }

            $this->release_reserved_stock($item->variant_id, $item->get_held_quantity());
        });
    }

    /**
     * Confirm the reserved stock of every item in an order.
     *
     * Units that a refund already restocked are left out. Items whose variant was deleted are
     * skipped, since there is no stock left to confirm.
     *
     * @since 1.0.0
     *
     * @param Order $order Order whose items are confirmed.
     * @return void
     */
    public function confirm_all_reserved_stock(Order $order)
    {
        $order->items->each(function ($item) {
            if (empty($item->variant_id)) {
                return;
            }

            $this->confirm_reserved_stock($item->variant_id, $item->get_held_quantity());
        });
    }

    /**
     * Put the units of a completed refund back to stock, for the entries the merchant chose to restock.
     *
     * Units that the order still reserves move from committed to available. Units that left the store are
     * added to available. Each entry keeps the number of units that really went back. Untracked and deleted
     * variants are skipped.
     *
     * @since 1.1.1
     *
     * @param Order  $order  Order as it is before the refund closes it.
     * @param Refund $refund Refund that is being completed.
     * @return int Number of restocked units.
     */
    public function restock_refund(Order $order, Refund $refund)
    {
        if (!$order->can_restock_refunds()) {
            return 0;
        }

        $has_reserved_stock = $order->has_reserved_stock();
        $restocked_quantity = 0;

        foreach ($refund->items as $entry) {
            $variant_id = $entry->should_restock && $entry->order_item ? $entry->order_item->variant_id : null;
            $variant = $variant_id ? $this->variant_service->find_or_null($variant_id) : null;

            if (empty($variant) || !$variant->track_inventory) {
                continue;
            }

            // A late gateway result can complete a refund of units that a newer refund already restocked.
            $quantity = min($entry->quantity, $entry->order_item->get_held_quantity());

            if ($has_reserved_stock) {
                $this->release_reserved_stock($variant_id, $quantity);
            } else {
                $this->increment_stock($variant_id, $quantity);
            }

            $entry->update(['restocked_quantity' => $quantity]);
            $restocked_quantity += $quantity;
        }

        return $restocked_quantity;
    }

    /**
     * End the stock reservation of an order that was fully refunded.
     *
     * Goods that were shipped only lose their reservation. Goods still in the store go back on sale, except
     * the units that the merchant refunded without restock.
     *
     * @since 1.1.1
     *
     * @param Order $order Order with its completed refunds, as it was before it became refunded.
     * @return void
     */
    public function end_refunded_reservation(Order $order)
    {
        if (!$order->has_reserved_stock()) {
            return;
        }

        if (in_array($order->fulfillment_status, [FulfillmentStatus::SHIPPED, FulfillmentStatus::DELIVERED], true)) {
            $this->confirm_all_reserved_stock($order);
            return;
        }

        $completed_refund_ids = $order->refunds->filter(fn($refund) => $refund->status === RefundStatus::COMPLETED)->pluck('id')->all();

        foreach ($order->items as $item) {
            if (empty($item->variant_id)) {
                continue;
            }

            $held_quantity = $item->get_held_quantity();
            $lost_quantity = min($held_quantity, $this->get_lost_quantity($item, $completed_refund_ids));

            $this->confirm_reserved_stock($item->variant_id, $lost_quantity);
            $this->release_reserved_stock($item->variant_id, $held_quantity - $lost_quantity);
        }
    }

    /**
     * Get how many units of an order item were refunded without restock.
     *
     * @since 1.1.1
     *
     * @param OrderItem $item       Order item.
     * @param int[]     $refund_ids IDs of the refunds to count.
     * @return int
     */
    protected function get_lost_quantity(OrderItem $item, array $refund_ids): int
    {
        return (int) $item->refund_items
            ->filter(fn($entry) => !$entry->should_restock && in_array($entry->refund_id, $refund_ids))
            ->sum(fn($entry) => $entry->quantity);
    }

    /**
     * Take back the stock changes of a completed refund that the gateway did not pay after all.
     *
     * Restocked units leave the available stock again. When the order is open again, it also gets back the
     * reservation that end_refunded_reservation() ended. The available quantity can go below zero, because the
     * units can be sold in the meantime and the result of the gateway must still be saved.
     *
     * @since 1.1.1
     *
     * @param Order  $order       Order as it is after the refund lost its completed status.
     * @param Refund $refund      Refund that is no longer completed.
     * @param bool   $is_reopened Whether the order was fully refunded and now is not.
     * @return int Number of units taken out of the available stock.
     */
    public function reverse_refund(Order $order, Refund $refund, bool $is_reopened)
    {
        $restocked = [];

        foreach ($refund->items as $entry) {
            if ($entry->restocked_quantity > 0) {
                $restocked[$entry->order_item_id] = (int) $entry->restocked_quantity;
                $entry->update(['restocked_quantity' => 0]);
            }
        }

        // The order gave all its units back in another way, so this refund has nothing to take.
        if (!$order->can_restock_refunds()) {
            return 0;
        }

        $has_reserved_stock = $order->has_reserved_stock();
        $is_shipped = $order->fulfillment_status === FulfillmentStatus::SHIPPED;
        $completed_refund_ids = $order->refunds->filter(fn($other) => $other->status === RefundStatus::COMPLETED)->pluck('id')->all();
        $completed_refund_ids[] = $refund->id;

        return $this->collect_stock_alerts(function () use ($order, $restocked, $is_reopened, $has_reserved_stock, $is_shipped, $completed_refund_ids) {
            $taken_quantity = 0;

            foreach ($order->items as $item) {
                $variant = $item->variant_id ? $this->variant_service->find_or_null($item->variant_id) : null;

                if (empty($variant) || !$variant->track_inventory) {
                    continue;
                }

                $available = $restocked[$item->id] ?? 0;
                $committed = $has_reserved_stock ? $available : 0;

                if ($is_reopened && $has_reserved_stock) {
                    // This refund no longer counts as restocked, so its units are held again.
                    $committed = $item->get_held_quantity();
                    $available = $is_shipped ? $available : $committed - min($committed - $available, $this->get_lost_quantity($item, $completed_refund_ids));
                }

                $this->variant_service->decrement_available($variant->id, $available, false);
                $this->record_stock_level_crossing($variant, $available);

                if ($committed > 0) {
                    $this->variant_service->increment($variant->id, 'committed_quantity', $committed);
                }

                $taken_quantity += $available;
            }

            return $taken_quantity;
        });
    }

    /**
     * Run a group of stock changes and send their low-stock and out-of-stock alerts together.
     *
     * Crossings recorded while the callback runs are buffered, then raised as
     * at most one low-stock and one out-of-stock event, each listing every
     * affected variant. If the callback throws, the buffer is discarded.
     *
     * @since 1.0.0
     *
     * @param callable $callback Makes the stock changes.
     * @return mixed The callback's return value.
     * @throws \Throwable Whatever the callback throws.
     */
    public function collect_stock_alerts(callable $callback)
    {
        if (!is_null($this->pending_stock_alerts)) {
            return $callback();
        }

        $this->pending_stock_alerts = ['low' => [], 'out' => []];

        try {
            $result = $callback();
            $alerts = $this->pending_stock_alerts;
        } finally {
            $this->pending_stock_alerts = null;
        }

        $this->dispatch_stock_alerts(array_values($alerts['low']), array_values($alerts['out']));

        return $result;
    }

    /**
     * Record a low-stock or out-of-stock crossing caused by a stock reduction.
     *
     * Only a crossing alerts, so further reductions below a level stay quiet
     * until the variant is restocked above it. Running out takes precedence,
     * so one variant is never in both alerts. Outside collect_stock_alerts()
     * the alert is raised straight away.
     *
     * @since 1.0.0
     *
     * @param Variant $variant  The variant as loaded before the reduction.
     * @param int     $quantity Amount the available quantity was reduced by.
     * @return void
     */
    protected function record_stock_level_crossing(Variant $variant, int $quantity)
    {
        if (!$variant->track_inventory || $quantity <= 0) {
            return;
        }

        $before = (int) $variant->available_quantity;
        $after = $before - $quantity;
        $variant_id = (int) $variant->id;
        $level = null;

        if ($before > 0 && $after <= 0) {
            $level = 'out';
        } else {
            $threshold = $this->availability_service->resolve_low_stock_threshold($variant, (int) Settings::get('product.low_stock_threshold', 0));

            if ($threshold > 0 && $before > $threshold && $after <= $threshold) {
                $level = 'low';
            }
        }

        if (is_null($level)) {
            return;
        }

        if (is_null($this->pending_stock_alerts)) {
            $this->dispatch_stock_alerts($level === 'low' ? [$variant_id] : [], $level === 'out' ? [$variant_id] : []);
            return;
        }

        if ($level === 'out') {
            unset($this->pending_stock_alerts['low'][$variant_id]);
        }

        $this->pending_stock_alerts[$level][$variant_id] = $variant_id;
    }

    /**
     * Raise the low-stock and out-of-stock events for the given variants.
     *
     * @since 1.0.0
     *
     * @param int[] $low_stock_ids    IDs of the variants that crossed their low-stock threshold.
     * @param int[] $out_of_stock_ids IDs of the variants that ran out.
     * @return void
     */
    protected function dispatch_stock_alerts(array $low_stock_ids, array $out_of_stock_ids)
    {
        if (!empty($low_stock_ids)) {
            VariantsLowStockEvent::dispatch($low_stock_ids);
        }

        if (!empty($out_of_stock_ids)) {
            VariantsOutOfStockEvent::dispatch($out_of_stock_ids);
        }
    }
}
