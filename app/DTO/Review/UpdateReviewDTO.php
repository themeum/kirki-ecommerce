<?php

namespace Kirki\Ecommerce\App\DTO\Review;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\Framework\DTO;

/**
 * Data object for an author's change to their own review.
 *
 * @since 1.0.4
 */
class UpdateReviewDTO extends DTO
{
    /** @var int Review ID; the caller sets it, it is not a request field. */
    public $id = 0;

    /** @var int */
    public $rating = 0;

    /** @var string|null */
    public $title;

    /** @var string|null */
    public $content;
}
