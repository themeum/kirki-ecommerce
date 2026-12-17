<?php

namespace Kirki\Ecommerce\App\DTO\Review;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\Framework\DTO;

/**
 * Data object for writing a new product review.
 *
 * @since 1.1.0
 */
class CreateReviewDTO extends DTO
{
    /** @var int */
    public $product_id = 0;

    /** @var int WordPress user ID of the author. */
    public $user_id = 0;

    /** @var string|null Author name, set from the account by the action. */
    public $author_name;

    /** @var string|null Author email, set from the account by the action. */
    public $author_email;

    /** @var int */
    public $rating = 0;

    /** @var string|null */
    public $title;

    /** @var string|null */
    public $content;

    /** @var int|null Delivered order item the review is verified against, set by the action. */
    public $order_item_id;
}
