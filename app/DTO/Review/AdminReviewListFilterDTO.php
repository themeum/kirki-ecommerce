<?php

namespace Kirki\Ecommerce\App\DTO\Review;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\DTO\ListFilterDTO;

/**
 * Filters for the admin review list of all products.
 *
 * @since 1.0.4
 */
class AdminReviewListFilterDTO extends ListFilterDTO
{
    /** @var string|null One of ReviewStatus. Without it, every status except spam is listed. */
    public $status;

    /** @var int|null Show only reviews with this rating, from 1 to 5. */
    public $rating;

    /** @var int|null Show only reviews of this product. */
    public $product_id;
}
