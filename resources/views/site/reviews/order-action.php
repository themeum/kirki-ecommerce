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

$reviewed_count = (int) $state['reviewed_count'];
$total          = $reviewed_count + count($state['products']);

if (empty($state['products']) && !empty($state['updatable_products'])) :
    $window = ['products' => $state['updatable_products']];
    ?>
    <button type="button" class="kecom-btn kecom-btn-secondary kecom-btn-sm" x-data x-on:click="$dispatch('kecom-review-open', <?php echo esc_attr(wp_json_encode($window)); ?>)">
        <?php echo esc_html(_n('Update Your Review', 'Update Your Reviews', count($state['updatable_products']), 'kirki-ecommerce')); ?>
    </button>
    <?php
    return;
endif;

if (empty($state['products'])) : ?>
    <span class="kecom-order-reviewed">
        <?php Icon::render('check'); ?>
        <?php esc_html_e('Reviewed', 'kirki-ecommerce'); ?>
    </span>
    <?php
    return;
endif;

$window = ['products' => $state['products'], 'orderNumber' => $data['order_number'] ?? ''];
?>
<button type="button" class="kecom-btn kecom-btn-secondary kecom-btn-sm" data-write-review x-data x-on:click="$dispatch('kecom-review-open', <?php echo esc_attr(wp_json_encode($window)); ?>)">
    <?php
    if ($reviewed_count > 0) {
        /* translators: 1: number of reviewed products; 2: number of products in the order */
        printf(esc_html__('Reviewed %1$s of %2$s', 'kirki-ecommerce'), esc_html(number_format_i18n($reviewed_count)), esc_html(number_format_i18n($total)));
    } else {
        esc_html_e('Write a Review', 'kirki-ecommerce');
    }
    ?>
</button>
