<?php

/**
 * Customer Reviews Section Template Part.
 *
 * @package Kirki\Ecommerce\Templates
 * @author Themeum <support@themeum.com>
 * @link https://themeum.com
 * @since 1.1.0
 *
 * @var array $data The result of ReviewService::storefront_section().
 */

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\Review\ReviewIneligibleReason;
use Kirki\Ecommerce\App\Supports\Icon;
use Kirki\Ecommerce\App\Supports\Url;

use function Kirki\Ecommerce\Framework\include_view;

$product    = $data['product'];
$summary    = $data['summary'];
$viewer     = $data['viewer'];
$own_review = $data['own_review'];
$open_order = $data['open_order'];
$count      = (int) $summary['count'];
$breakdown  = $summary['breakdown'];

$filters = [
    'all'      => [__('All', 'kirki-ecommerce'), $count],
    'verified' => [__('Verified', 'kirki-ecommerce'), $summary['verified_count']],
    'five'     => [__('5 stars', 'kirki-ecommerce'), $breakdown[5]],
    'critical' => [__('Critical', 'kirki-ecommerce'), $breakdown[1] + $breakdown[2]],
];

$config = [
    'productId'    => $product['id'],
    'pageSize'     => $data['page_size'],
    'total'        => $data['total'],
    'hasMore'      => $data['has_more'],
    'hasOwn'       => $own_review !== null,
    'reviewWindow' => [
        'products' => [$product + ['review' => $own_review ? array_intersect_key($own_review, array_flip(['id', 'rating', 'title', 'content'])) : null]],
    ],
];
?>
<section class="kecom-reviews" id="kecom-reviews" x-data="productReviews(<?php echo esc_attr(wp_json_encode($config)); ?>)">
    <div class="kecom-container">
        <div class="kecom-reviews-head">
            <h2 class="kecom-reviews-heading">
                <?php esc_html_e('Customer Reviews', 'kirki-ecommerce'); ?>
                <?php if ($count > 0) : ?>
                    <span class="kecom-review-muted">(<?php echo esc_html(number_format_i18n($count)); ?>)</span>
                <?php endif; ?>
            </h2>

            <?php if ($viewer['can_review']) : ?>
                <button type="button" class="kecom-btn kecom-btn-primary kecom-btn-sm" data-write-review x-on:click="openWindow()">
                    <?php Icon::render('pen-line'); ?>
                    <?php esc_html_e('Write a Review', 'kirki-ecommerce'); ?>
                </button>
            <?php elseif ($viewer['reason'] === ReviewIneligibleReason::LOGIN_REQUIRED) : ?>
                <a class="kecom-btn kecom-btn-primary kecom-btn-sm" href="<?php echo esc_url(Url::get_login_url(add_query_arg('write_review', 1, Url::get_product_url($product['slug'])))); ?>">
                    <?php Icon::render('pen-line'); ?>
                    <?php esc_html_e('Write a Review', 'kirki-ecommerce'); ?>
                </a>
            <?php elseif ($own_review) : ?>
                <button type="button" class="kecom-btn kecom-btn-primary kecom-btn-sm" x-on:click="openWindow()">
                    <?php Icon::render('pen-line'); ?>
                    <?php esc_html_e('Edit Your Review', 'kirki-ecommerce'); ?>
                </button>
            <?php elseif ($open_order) : ?>
                <p class="kecom-reviews-note">
                    <?php Icon::render('info'); ?>
                    <span>
                        <?php esc_html_e('You can review this once your order is delivered.', 'kirki-ecommerce'); ?>
                        <a href="<?php echo esc_url(Url::get_account_url('orders/' . $open_order['uuid'])); ?>">
                            <?php /* translators: %s: order number */ ?>
                            <?php printf(esc_html__('Track order %s', 'kirki-ecommerce'), esc_html($open_order['order_number'])); ?>
                        </a>
                    </span>
                </p>
            <?php endif; ?>
        </div>

        <?php if ($count > 0) : ?>
            <div class="kecom-reviews-summary">
                <div class="kecom-reviews-overall">
                    <div class="kecom-reviews-score">
                        <strong><?php echo esc_html(number_format_i18n($summary['average'], 1)); ?></strong>
                        <span class="kecom-review-muted">/ 5</span>
                    </div>
                    <?php include_view('site.reviews.stars', ['rating' => $summary['average'], 'size' => 20]); ?>
                    <span class="kecom-review-muted">
                        <?php /* translators: %s: number of reviews */ ?>
                        <?php printf(esc_html(_n('Based on %s review', 'Based on %s reviews', $count, 'kirki-ecommerce')), esc_html(number_format_i18n($count))); ?>
                    </span>
                </div>
                <div class="kecom-reviews-bars">
                    <?php foreach ($breakdown as $rating => $rating_count) : ?>
                        <?php /* translators: 1: number of stars; 2: number of reviews */ ?>
                        <button type="button" class="kecom-reviews-bar" aria-label="<?php echo esc_attr(sprintf(__('%1$s stars: %2$s reviews', 'kirki-ecommerce'), number_format_i18n($rating), number_format_i18n($rating_count))); ?>" x-on:click="setFilter('<?php echo (int) $rating; ?>')" x-bind:aria-pressed="filter === '<?php echo (int) $rating; ?>'">
                            <span><?php echo esc_html(number_format_i18n($rating)); ?></span>
                            <?php Icon::render('star', ['size' => 14]); ?>
                            <span class="kecom-reviews-bar-track"><span class="kecom-reviews-bar-fill" style="width: <?php echo esc_attr(round($rating_count / $count * 100, 1)); ?>%;"></span></span>
                            <span class="kecom-reviews-bar-count"><?php echo esc_html(number_format_i18n($rating_count)); ?></span>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="kecom-reviews-toolbar">
                <div class="kecom-reviews-filters" role="group" aria-label="<?php esc_attr_e('Filter reviews', 'kirki-ecommerce'); ?>">
                    <?php foreach ($filters as $key => [$label, $filter_count]) : ?>
                        <?php if ($key === 'all' || $filter_count > 0) : ?>
                            <button type="button" class="kecom-btn kecom-btn-outline kecom-btn-sm" x-on:click="setFilter('<?php echo esc_js($key); ?>')" x-bind:aria-pressed="filter === '<?php echo esc_js($key); ?>'">
                                <?php echo esc_html($label); ?> (<?php echo esc_html(number_format_i18n($filter_count)); ?>)
                            </button>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
                <select class="kecom-select kecom-reviews-sort" aria-label="<?php esc_attr_e('Sort reviews', 'kirki-ecommerce'); ?>" x-bind:value="sort" x-on:change="setSort($el.value)">
                    <option value="recent"><?php esc_html_e('Most recent', 'kirki-ecommerce'); ?></option>
                    <option value="highest"><?php esc_html_e('Highest rated', 'kirki-ecommerce'); ?></option>
                    <option value="lowest"><?php esc_html_e('Lowest rated', 'kirki-ecommerce'); ?></option>
                </select>
            </div>
        <?php endif; ?>

        <?php if ($own_review) : ?>
            <?php include_view('site.reviews.item', ['review' => $own_review, 'is_own' => true]); ?>
        <?php endif; ?>

        <div x-ref="list" x-bind:aria-busy="isLoading">
            <?php include_view('site.reviews.list', ['reviews' => $data['reviews']]); ?>
        </div>

        <?php if ($count > 0) : ?>
            <p class="kecom-reviews-empty" x-show="total === 0 && filter !== 'all'" x-cloak><?php esc_html_e('No reviews match this filter yet.', 'kirki-ecommerce'); ?></p>
            <div class="kecom-reviews-foot" x-show="total > 0">
                <button type="button" class="kecom-btn kecom-btn-outline" x-show="hasMore" x-on:click="loadMore()" x-bind:disabled="isLoading" x-bind:class="{ 'kecom-btn-loading': isLoading }"<?php echo $data['has_more'] ? '' : ' x-cloak'; ?>>
                    <?php esc_html_e('Load more reviews', 'kirki-ecommerce'); ?>
                </button>
                <span class="kecom-review-muted" aria-live="polite" x-text="showingText"></span>
            </div>
        <?php elseif (!$own_review) : ?>
            <p class="kecom-reviews-empty"><?php esc_html_e('No reviews yet', 'kirki-ecommerce'); ?></p>
        <?php endif; ?>
    </div>

    <?php if ($own_review) : ?>
        <dialog class="kecom-modal-content kecom-modal-content-sm kecom-review-dialog" x-ref="deleteDialog" aria-labelledby="kecom-review-delete-title" x-on:click.self="$el.close()">
            <div class="kecom-modal-header">
                <h2 class="kecom-modal-header-title" id="kecom-review-delete-title"><?php esc_html_e('Delete review', 'kirki-ecommerce'); ?></h2>
            </div>
            <div class="kecom-modal-body">
                <p><?php esc_html_e('Delete your review of this product? You cannot undo this. You can write a new review later.', 'kirki-ecommerce'); ?></p>
                <p class="kecom-field-error" role="alert" x-show="deleteError" x-text="deleteError" x-cloak></p>
            </div>
            <div class="kecom-modal-footer">
                <button type="button" class="kecom-btn kecom-btn-outline" x-on:click="$refs.deleteDialog.close()"><?php esc_html_e('Cancel', 'kirki-ecommerce'); ?></button>
                <button type="button" class="kecom-btn kecom-btn-destructive" x-on:click="deleteReview()" x-bind:disabled="isDeleting" x-bind:class="{ 'kecom-btn-loading': isDeleting }"><?php esc_html_e('Delete', 'kirki-ecommerce'); ?></button>
            </div>
        </dialog>
    <?php endif; ?>
</section>
<?php include_view('site.reviews.modal'); ?>
