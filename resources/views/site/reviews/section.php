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

$config = [
    'productId'    => $product['id'],
    'pageSize'     => $data['page_size'],
    'total'        => $data['total'],
    'hasMore'      => $data['has_more'],
    'hasOwn'       => $own_review !== null,
    'reviewWindow' => [
        'products' => [$product + ['review' => null, 'purchase' => $data['purchase']]],
    ],
];
?>
<section class="kecom-reviews" id="kecom-reviews" x-data="productReviews(<?php echo esc_attr(wp_json_encode($config)); ?>)">
    <div class="kecom-container">
        <h2 class="kecom-reviews-heading"><?php esc_html_e('Customer reviews', 'kirki-ecommerce'); ?></h2>

        <div class="kecom-reviews-layout">
            <aside class="kecom-reviews-aside">
                <?php if ($count > 0) : ?>
                    <div class="kecom-reviews-overall">
                        <span class="kecom-reviews-score"><?php echo esc_html(number_format_i18n($summary['average'], 1)); ?></span>
                        <div class="kecom-reviews-overall-info">
                            <?php include_view('site.reviews.stars', ['rating' => $summary['average'], 'size' => 20]); ?>
                            <span class="kecom-review-muted">
                                <?php /* translators: %s: number of reviews */ ?>
                                <?php printf(esc_html(_n('Based on %s review', 'Based on %s reviews', $count, 'kirki-ecommerce')), esc_html(number_format_i18n($count))); ?>
                            </span>
                        </div>
                    </div>
                    <div class="kecom-reviews-bars">
                        <?php foreach ($breakdown as $rating => $rating_count) : ?>
                            <?php /* translators: 1: number of stars; 2: number of reviews */ ?>
                            <div class="kecom-reviews-bar" role="img" aria-label="<?php echo esc_attr(sprintf(__('%1$s stars: %2$s reviews', 'kirki-ecommerce'), number_format_i18n($rating), number_format_i18n($rating_count))); ?>">
                                <span aria-hidden="true"><?php echo esc_html(number_format_i18n($rating)); ?></span>
                                <span class="kecom-reviews-bar-track" aria-hidden="true"><span class="kecom-reviews-bar-fill" style="width: <?php echo esc_attr(round($rating_count / $count * 100, 1)); ?>%;"></span></span>
                                <span class="kecom-reviews-bar-count" aria-hidden="true"><?php echo esc_html(number_format_i18n($rating_count)); ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else : ?>
                    <div class="kecom-reviews-empty">
                        <span class="kecom-reviews-empty-title"><?php esc_html_e('No reviews yet', 'kirki-ecommerce'); ?></span>
                        <?php if (!$own_review) : ?>
                            <span class="kecom-review-muted"><?php esc_html_e('Be the first to review this product.', 'kirki-ecommerce'); ?></span>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <?php if ($viewer['can_review']) : ?>
                    <button type="button" class="kecom-btn kecom-btn-outline kecom-reviews-write" data-write-review x-on:click="openWindow()">
                        <?php esc_html_e('Write a review', 'kirki-ecommerce'); ?>
                    </button>
                <?php elseif ($viewer['reason'] === ReviewIneligibleReason::LOGIN_REQUIRED) : ?>
                    <a class="kecom-btn kecom-btn-outline kecom-reviews-write" href="<?php echo esc_url(Url::get_login_url(add_query_arg('write_review', 1, Url::get_product_url($product['slug'])))); ?>">
                        <?php esc_html_e('Write a review', 'kirki-ecommerce'); ?>
                    </a>
                <?php elseif (!$own_review && $open_order) : ?>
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
            </aside>

            <div class="kecom-reviews-main">
                <?php if ($own_review) : ?>
                    <?php include_view('site.reviews.item', ['review' => $own_review, 'is_own' => true]); ?>
                <?php endif; ?>

                <div x-ref="list" x-bind:aria-busy="isLoading">
                    <?php include_view('site.reviews.list', ['reviews' => $data['reviews']]); ?>
                </div>

                <?php if ($data['total'] > 0) : ?>
                    <div class="kecom-reviews-foot">
                        <span class="kecom-review-muted" aria-live="polite" x-text="showingText"></span>
                        <button type="button" class="kecom-btn kecom-btn-outline" x-show="hasMore" x-on:click="loadMore()" x-bind:disabled="isLoading" x-bind:class="{ 'kecom-btn-loading': isLoading }"<?php echo $data['has_more'] ? '' : ' x-cloak'; ?>>
                            <?php esc_html_e('Load more reviews', 'kirki-ecommerce'); ?>
                        </button>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>
<?php include_view('site.reviews.modal'); ?>
