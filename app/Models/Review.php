<?php

namespace Kirki\Ecommerce\App\Models;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\Review\ReviewReplyAuthor;
use Kirki\Ecommerce\App\Constants\Review\ReviewStatus;
use Kirki\Ecommerce\Framework\Database\Query\Model;
use Kirki\Ecommerce\Framework\Database\Query\QueryBuilder;

/**
 * Model for a review a shopper wrote for a product.
 *
 * @since 1.1.0
 */
class Review extends Model
{
    /** @inheritDoc */
    protected $table = 'kirki_ecommerce_reviews';
    /** @inheritDoc */
    protected $primary_key = 'id';

    /** @inheritDoc */
    protected $fillable = [
        'product_id',
        'user_id',
        'order_item_id',
        'author_name',
        'author_email',
        'rating',
        'title',
        'content',
        'is_verified',
        'status',
    ];

    /** @inheritDoc */
    protected $casts = [
        'id' => 'integer',
        'product_id' => 'integer',
        'user_id' => 'integer',
        'order_item_id' => 'integer',
        'rating' => 'integer',
        'is_verified' => 'boolean',
    ];

    /**
     * Define the reviewed product.
     *
     * @since 1.1.0
     *
     * @return \Kirki\Ecommerce\Framework\Database\Query\Relations\BelongsTo
     */
    public function product()
    {
        return $this->belongs_to(Product::class, 'product_id', 'id');
    }

    /**
     * Define the order item the review was verified against, which is null for an unverified review or a deleted item.
     *
     * @since 1.1.0
     *
     * @return \Kirki\Ecommerce\Framework\Database\Query\Relations\BelongsTo
     */
    public function order_item()
    {
        return $this->belongs_to(OrderItem::class, 'order_item_id', 'id');
    }

    /**
     * Define the replies the store wrote to this review.
     *
     * @since 1.1.0
     *
     * @return \Kirki\Ecommerce\Framework\Database\Query\Relations\HasMany
     */
    public function replies()
    {
        return $this->has_many(ReviewReply::class, 'review_id', 'id');
    }

    /**
     * Check whether the merchant rejected the review, so its author cannot publish it again.
     *
     * @since 1.1.0
     *
     * @return bool
     */
    public function is_rejected()
    {
        return in_array($this->status, [ReviewStatus::SPAM, ReviewStatus::HIDDEN], true);
    }

    /**
     * Limit the query to approved reviews, the only ones shoppers see and ratings count.
     *
     * @since 1.1.0
     *
     * @param QueryBuilder $query The query being built.
     * @return QueryBuilder
     */
    public function scope_approved(QueryBuilder $query)
    {
        return $query->where($this->get_table() . '.status', ReviewStatus::APPROVED);
    }

    /**
     * Limit the query to approved reviews that wait for the store: the newest reply, if any, is not a store reply.
     *
     * That is a review with no reply, with only customer replies, or with a customer reply after the last store reply.
     * Reply IDs grow with time, so the newest reply has the highest ID.
     *
     * @since 1.1.0
     *
     * @param QueryBuilder $query The query being built.
     * @return QueryBuilder
     */
    public function scope_needs_reply(QueryBuilder $query)
    {
        $reviews = $this->get_table();
        $replies = ReviewReply::get_table_name();

        return $query->approved()->where_not_exists(function (QueryBuilder $store) use ($reviews, $replies) {
            $store->from($replies . ' as store_reply')
                ->where_column('store_reply.review_id', $reviews . '.id')
                ->where('store_reply.author_type', ReviewReplyAuthor::STORE)
                ->where_not_exists(function (QueryBuilder $customer) use ($replies) {
                    $customer->from($replies . ' as customer_reply')
                        ->where_column('customer_reply.review_id', 'store_reply.review_id')
                        ->where('customer_reply.author_type', ReviewReplyAuthor::CUSTOMER)
                        ->where_column('customer_reply.id', '>', 'store_reply.id');
                });
        });
    }
}
