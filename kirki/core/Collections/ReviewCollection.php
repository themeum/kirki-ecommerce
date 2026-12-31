<?php

/** Approved reviews of a product as a collection source. */

namespace Kirki\EcommerceElements\Collections;

use Kirki\App\ExternalCollections\CollectionQuery;
use Kirki\App\ExternalCollections\CollectionResult;
use Kirki\App\ExternalCollections\CollectionSource;
use Kirki\EcommerceElements\Helpers\HelperFunctions;
use Kirki\EcommerceElements\Resource\ReviewResource;

defined('ABSPATH') || exit;

/**
 * The reviews of the product the collection is in: on the product details template with relation
 * "Inherit" (the page acts as a product item, TemplateInclude::product_details_options()), or inside a
 * product collection item. Without a product it is empty; the editor then shows sample reviews.
 *
 * Filters: review_rating (the breakdown, one row per star value) and review_filter (All, Verified, 5 stars,
 * Critical). Like the plugin's own review section, both set one value: review_filter shares the URL key of
 * review_rating (FilterItems::url_key()), ?filter[review_rating]=4 or =verified, so a pick in one replaces the
 * pick in the other. Sort: review_sort. The keys are unique across sources (Kirki passes a source only its own keys).
 */
class ReviewCollection extends CollectionSource
{
    /** URL param of the page a "Show more reviews" request asks for, see items(). */
    public const PAGE_PARAM = 'review_page';

    public function collection_type()
    {
        return 'kirki_ecommerce_reviews';
    }

    public function item_type()
    {
        return 'kirki_ecommerce_review';
    }

    public function title()
    {
        return __('Reviews', 'kirki-ecommerce');
    }

    public function group()
    {
        return __('Ecommerce', 'kirki-ecommerce');
    }

    public function is_available()
    {
        return ReviewResource::is_available();
    }

    public function fields()
    {
        return [
            ['id' => 'rating', 'title' => __('Rating', 'kirki-ecommerce'), 'type' => 'number'],
            ['id' => 'title', 'title' => __('Title', 'kirki-ecommerce'), 'type' => 'text'],
            ['id' => 'content', 'title' => __('Review', 'kirki-ecommerce'), 'type' => 'text'],
            ['id' => 'author_name', 'title' => __('Author', 'kirki-ecommerce'), 'type' => 'text'],
            ['id' => 'time_ago', 'title' => __('Time ago', 'kirki-ecommerce'), 'type' => 'text'],
            ['id' => 'created_at', 'title' => __('Created at', 'kirki-ecommerce'), 'type' => 'text', 'filter_type' => 'date'],
            ['id' => 'reply_content', 'title' => __('Reply', 'kirki-ecommerce'), 'type' => 'text'],
            ['id' => 'reply_author', 'title' => __('Reply author', 'kirki-ecommerce'), 'type' => 'text'],
            ['id' => 'reply_created_at', 'title' => __('Reply date', 'kirki-ecommerce'), 'type' => 'text', 'filter_type' => 'date'],
            ['id' => 'reply_time_ago', 'title' => __('Reply time ago', 'kirki-ecommerce'), 'type' => 'text'],
        ];
    }

    public function filters()
    {
        return [
            $this->filter_option('review_rating', __('Rating', 'kirki-ecommerce'), 'filter-rating'),
            $this->filter_option('review_filter', __('Review filter', 'kirki-ecommerce'), 'filter-list'),
        ];
    }

    public function sorts()
    {
        $sort            = $this->filter_option('review_sort', __('Sort', 'kirki-ecommerce'), 'sort');
        $sort['options'] = [
            ['id' => 'newest', 'title' => __('Newest', 'kirki-ecommerce')],
            ['id' => 'oldest', 'title' => __('Oldest', 'kirki-ecommerce')],
            ['id' => 'highest', 'title' => __('Highest rating', 'kirki-ecommerce')],
            ['id' => 'lowest', 'title' => __('Lowest rating', 'kirki-ecommerce')],
        ];

        return [$sort];
    }

    public function items(CollectionQuery $query)
    {
        $product_id = 'kirki_ecommerce_product' === $query->parent_type || !$query->parent_type ? (int) $query->parent_id : 0;
        $selected   = $query->visitor_filters;
        $filter     = (string) ($selected['review_rating'][0] ?? '');
        $sort       = (string) ($selected['review_sort'][0] ?? 'newest');

        // "Show more reviews" loads a page of the product page with this param (review.js), because Kirki's
        // collection API refuses a product page's empty context.
        $page = absint(wp_unslash($_GET[static::PAGE_PARAM] ?? 0)); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ($page > 1) {
            $query->page = $page;
        }

        $result = $this->items_with_offset(
            $query,
            function ($page, $limit) use ($product_id, $filter, $sort) {
                return ReviewResource::paginate($product_id, $filter, $sort, $page, $limit);
            }
        );

        // The editor loads collections through admin-ajax: without a product or reviews it shows samples.
        if (!$result->total && wp_doing_ajax() && HelperFunctions::user_has_post_edit_access()) {
            $samples = static::samples();

            return new CollectionResult(array_slice($samples, 0, $query->per_page), count($samples));
        }

        // The visitor's own review, whatever its status, comes first on the first page (as in the plugin's review
        // section): the list leaves it out, and "Show more reviews" (page 2 and on) never repeats it.
        $own = $product_id && $query->page <= 1 && !$query->offset ? ReviewResource::own_item($product_id) : null;
        if ($own) {
            $result->items = array_merge([$own], $result->items);
            // The total leaves it out too: with 0 pages Kirki would show "Show more reviews" with nothing to load.
            $result->total = max(1, $result->total);
        }

        return $result;
    }

    public function find_item($id)
    {
        if (0 === strpos((string) $id, 'sample-')) {
            return static::samples()[(int) substr((string) $id, 7) - 1] ?? null;
        }

        return ReviewResource::find((int) $id);
    }

    /**
     * Sample reviews for the editor canvas.
     *
     * @return array[] Same shape as ReviewResource's reviews, ids 'sample-1'...
     */
    public static function samples(): array
    {
        $samples = [
            [5, __('Exactly what I needed', 'kirki-ecommerce'), __('Great quality and it arrived fast. I use it every day and it still looks new.', 'kirki-ecommerce'), 'Alex Morgan', true, true],
            [4, __('Very good', 'kirki-ecommerce'), __('Works well and feels solid. The color is a little lighter than in the photos.', 'kirki-ecommerce'), 'Sam Rivera', true, false],
            [2, __('Not for me', 'kirki-ecommerce'), __('It is smaller than I expected. Read the size guide before you order.', 'kirki-ecommerce'), 'Jordan Lee', false, false],
        ];
        $reply   = __('Thank you for your feedback!', 'kirki-ecommerce');
        $items   = [];

        foreach ($samples as $index => [$rating, $title, $content, $author, $verified, $has_reply]) {
            $created_at       = ReviewResource::days_ago(($index + 1) * 3);
            $reply_created_at = $has_reply ? ReviewResource::days_ago(($index + 1) * 2) : '';

            $items[] = [
                'id'            => 'sample-' . ($index + 1),
                'rating'        => $rating,
                'title'         => $title,
                'content'       => $content,
                'author_name'   => $author,
                'is_verified'   => $verified,
                'created_at'    => $created_at,
                'time_ago'      => ReviewResource::time_ago($created_at),
                'is_mine'       => false,
                'status'        => 'approved',
                'is_pending'    => false,
                'has_reply'     => $has_reply,
                'reply_content' => $has_reply ? $reply : '',
                'reply_author'  => $has_reply ? ReviewResource::store_name() : '',
                'reply_created_at' => $reply_created_at,
                'reply_time_ago'   => ReviewResource::time_ago($reply_created_at),
                'replies'       => [],
            ];
        }

        return $items;
    }

    /**
     * @param string $id    Filter key, also its URL key.
     * @param string $title
     * @param string $type  Wrapper type; its insert preset is assets/presets/templates/collection-filters/<type>.json.
     * @return array
     */
    protected function filter_option($id, $title, $type)
    {
        return [
            'id'     => $id,
            'title'  => $title,
            'type'   => $type,
            'preset' => KIRKI_ECOM_ELEMENTS_URL . 'assets/presets/templates/collection-filters/' . $type . '.json',
        ];
    }
}
