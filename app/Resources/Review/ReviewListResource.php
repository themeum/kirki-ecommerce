<?php

namespace Kirki\Ecommerce\App\Resources\Review;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\DTO\Review\ReviewEligibilityDTO;
use Kirki\Ecommerce\Framework\Database\Query\Paginator;
use Kirki\Ecommerce\Framework\Resource;

/**
 * API resource for the storefront review list of a product: one paginated list of reviews, the rating summary,
 * the reviews flag and the viewer's eligibility answer.
 *
 * @since 1.1.0
 */
class ReviewListResource extends Resource
{
    /** @var array<string, mixed> */
    protected $summary;

    /** @var bool */
    protected $is_enabled_reviews;

    /** @var ReviewEligibilityDTO */
    protected $viewer;

    /**
     * Create the resource.
     *
     * @since 1.1.0
     *
     * @param Paginator            $paginator          One page of approved reviews.
     * @param array<string, mixed> $summary            Rating summary from ReviewService::summary().
     * @param bool                 $is_enabled_reviews Whether reviews are on.
     * @param ReviewEligibilityDTO $viewer             Whether the current visitor can review the product.
     */
    public function __construct($paginator, array $summary, bool $is_enabled_reviews, ReviewEligibilityDTO $viewer)
    {
        parent::__construct($paginator);

        $this->summary = $summary;
        $this->is_enabled_reviews = $is_enabled_reviews;
        $this->viewer = $viewer;
    }

    /**
     * Convert the page to an array.
     *
     * @since 1.1.0
     *
     * @return array<string, mixed> The `reviews` (a paginated list), `summary`, `is_enabled_reviews` and `viewer`.
     */
    public function to_array()
    {
        return [
            'reviews' => ReviewResource::paginated($this->resource),
            'summary' => ReviewSummaryResource::make($this->summary),
            'is_enabled_reviews' => $this->is_enabled_reviews,
            'viewer' => ReviewEligibilityResource::make($this->viewer),
        ];
    }
}
