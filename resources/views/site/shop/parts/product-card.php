<?php

/**
 * Product Card Template.
 *
 * @package Kirki\Ecommerce\Templates
 * @author Themeum <support@themeum.com>
 * @link https://themeum.com
 * @since 1.0.0
 *
 * @var array $data comes from shop.php via list.php.
 *            Each product is a ShopProductResource array.
 */

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Supports\Icon;
use Kirki\Ecommerce\App\Supports\Url;

use function Kirki\Ecommerce\Framework\include_view;

$product = $data['product'] ?? null;

if (! is_array($product) || empty($product)) {
    return;
}

$title                   = $product['title'];
$product_url             = $product['product_url'];
$image_url               = $product['image_url'];
$ribbon_text             = $product['ribbon_text'];
$ribbon_color            = $product['ribbon_color'];
$category_name           = $product['category_name'];
$display_price           = $product['display_price'];
$formatted_regular_price = $product['formatted_regular_price'];
$in_sale                 = $product['in_sale'];
$show_incl_tax           = $product['show_incl_tax'];
$out_of_stock            = $product['out_of_stock'];
$has_variants            = $product['has_variants'];
$product_id              = $product['product_id'];
$variant_id              = $product['variant_id'];
$cart_url                = $product['cart_url'];
$is_wishlisted           = $product['is_wishlisted'];
$display_context         = $data['context'] ?? null;
$review_count            = (int) ($product['review_count'] ?? 0);
?>
<div class="kecom-product-card" x-data="<?php printf('wishlist(%d, %s, \'%s\')', (int) $product_id, $is_wishlisted ? 'true' : 'false', esc_js($display_context)); ?>">
    <a href="<?php echo esc_url($product_url); ?>" class="kecom-product-card-image">
        <?php if (!empty($ribbon_text)) : ?>
            <span class="kecom-product-card-ribbon<?php echo $out_of_stock ? ' kecom-product-card-ribbon-out-of-stock' : ''; ?>" style="--kecom-ribbon-color: <?php echo esc_attr($ribbon_color); ?>;"><?php echo esc_html($ribbon_text); ?></span>
        <?php endif; ?>
        <?php if ($image_url) : ?>
            <img src="<?php echo esc_url($image_url); ?>" alt="<?php echo esc_attr($title); ?>" loading="lazy">
        <?php endif; ?>
    </a>
    <?php if (is_user_logged_in()) : ?>
    <span class="kecom-product-card-wishlist" id="<?php echo esc_attr($product_id) ?>" x-bind:class="{ 'active' : isWishlisted }" x-on:click.prevent="wishlistItem();">
        <?php Icon::render('heart'); ?>
    </span>
    <?php else : ?>
    <a href="<?php echo esc_url(Url::get_login_url()); ?>" class="kecom-product-card-wishlist">
        <?php Icon::render('heart'); ?>
    </a>
    <?php endif; ?>

    <div class="kecom-product-card-body">
        <?php if ($category_name) : ?>
            <span class="kecom-product-card-category"><?php echo esc_html($category_name); ?></span>
        <?php endif; ?>
        <a href="<?php echo esc_url($product_url); ?>" class="kecom-product-card-title"><?php echo esc_html($title); ?></a>
        <?php if ($review_count > 0) : ?>
            <span class="kecom-rating">
                <?php include_view('site.reviews.stars', ['rating' => $product['rating_average'], 'count' => $review_count]); ?>
                <span class="kecom-rating-count" aria-hidden="true">(<?php echo esc_html(number_format_i18n($review_count)); ?>)</span>
            </span>
        <?php endif; ?>
    </div>

    <div class="kecom-product-card-footer">
        <div class="kecom-product-card-price-wrapper">
            <span class="kecom-product-card-price">
                <?php echo esc_html($display_price); ?>
            </span>
            <?php if ($in_sale) : ?>
                <span class="kecom-product-card-price-discount"><?php echo esc_html($formatted_regular_price); ?></span>
            <?php endif; ?>
        </div>

        <?php if ($show_incl_tax) : ?>
            <div class="kecom-product-card-tax-info">
                <?php esc_html_e('Incl. Tax', 'kirki-ecommerce'); ?>
            </div>
        <?php endif; ?>

        <?php if ($has_variants || $out_of_stock) { ?>
            <a href="<?php echo esc_url($product_url); ?>" class="kecom-btn kecom-btn-primary kecom-btn-block kecom-product-card-add-to-cart">
                <span><?php esc_html_e('Details', 'kirki-ecommerce'); ?></span>
            </a>
        <?php } else { ?>
        <div x-data="addToCart({ variantId: <?php echo esc_attr($variant_id); ?>, cartUrl: '<?php echo esc_url($cart_url); ?>', buttonText: '<?php echo esc_html__('Add to Cart', 'kirki-ecommerce'); ?>', imageUrl: '<?php echo esc_url($image_url); ?>', containerClass: 'kecom-products-page' })">
            <button
                type="button"
                class="kecom-btn kecom-btn-primary kecom-btn-block kecom-product-card-add-to-cart"
                x-on:click="add(1)"
                x-bind:disabled="loading"
                x-bind:class="{ 'kecom-btn-loading': loading }"
            >
                <?php Icon::render('shopping-cart'); ?>
                <span x-text="buttonText"></span>
            </button>
        </div>
        <?php } ?>
    </div>
</div>
