<?php

/**
 * Order Review Action Template Part.
 *
 * @package Kirki\Ecommerce\Templates
 * @author Themeum <support@themeum.com>
 * @link https://themeum.com
 * @since 1.1.0
 *
 * @var array $data `review` is the review state of the order, null when the order has none; `order_number` names the order.
 */

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Supports\Icon;

$state = $data['review'] ?? null;

if (empty($state)) {
    return;
}

if (empty($state['products']) && !empty($state['updatable_products'])) :
    $window = ['products' => $state['updatable_products']];
    ?>
    <button type="button" class="kecom-btn kecom-btn-secondary kecom-btn-sm" x-data x-on:click="$dispatch('kecom-review-open', <?php echo esc_attr(wp_json_encode($window)); ?>)">
        <?php echo esc_html(_n('Update Your Review', 'Update Your Reviews', count($state['updatable_products']), 'kirki-ecommerce')); ?>
    </button>
    <?php
    return;
endif;

if (empty($state['products'])) :
    $rating = (float) ($state['rating'] ?? 0);
    $rating_text = number_format_i18n($rating, floor($rating) === $rating ? 0 : 1);
    ?>
    <span class="kecom-order-reviewed">
        <?php Icon::render('check'); ?>
        <?php esc_html_e('Reviewed', 'kirki-ecommerce'); ?>
        <span aria-hidden="true">&middot; <?php echo esc_html($rating_text); ?></span>
        <?php Icon::render('star', ['size' => 14]); ?>
        <?php /* translators: %s: rating, for example 4.5 */ ?>
        <span class="kecom-sr-only"><?php echo esc_html(sprintf(__('Rated %s out of 5', 'kirki-ecommerce'), $rating_text)); ?></span>
    </span>
    <?php
    return;
endif;

$window = ['products' => $state['products'], 'orderNumber' => $data['order_number'] ?? ''];
?>
<button type="button" class="kecom-btn kecom-btn-secondary kecom-btn-sm" data-write-review x-data x-on:click="$dispatch('kecom-review-open', <?php echo esc_attr(wp_json_encode($window)); ?>)">
    <?php esc_html_e('Write a Review', 'kirki-ecommerce'); ?>
</button>
