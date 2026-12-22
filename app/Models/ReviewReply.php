<?php

namespace Kirki\Ecommerce\App\Models;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\Framework\Database\Query\Model;

/**
 * Model for a reply to a review, from the store or from the review author.
 *
 * @since 1.1.0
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
        'author_type',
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
     * @since 1.1.0
     *
     * @return \Kirki\Ecommerce\Framework\Database\Query\Relations\BelongsTo
     */
    public function review()
    {
        return $this->belongs_to(Review::class, 'review_id', 'id');
    }
}
