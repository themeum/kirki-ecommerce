<?php

namespace Kirki\Ecommerce\App\Services;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\Order\FulfillmentStatus;
use Kirki\Ecommerce\App\Constants\Order\PaymentStatus;
use Kirki\Ecommerce\App\Constants\Product\ProductStatus;
use Kirki\Ecommerce\App\Constants\Review\ReviewIneligibleReason;
use Kirki\Ecommerce\App\Constants\Review\ReviewPermission;
use Kirki\Ecommerce\App\DTO\Review\ReviewEligibilityDTO;
use Kirki\Ecommerce\App\Models\OrderItem;
use Kirki\Ecommerce\App\Models\Product;
use Kirki\Ecommerce\App\Models\Review;
use Kirki\Ecommerce\App\Supports\Facades\Settings;
use Kirki\Ecommerce\Framework\Collections\Collection;
use Kirki\Ecommerce\Framework\Database\Query\QueryBuilder;
use Kirki\Ecommerce\Framework\Exceptions\HttpException;

use function Kirki\Ecommerce\Framework\collection;
use function Kirki\Ecommerce\Framework\throw_if;

/**
 * Decides who may review a product and finds the delivered purchases that make a review verified.
 *
 * Every endpoint that creates a review asks this service, so the eligibility answer and a submit never disagree.
 *
 * @since 1.0.3
 */
class ReviewEligibilityService
{
    /**
     * Check whether a visitor can review a product.
     *
     * The checks run in this order: reviews are on, the product is published, the permission needs a login,
     * the user has no review yet, and the permission needs a delivered purchase.
     *
     * @since 1.0.3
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

        $permission = $this->permission();
        $is_guest = $user_id <= 0;

        if ($is_guest && $permission !== ReviewPermission::ANYONE) {
            return $this->refuse($result, ReviewIneligibleReason::LOGIN_REQUIRED);
        }

        $order_item = $is_guest ? null : $this->find_verified_order_item($product_id, $user_id);
        $result->order_item_id = $order_item ? (int) $order_item->id : null;
        $result->would_be_verified = $order_item !== null;
        $result->requires_guest_fields = $is_guest;

        if (!$is_guest) {
            $result->own_review = Review::where(['product_id' => $product_id, 'user_id' => $user_id])->first();

            if ($result->own_review) {
                return $this->refuse($result, ReviewIneligibleReason::ALREADY_REVIEWED);
            }
        }

        if ($permission === ReviewPermission::VERIFIED_BUYERS && !$result->would_be_verified) {
            return $this->refuse($result, ReviewIneligibleReason::PURCHASE_REQUIRED);
        }

        $result->can_review = true;

        return $result;
    }

    /**
     * Stop with the status of the reason when the visitor cannot review.
     *
     * @since 1.0.3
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

        throw_if(true, $messages[$reason] ?? __('You cannot review this product.', 'kirki-ecommerce'), HttpException::class, $statuses[$reason] ?? 403);
    }

    /**
     * Find the delivered order item that makes a user a verified buyer of a product.
     *
     * The order must be delivered and its payment must not be failed or refunded. The most recently
     * delivered matching item wins.
     *
     * @since 1.0.3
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

        return $this->delivered_items_query($user_id)
            ->where('kirki_ecommerce_order_items.product_id', $product_id)
            ->first();
    }

    /**
     * Get the delivered items a user has not reviewed yet.
     *
     * Each product appears once, with its most recent delivery. Products that are not published and
     * products the user already reviewed are left out. The list is empty when reviews are off.
     *
     * @since 1.0.3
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

        $reviewed_product_ids = Review::where('user_id', $user_id)->pluck('product_id')->all();

        $query = $this->delivered_items_query($user_id)
            ->select([
                'kirki_ecommerce_order_items.id',
                'kirki_ecommerce_order_items.order_id',
                'kirki_ecommerce_order_items.product_id',
                'kirki_ecommerce_orders.order_number',
                'kirki_ecommerce_orders.delivered_at',
            ])
            ->where_not_null('kirki_ecommerce_order_items.product_id');

        if (!empty($reviewed_product_ids)) {
            $query->where_not_in('kirki_ecommerce_order_items.product_id', $reviewed_product_ids);
        }

        $latest = [];

        foreach ($query->get() as $item) {
            $product_id = (int) $item->product_id;

            if (!isset($latest[$product_id])) {
                $latest[$product_id] = $item;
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

        foreach ($latest as $product_id => $item) {
            if (!isset($products[$product_id])) {
                continue;
            }

            $entries[] = [
                'order_id' => (int) $item->order_id,
                'order_number' => $item->order_number,
                'order_item_id' => (int) $item->id,
                'delivered_at' => $item->delivered_at,
                'product' => $products[$product_id],
            ];

            if (count($entries) >= $limit) {
                break;
            }
        }

        return collection($entries);
    }

    /**
     * Build the query for a user's items from delivered orders, most recent delivery first.
     *
     * @since 1.0.3
     *
     * @param int $user_id WordPress user ID.
     * @return QueryBuilder
     */
    protected function delivered_items_query(int $user_id)
    {
        return OrderItem::query()
            ->select(['kirki_ecommerce_order_items.*'])
            ->join('kirki_ecommerce_orders', 'kirki_ecommerce_orders.id', '=', 'kirki_ecommerce_order_items.order_id')
            ->join('kirki_ecommerce_customers', 'kirki_ecommerce_customers.id', '=', 'kirki_ecommerce_orders.customer_id')
            ->where('kirki_ecommerce_customers.user_id', $user_id)
            ->where('kirki_ecommerce_orders.fulfillment_status', FulfillmentStatus::DELIVERED)
            ->where_not_in('kirki_ecommerce_orders.payment_status', [PaymentStatus::FAILED, PaymentStatus::REFUNDED])
            ->order_by('kirki_ecommerce_orders.delivered_at', 'desc')
            ->order_by('kirki_ecommerce_order_items.id', 'desc');
    }

    /**
     * Fill an answer that refuses the review for a reason.
     *
     * @since 1.0.3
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
     * @since 1.0.3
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
     * @since 1.0.3
     *
     * @return string One of ReviewPermission.
     */
    public function permission()
    {
        $permission = (string) Settings::get('product.review_permission', ReviewPermission::VERIFIED_BUYERS);

        return in_array($permission, ReviewPermission::get_constant_values(), true) ? $permission : ReviewPermission::VERIFIED_BUYERS;
    }
}
