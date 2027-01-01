<?php

namespace Kirki\Ecommerce\App\DTO\Review;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\DTO\ListFilterDTO;

/**
 * Filters for the public review list of one product.
 *
 * @since 1.1.0
 */
class ReviewListFilterDTO extends ListFilterDTO
{
    /** @var int|null Show only reviews with this rating, from 1 to 5. */
    public $rating;

    /** @var int|null Show only reviews with this rating or lower, from 1 to 5. */
    public $max_rating;

    /** @var bool Show only verified reviews. */
    public $verified = false;
}
