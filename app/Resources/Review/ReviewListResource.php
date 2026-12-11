<?php

namespace Kirki\Ecommerce\App\Resources\Review;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\Framework\Database\Query\Paginator;
use Kirki\Ecommerce\Framework\Resource;

/**
 * API resource for the storefront review list of a product: one paginated list of reviews, the rating summary
 * and the two review flags.
 *
 * @since 1.0.4
 */
class ReviewListResource extends Resource
{
    /** @var array<string, mixed> */
    protected $summary;

    /** @var bool */
    protected $is_enabled_reviews;

    /** @var bool */
    protected $is_enabled_star_ratings;

    /**
     * Create the resource.
     *
     * @since 1.0.4
     *
     * @param Paginator            $paginator               One page of approved reviews.
     * @param array<string, mixed> $summary                 Rating summary from ReviewService::summary().
     * @param bool                 $is_enabled_reviews      Whether reviews are on.
     * @param bool                 $is_enabled_star_ratings Whether the storefront draws stars.
     */
    public function __construct($paginator, array $summary, bool $is_enabled_reviews, bool $is_enabled_star_ratings)
    {
        parent::__construct($paginator);

        $this->summary = $summary;
        $this->is_enabled_reviews = $is_enabled_reviews;
        $this->is_enabled_star_ratings = $is_enabled_star_ratings;
    }

    /**
     * Convert the page to an array.
     *
     * @since 1.0.4
     *
     * @return array<string, mixed> The `reviews` (a paginated list), `summary` and the two flags.
     */
    public function to_array()
    {
        return [
            'reviews' => ReviewResource::paginated($this->resource),
            'summary' => ReviewSummaryResource::make($this->summary),
            'is_enabled_reviews' => $this->is_enabled_reviews,
            'is_enabled_star_ratings' => $this->is_enabled_star_ratings,
        ];
    }
}
