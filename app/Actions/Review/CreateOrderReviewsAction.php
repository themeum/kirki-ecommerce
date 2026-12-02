<?php

namespace Kirki\Ecommerce\App\Actions\Review;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\Hooks\DevHookNames;
use Kirki\Ecommerce\App\Constants\Order\FulfillmentStatus;
use Kirki\Ecommerce\App\Constants\Order\PaymentStatus;
use Kirki\Ecommerce\App\DTO\Review\CreateReviewDTO;
use Kirki\Ecommerce\App\Models\Order;
use Kirki\Ecommerce\App\Models\Review;
use Kirki\Ecommerce\App\Services\OrderService;
use Kirki\Ecommerce\Framework\Exceptions\HttpException;
use Kirki\Ecommerce\Framework\Exceptions\NotFoundException;
use Kirki\Ecommerce\Framework\Http\Response;
use Kirki\Ecommerce\Framework\Supports\Facades\DB;
use Kirki\Ecommerce\Framework\Wordpress\ActionHook;
use Throwable;

use function Kirki\Ecommerce\Framework\throw_if;

/**
 * Writes reviews for several products of one order of the logged-in customer, all or none.
 *
 * @since 1.0.3
 */
class CreateOrderReviewsAction
{
    /** @var CreateReviewAction */
    protected $create_review_action;

    /** @var OrderService */
    protected $order_service;

    /**
     * Set up the action.
     *
     * @since 1.0.3
     *
     * @param CreateReviewAction $create_review_action Writes each review with the single-review rules.
     * @param OrderService       $order_service        Finds the order and the order item of each entry.
     */
    public function __construct(CreateReviewAction $create_review_action, OrderService $order_service)
    {
        $this->create_review_action = $create_review_action;
        $this->order_service = $order_service;
    }

    /**
     * Write one review for each entry in one transaction.
     *
     * Each entry is checked with the same rules as a single review. When one entry fails, nothing is stored.
     * The created hooks fire after the transaction commits.
     *
     * @since 1.0.3
     *
     * @param int               $user_id  WordPress user ID of the logged-in customer.
     * @param int               $order_id Order ID.
     * @param CreateReviewDTO[] $entries  Entries with `product_id`, `rating`, `title` and `content`. The action
     *                                    sets `user_id` and `order_item_id` itself.
     * @return Review[]
     * @throws NotFoundException When the order is not the customer's, or an entry's product is not in the order.
     * @throws HttpException     When an entry is refused by the single-review rules, or there are no entries.
     * @throws Throwable         When a database error rolls the transaction back.
     */
    public function execute(int $user_id, int $order_id, array $entries)
    {
        throw_if(empty($entries), __('Send at least one review.', 'kirki-ecommerce'), HttpException::class, Response::UNPROCESSABLE_ENTITY);

        $order = $this->find_order($user_id, $order_id);
        $is_verifying_order = $this->is_delivered_and_paid($order);

        DB::begin_transaction();

        try {
            $reviews = [];

            foreach ($entries as $entry) {
                $reviews[] = $this->create_review_action->create(
                    $this->prepare_entry($user_id, $order, $entry, $is_verifying_order)
                );
            }

            DB::commit();
        } catch (Throwable $exception) {
            DB::rollback();

            throw $exception;
        }

        foreach ($reviews as $review) {
            ActionHook::fire(DevHookNames::REVIEW_CREATED, $review);
        }

        return $reviews;
    }

    /**
     * Find an order that belongs to the customer linked to the user.
     *
     * @since 1.0.3
     *
     * @param int $user_id  WordPress user ID.
     * @param int $order_id Order ID.
     * @return Order
     * @throws NotFoundException When the order does not exist or belongs to someone else.
     */
    protected function find_order(int $user_id, int $order_id)
    {
        $order = $this->order_service->find_order_or_fail($order_id);

        throw_if(
            !$order->customer || (int) $order->customer->user_id !== $user_id || $user_id <= 0,
            __('Order not found.', 'kirki-ecommerce'),
            NotFoundException::class,
            Response::NOT_FOUND
        );

        return $order;
    }

    /**
     * Check whether the order counts as a delivered purchase.
     *
     * @since 1.0.3
     *
     * @param Order $order The order.
     * @return bool
     */
    protected function is_delivered_and_paid(Order $order)
    {
        return $order->fulfillment_status === FulfillmentStatus::DELIVERED
            && !in_array($order->payment_status, [PaymentStatus::FAILED, PaymentStatus::REFUNDED], true);
    }

    /**
     * Link one entry to the customer and to its order item.
     *
     * `user_id` and `order_item_id` are always set here, never taken from the request.
     *
     * @since 1.0.3
     *
     * @param int             $user_id            WordPress user ID.
     * @param Order           $order              The order.
     * @param CreateReviewDTO $entry              One entry of the request.
     * @param bool            $is_verifying_order Whether the order is a delivered purchase, so its item verifies the review.
     * @return CreateReviewDTO
     * @throws NotFoundException When the entry's product is not in the order.
     */
    protected function prepare_entry(int $user_id, Order $order, CreateReviewDTO $entry, bool $is_verifying_order)
    {
        $item = $this->order_service->find_order_item_by_product((int) $order->id, (int) $entry->product_id);

        throw_if(!$item, __('This product is not in the order.', 'kirki-ecommerce'), NotFoundException::class, Response::NOT_FOUND);

        $entry->user_id = $user_id;
        $entry->order_item_id = $is_verifying_order ? (int) $item->id : null;

        return $entry;
    }
}
