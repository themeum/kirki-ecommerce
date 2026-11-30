<?php

namespace Kirki\Ecommerce\App\DTO\Review;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\Framework\DTO;

/**
 * Data object for writing a new product review.
 *
 * @since 1.0.3
 */
class CreateReviewDTO extends DTO
{
    /** @var int */
    public $product_id = 0;

    /** @var int WordPress user ID; 0 for a guest. */
    public $user_id = 0;

    /** @var string|null Guest name; a logged-in user's name comes from the account. */
    public $author_name;

    /** @var string|null Guest email; a logged-in user's email comes from the account. */
    public $author_email;

    /** @var int */
    public $rating = 0;

    /** @var string|null */
    public $title;

    /** @var string|null */
    public $content;

    /** @var int|null Order item to verify against, set only by code that already checked the order. */
    public $order_item_id;
}
