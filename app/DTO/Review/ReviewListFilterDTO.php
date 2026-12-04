<?php

namespace Kirki\Ecommerce\App\DTO\Review;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\DTO\ListFilterDTO;

/**
 * Filters for the public review list of one product.
 *
 * @since 1.0.4
 */
class ReviewListFilterDTO extends ListFilterDTO
{
    /** @var int|null Show only reviews with this rating, from 1 to 5. */
    public $rating;

    /** @var bool Show only verified reviews. */
    public $verified = false;
}
