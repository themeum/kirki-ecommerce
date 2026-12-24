<?php

namespace Kirki\Ecommerce\App\Services;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\Order\FulfillmentStatus;
use Kirki\Ecommerce\App\Constants\Order\PaymentStatus;
use Kirki\Ecommerce\App\Constants\Product\ProductStatus;
use Kirki\Ecommerce\App\Constants\Review\ReviewIneligibleReason;
use Kirki\Ecommerce\App\Constants\Review\ReviewPermission;
use Kirki\Ecommerce\App\DTO\Review\ReviewEligibilityDTO;
use Kirki\Ecommerce\App\Models\Order;
use Kirki\Ecommerce\App\Models\OrderItem;
use Kirki\Ecommerce\App\Models\Product;
use Kirki\Ecommerce\App\Models\Review;
use Kirki\Ecommerce\App\Supports\Facades\Settings;
use Kirki\Ecommerce\App\Supports\Url;
use Kirki\Ecommerce\Framework\Collections\Collection;
use Kirki\Ecommerce\Framework\Database\Query\QueryBuilder;
use Kirki\Ecommerce\Framework\Exceptions\HttpException;
use Kirki\Ecommerce\Framework\Http\Response;
use Kirki\Ecommerce\Framework\Supports\MediaAttachment;

use function Kirki\Ecommerce\Framework\collection;
use function Kirki\Ecommerce\Framework\throw_anyway;
use function Kirki\Ecommerce\Framework\throw_if;

/**
 * Decides who may review a product and finds the delivered purchases that make a review verified.
 *
 * Every endpoint that creates a review asks this service, so the eligibility answer and a submit never disagree.
 *
 * @since 1.1.0
 */
class ReviewEligibilityService
{
    /**
     * Check whether a visitor can review a product.
     *
     * The checks run in this order: reviews are on, the product is published, the visitor is logged in,
     * the user has no review yet, and the permission needs a delivered purchase.
     *
     * @since 1.1.0
     *
     * @param int $product_id Product ID.
     * @param int $user_id    WordPress user ID; 0 for a guest.
     * @return ReviewEligibilityDTO
     */
    public function check(int $product_id, int $user_id = 0)
    {
        $result = new ReviewEligibilityDTO(['product_id' => $product_id]);

        if (!$this->is_enabled()) {
            return $this->refuse($result, ReviewIneligibleReason::DISABLED);
        }

        if (!Product::where(['id' => $product_id, 'status' => ProductStatus::PUBLISHED])->exists()) {
            return $this->refuse($result, ReviewIneligibleReason::PRODUCT_UNAVAILABLE);
        }

        if ($user_id <= 0) {
            return $this->refuse($result, ReviewIneligibleReason::LOGIN_REQUIRED);
        }

        $order_item = $this->find_verified_order_item($product_id, $user_id);
        $result->order_item_id = $order_item ? (int) $order_item->id : null;
        $result->would_be_verified = $order_item !== null;
        $result->own_review = Review::where(['product_id' => $product_id, 'user_id' => $user_id])
            ->with(['replies' => function ($replies) {
                $replies->order_by('id', 'asc');
            }])
            ->first();

        if ($result->own_review) {
            return $this->refuse($result, ReviewIneligibleReason::ALREADY_REVIEWED);
        }

        if ($this->permission() === ReviewPermission::VERIFIED_BUYERS && !$result->would_be_verified) {
            return $this->refuse($result, ReviewIneligibleReason::PURCHASE_REQUIRED);
        }

        $result->can_review = true;

        return $result;
    }

    /**
     * Stop with the status of the reason when the visitor cannot review.
     *
     * @since 1.1.0
     *
     * @param ReviewEligibilityDTO $result The answer from check().
     * @return void
     * @throws HttpException When the visitor cannot review; the status follows the reason.
     */
    public function assert_can_review(ReviewEligibilityDTO $result)
    {
        if ($result->can_review) {
            return;
        }

        $reason = (string) $result->reason;
        $statuses = ReviewIneligibleReason::get_statuses();
        $messages = ReviewIneligibleReason::get_messages();

        throw_anyway($messages[$reason] ?? __('You cannot review this product.', 'kirki-ecommerce'), HttpException::class, $statuses[$reason] ?? Response::FORBIDDEN);
    }

    /**
     * Find the delivered order item that makes a user a verified buyer of a product.
     *
     * The order must be delivered, whatever its payment status. The most recently delivered matching
     * item wins.
     *
     * @since 1.1.0
     *
     * @param int $product_id Product ID.
     * @param int $user_id    WordPress user ID.
     * @return OrderItem|null Null when the user has no such purchase.
     */
    public function find_verified_order_item(int $product_id, int $user_id)
    {
        if ($user_id <= 0) {
            return null;
        }

        $order = $this->delivered_orders_query($user_id)
            ->with_where_has('items', function ($items) use ($product_id) {
                $items->where('product_id', $product_id)->order_by('id', 'desc');
            })
            ->first();

        return $order ? $order->items->first() : null;
    }

    /**
     * Get the delivered items a user has not reviewed yet.
     *
     * Each product appears once, with its most recent delivery. Products that are not published and
     * products the user already reviewed are left out. The list is empty when reviews are off.
     *
     * @since 1.1.0
     *
     * @param int $user_id WordPress user ID.
     * @param int $limit   Largest number of entries to return.
     * @return Collection Collection of arrays with `order_id`, `order_number`, `order_item_id`, `delivered_at` and `product`.
     */
    public function reviewable_items(int $user_id, int $limit = 20)
    {
        if ($user_id <= 0 || !$this->is_enabled()) {
            return collection([]);
        }

        $reviewed_product_ids = array_map('intval', Review::where('user_id', $user_id)->pluck('product_id')->all());

        $orders = $this->delivered_orders_query($user_id)
            ->with(['items' => function ($items) {
                $items->where_not_null('product_id')->order_by('id', 'desc');
            }])
            ->get();

        $latest = [];

        foreach ($orders as $order) {
            foreach ($order->items as $item) {
                $product_id = (int) $item->product_id;

                if (!isset($latest[$product_id]) && !in_array($product_id, $reviewed_product_ids, true)) {
                    $latest[$product_id] = ['order' => $order, 'item' => $item];
                }
            }
        }

        if (empty($latest)) {
            return collection([]);
        }

        $products = Product::where_in('id', array_keys($latest))
            ->where('status', ProductStatus::PUBLISHED)
            ->with('media')
            ->get()
            ->key_by('id')
            ->all();

        $entries = [];

        foreach ($latest as $product_id => $match) {
            if (!isset($products[$product_id])) {
                continue;
            }

            $entries[] = [
                'order_id' => (int) $match['order']->id,
                'order_number' => $match['order']->order_number,
                'order_item_id' => (int) $match['item']->id,
                'delivered_at' => $match['order']->delivered_at,
                'product' => $products[$product_id],
            ];

            if (count($entries) >= $limit) {
                break;
            }
        }

        return collection($entries);
    }

    /**
     * Get what a user can still review in each delivered order.
     *
     * Each product counts once, and products that are deleted or not published do not count. Orders that are not
     * delivered or have nothing to count are left out. The result is empty for a guest and when reviews are off.
     * The number of queries does not depend on the number of orders.
     *
     * @since 1.1.0
     *
     * @param iterable $orders  Orders of the user, with their items.
     * @param int      $user_id WordPress user ID.
     * @return array<int, array<string, mixed>> Order ID => `reviewed_count`, `rating` (the average of the user's ratings for the
     *                                          reviewed products, null when none), `products` (the waiting ones as product_summary() gives
     *                                          them, with the `purchase` that purchase_summary() gives) and `updatable_products` (the same,
     *                                          with the `review` that is older than this delivery).
     */
    public function order_review_states(iterable $orders, int $user_id)
    {
        if ($user_id <= 0 || !$this->is_enabled()) {
            return [];
        }

        $product_ids_by_order = [];
        $delivery_times = [];
        $purchases = [];

        foreach ($orders as $order) {
            if ($order->fulfillment_status !== FulfillmentStatus::DELIVERED) {
                continue;
            }

            $delivery_times[(int) $order->id] = $this->timestamp($order->delivered_at);
            $product_ids_by_order[(int) $order->id] = array_unique(array_filter(array_map('intval', $order->items->pluck('product_id')->all())));

            // shortcut: a product bought as two variants in one order shows the first variant only.
            foreach ($order->items as $item) {
                $purchases[(int) $order->id][(int) $item->product_id] ??= $this->purchase_summary($order, $item);
            }
        }

        $all_product_ids = array_values(array_unique(array_merge([], ...array_values($product_ids_by_order))));

        if (empty($all_product_ids)) {
            return [];
        }

        $products = Product::where_in('id', $all_product_ids)
            ->where('status', ProductStatus::PUBLISHED)
            ->with('media')
            ->get()
            ->key_by('id')
            ->all();
        $reviews = Review::where('user_id', $user_id)->where_in('product_id', $all_product_ids)->get()->key_by('product_id')->all();
        $states = [];

        foreach ($product_ids_by_order as $order_id => $product_ids) {
            $product_ids = array_filter($product_ids, fn($product_id) => isset($products[$product_id]));

            if (empty($product_ids)) {
                continue;
            }

            $waiting_ids = array_filter($product_ids, fn($product_id) => !isset($reviews[$product_id]));
            $updatable_ids = array_filter(
                array_diff($product_ids, $waiting_ids),
                fn($product_id) => $this->timestamp($reviews[$product_id]->updated_at ?: $reviews[$product_id]->created_at) < $delivery_times[$order_id]
            );

            $ratings = array_map(fn($product_id) => (int) $reviews[$product_id]->rating, array_diff($product_ids, $waiting_ids));

            $states[$order_id] = [
                'reviewed_count' => count($ratings),
                'rating' => $ratings ? round(array_sum($ratings) / count($ratings), 1) : null,
                'products' => array_map(fn($product_id) => $this->product_summary($products[$product_id]) + [
                    'purchase' => $purchases[$order_id][$product_id],
                ], array_values($waiting_ids)),
                'updatable_products' => array_map(fn($product_id) => $this->product_summary($products[$product_id]) + [
                    'purchase' => $purchases[$order_id][$product_id],
                    'review' => [
                        'id' => (int) $reviews[$product_id]->id,
                        'rating' => (int) $reviews[$product_id]->rating,
                        'title' => $reviews[$product_id]->title,
                        'content' => $reviews[$product_id]->content,
                    ],
                ], array_values($updatable_ids)),
            ];
        }

        return $states;
    }

    /**
     * Get the timestamp of a stored UTC time.
     *
     * @since 1.1.0
     *
     * @param mixed $time Date or string; empty gives 0.
     * @return int
     */
    protected function timestamp($time)
    {
        return $time ? (int) strtotime($time . ' UTC') : 0;
    }

    /**
     * Get the ID, title, slug and image URL of a product for the review window.
     *
     * @since 1.1.0
     *
     * @param Product $product The product, with its media.
     * @return array<string, mixed>
     */
    public function product_summary(Product $product)
    {
        $media = $product->media ? $product->media->first() : null;
        $image = $media ? MediaAttachment::make($media->ID ?? $media->id) : null;

        return [
            'id' => (int) $product->id,
            'title' => $product->title,
            'slug' => $product->slug,
            'image' => $image['url'] ?? Url::get_product_fallback_image(),
        ];
    }

    /**
     * Get the order number, delivery date and variant of a delivered purchase for the review window.
     *
     * @since 1.1.0
     *
     * @param Order     $order The delivered order.
     * @param OrderItem $item  The item of the product in the order.
     * @return array<string, string|null> Keys `order_number`, `delivered_on` (in the site date format, null when the order has no
     *                                    delivery time) and `variant` (null for an item with no variant).
     */
    public function purchase_summary(Order $order, OrderItem $item)
    {
        $delivered_at = $this->timestamp($order->delivered_at);

        return [
            'order_number' => $order->order_number,
            'delivered_on' => $delivered_at ? wp_date(get_option('date_format'), $delivered_at) : null,
            'variant' => $item->variant_name ?: null,
        ];
    }

    /**
     * Find the newest order with a product that is still on its way to the user. A refunded order is not.
     *
     * @since 1.1.0
     *
     * @param int $product_id Product ID.
     * @param int $user_id    WordPress user ID.
     * @return Order|null
     */
    public function find_open_order(int $product_id, int $user_id)
    {
        return Order::query()
            ->where_not_in('fulfillment_status', [FulfillmentStatus::DELIVERED, FulfillmentStatus::CANCELLED, FulfillmentStatus::RETURNED])
            ->where('payment_status', '!=', PaymentStatus::REFUNDED)
            ->where_has('customer', fn($customers) => $customers->where('user_id', $user_id))
            ->where_has('items', fn($items) => $items->where('product_id', $product_id))
            ->order_by('id', 'desc')
            ->first();
    }

    /**
     * Build the query for a user's delivered orders, most recent delivery first.
     *
     * An order counts when it is delivered. The payment status does not matter.
     *
     * @since 1.1.0
     *
     * @param int $user_id WordPress user ID.
     * @return QueryBuilder
     */
    protected function delivered_orders_query(int $user_id)
    {
        return Order::query()
            ->where('fulfillment_status', FulfillmentStatus::DELIVERED)
            ->where_has('customer', fn($customers) => $customers->where('user_id', $user_id))
            ->order_by('delivered_at', 'desc')
            ->order_by('id', 'desc');
    }

    /**
     * Fill an answer that refuses the review for a reason.
     *
     * @since 1.1.0
     *
     * @param ReviewEligibilityDTO $result The answer being built.
     * @param string               $reason One of ReviewIneligibleReason.
     * @return ReviewEligibilityDTO
     */
    protected function refuse(ReviewEligibilityDTO $result, string $reason)
    {
        $result->can_review = false;
        $result->reason = $reason;

        return $result;
    }

    /**
     * Check whether reviews are turned on.
     *
     * @since 1.1.0
     *
     * @return bool
     */
    public function is_enabled()
    {
        return (bool) Settings::get('product.is_enabled_reviews', false);
    }

    /**
     * Get the permission setting, or the strictest value when the stored one is not a known value.
     *
     * @since 1.1.0
     *
     * @return string One of ReviewPermission.
     */
    public function permission()
    {
        $permission = (string) Settings::get('product.review_permission', ReviewPermission::VERIFIED_BUYERS);

        return in_array($permission, ReviewPermission::get_constant_values(), true) ? $permission : ReviewPermission::VERIFIED_BUYERS;
    }
}
