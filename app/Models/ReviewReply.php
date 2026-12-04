<?php

namespace Kirki\Ecommerce\App\Models;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\Framework\Database\Query\Model;

/**
 * Model for a reply the store wrote to a review.
 *
 * @since 1.0.4
 */
class ReviewReply extends Model
{
    /** @inheritDoc */
    protected $table = 'kirki_ecommerce_review_replies';
    /** @inheritDoc */
    protected $primary_key = 'id';

    /** @inheritDoc */
    protected $fillable = [
        'review_id',
        'user_id',
        'content',
    ];

    /** @inheritDoc */
    protected $casts = [
        'id' => 'integer',
        'review_id' => 'integer',
        'user_id' => 'integer',
    ];

    /**
     * Define the review this reply answers.
     *
     * @since 1.0.4
     *
     * @return \Kirki\Ecommerce\Framework\Database\Query\Relations\BelongsTo
     */
    public function review()
    {
        return $this->belongs_to(Review::class, 'review_id', 'id');
    }
}
