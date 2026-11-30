<?php

namespace Kirki\Ecommerce\App\Resources\Review;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\Framework\Database\Query\Paginator;
use Kirki\Ecommerce\Framework\Resource;

/**
 * API resource for the admin review list: one paginated list of reviews with the status counts.
 *
 * @since 1.0.3
 */
class AdminReviewListResource extends Resource
{
    /** @var array<string, int> */
    protected $counts;

    /**
     * Create the resource.
     *
     * @since 1.0.3
     *
     * @param Paginator          $paginator One page of reviews, with their product and reply count loaded.
     * @param array<string, int> $counts    Review count by status, from ReviewService::status_counts().
     */
    public function __construct($paginator, array $counts)
    {
        parent::__construct($paginator);

        $this->counts = $counts;
    }

    /**
     * Convert the page to an array, with the status counts.
     *
     * @since 1.0.3
     *
     * @return array<string, mixed> The `reviews` (a paginated list) and `counts`.
     */
    public function to_array()
    {
        return [
            'reviews' => AdminReviewResource::paginated($this->resource),
            'counts' => $this->counts,
        ];
    }
}
