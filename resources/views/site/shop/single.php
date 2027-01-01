<?php

/**
 * Shop Single Page Template.
 *
 * @package Kirki\Ecommerce\Templates
 * @author Themeum <support@themeum.com>
 * @link https://themeum.com
 * @since 1.0.0
 */

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\Product\RibbonColor;
use Kirki\Ecommerce\App\Services\ListingService;
use Kirki\Ecommerce\App\Supports\Assets;
use Kirki\Ecommerce\App\Supports\Template;
use Kirki\Ecommerce\App\Supports\Icon;
use Kirki\Ecommerce\App\Supports\Tax;
use Kirki\Ecommerce\App\Supports\Url;

use function Kirki\Ecommerce\Framework\app;
use function Kirki\Ecommerce\Framework\include_view;
use function Kirki\Ecommerce\Framework\request;
use function Kirki\Ecommerce\Framework\view_data;

$product = view_data();

$media           = $product['media'] ?? [];
$product_image   = array_shift($media) ?? [];
$ribbon          = $product['ribbon'] ?? '';
$ribbon_color    = $product['ribbon_color'] ?? RibbonColor::get_default();
$attributes      = $product['attributes'] ?? [];
$additional_info = $product['additional_info'] ?? [];
$review_count    = (int) ($product['review_count'] ?? 0);

// Get variant ID from URL query param
$selected_variant_id = request()->int('variant_id', null);

// Prepare images for Alpine.js
$images = [];
if (!empty($product_image) && isset($product_image['url'])) {
    $images[] = ['id' => $product_image['id'] ?? 0, 'url' => $product_image['url']];
}
foreach ($media as $media_item) {
    $images[] = ['id' => $media_item['id'] ?? 0, 'url' => $media_item['url']];
}

?>

<?php Template::get_header();
?>

<div class="kecom-page-wrapper kecom-product-page">
    <div class="kecom-container">
        <?php
        include_view(
            'site.shop.parts.breadcrumb',
            [
                'items' => [
                    ['label' => __('Home', 'kirki-ecommerce'), 'url' => home_url('/')],
                    app(ListingService::class)->get_product_parent_link($product),
                ],
                'current' => $product['title'],
            ]
        );
        ?>
    </div>
    <div class="kecom-container">
        <div class="kecom-product-grid">
            <!-- Left: Product Images -->
            <div class="kecom-product-gallery" x-data="imageSlider({ images: kirki_ecommerce.product_images || [] })">
                <div class="kecom-product-main-image">
                    <template x-if="currentImage.url">
                        <img x-bind:src="currentImage.url" alt="<?php echo esc_attr($product['title']); ?>">
                    </template>
                    <template x-if="!currentImage.url">
                        <img src="<?php echo esc_url(Assets::get_url('images/product-fallback.webp')); ?>" alt="<?php echo esc_attr($product['title']); ?>">
                    </template>
                    <?php if (count($images) > 1) : ?>
                        <button class="kecom-product-nav-btn kecom-product-nav-prev" x-on:click="prev" aria-label="<?php esc_attr_e('Previous image', 'kirki-ecommerce'); ?>">
                            <?php Icon::render('arrow-left', array('size' => 20)); ?>
                        </button>
                        <button class="kecom-product-nav-btn kecom-product-nav-next" x-on:click="next" aria-label="<?php esc_attr_e('Next image', 'kirki-ecommerce'); ?>">
                            <?php Icon::render('arrow-right', array('size' => 20)); ?>
                        </button>
                    <?php endif; ?>
                </div>
                <?php if (count($images) > 1) : ?>
                    <div class="kecom-product-thumbnails">
                        <template x-for="(image, index) in images" x-bind:key="image.id">
                            <div class="kecom-product-thumbnail" x-bind:class="{ 'active': currentIndex === index }" x-on:click="goTo(index)">
                                <img x-bind:src="image.url" x-bind:alt="'<?php echo esc_js(__('Thumbnail', 'kirki-ecommerce')); ?> ' + (index + 1)">
                            </div>
                        </template>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Right: Product Info -->
            <div class="kecom-product-info" x-data="variantSelector({ variants: kirki_ecommerce.product_variants || []<?php if ($selected_variant_id) : ?>, selectedVariantId: <?php echo (int) $selected_variant_id; ?><?php endif; ?> })">
                <div class="kecom-product-title-and-price">
                    <?php if (! empty($ribbon)) : ?>
                        <span class="kecom-product-ribbon" style="--kecom-ribbon-color: <?php echo esc_attr($ribbon_color); ?>;"><?php echo esc_html($ribbon); ?></span>
                    <?php endif; ?>

                    <h1 class="kecom-product-title"><?php echo esc_html($product['title']); ?></h1>
                    
                    <div class="kecom-product-pricing-group">
                        <div class="kecom-product-price">
                            <span class="kecom-product-price-current" x-text="selectedVariant?.sale_price ? selectedVariant?.sale_price : selectedVariant?.price"></span>
                            <span class="kecom-product-price-original" x-show="selectedVariant?.sale_price && selectedVariant?.sale_price !== selectedVariant?.price" x-text="selectedVariant?.price"></span>
                            <span class="kecom-product-discount" x-show="selectedVariant?.discount_percentage" x-text="'<?php echo esc_js(__('Save', 'kirki-ecommerce')); ?> ' + selectedVariant?.discount_percentage + '%'"></span>
                        </div>
                        <div class="kecom-product-unit-price" x-show="Boolean(selectedVariant?.display_unit_price)" x-text="selectedVariant?.display_unit_price" x-cloak></div>
                        <?php if (Tax::should_calculate_tax() && Tax::is_tax_inclusive()) : ?>
                            <div class="kecom-product-tax-info" x-show="selectedVariant?.charge_taxes" x-cloak>
                                <?php esc_html_e('Incl. Tax', 'kirki-ecommerce'); ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <?php if ($review_count > 0) : ?>
                        <a href="#kecom-reviews" class="kecom-rating">
                            <?php include_view('site.reviews.stars', ['rating' => $product['rating_average'], 'count' => $review_count]); ?>
                            <span class="kecom-rating-average" aria-hidden="true"><?php echo esc_html(number_format_i18n($product['rating_average'], 1)); ?></span>
                            <span class="kecom-rating-count" aria-hidden="true">
                                <?php /* translators: %s: number of reviews */ ?>
                                <?php printf(esc_html(_n('(%s review)', '(%s reviews)', $review_count, 'kirki-ecommerce')), esc_html(number_format_i18n($review_count))); ?>
                            </span>
                        </a>
                    <?php endif; ?>
                </div>

                <?php if (! empty($product['description'])) : ?>
                    <p class="kecom-product-short-description">
                        <?php echo esc_html($product['short_description']); ?>
                    </p>
                <?php endif; ?>

                <!-- Variant Selection -->
                <?php if (! empty($attributes)) : ?>
                    <?php foreach ($attributes as $attribute) :
                        $attr_name = $attribute['name'] ?? '';
                        $attr_values = $attribute['values'] ?? [];
                        $is_color = strtolower($attr_name) === 'color';
                        ?>
                        <div class="kecom-product-variant-group">
                            <span class="kecom-product-variant-label"><?php echo esc_html($attr_name); ?>: <span x-text="selectedAttributes['<?php echo esc_js($attr_name); ?>']"></span></span>
                            <div class="kecom-product-variant-options">
                                <?php foreach ($attr_values as $item) : ?>
                                    <?php if ($is_color) : ?>
                                        <button 
                                            type="button"
                                            class="kecom-product-variant-color"
                                            x-bind:class="{ 'selected': isAttributeSelected('<?php echo esc_js($attr_name); ?>', '<?php echo esc_js($item['value']); ?>'), 'unavailable': !isAttributeAvailable('<?php echo esc_js($attr_name); ?>', '<?php echo esc_js($item['value']); ?>') }"
                                            x-bind:style="{ 'background-color': '<?php echo esc_js($item['color'] ?? $item['value']); ?>' }"
                                            x-bind:aria-pressed="isAttributeSelected('<?php echo esc_js($attr_name); ?>', '<?php echo esc_js($item['value']); ?>')"
                                            x-bind:aria-label="'<?php echo esc_js($attr_name . ': ' . $item['value']); ?>' + (!isAttributeAvailable('<?php echo esc_js($attr_name); ?>', '<?php echo esc_js($item['value']); ?>') ? ' (<?php echo esc_js(__('unavailable', 'kirki-ecommerce')); ?>)' : '')"
                                            x-bind:title="!isAttributeAvailable('<?php echo esc_js($attr_name); ?>', '<?php echo esc_js($item['value']); ?>') ? '<?php echo esc_js(__('Out of stock', 'kirki-ecommerce')); ?>' : null"
                                            x-on:click="selectAttribute('<?php echo esc_js($attr_name); ?>', '<?php echo esc_js($item['value']); ?>')"
                                        ></button>
                                    <?php else : ?>
                                        <button 
                                            type="button"
                                            class="kecom-product-variant-option"
                                            x-bind:class="{ 'selected': isAttributeSelected('<?php echo esc_js($attr_name); ?>', '<?php echo esc_js($item['value']); ?>'), 'unavailable': !isAttributeAvailable('<?php echo esc_js($attr_name); ?>', '<?php echo esc_js($item['value']); ?>') }"
                                            x-bind:aria-pressed="isAttributeSelected('<?php echo esc_js($attr_name); ?>', '<?php echo esc_js($item['value']); ?>')"
                                            x-bind:aria-label="'<?php echo esc_js($attr_name . ': ' . $item['value']); ?>' + (!isAttributeAvailable('<?php echo esc_js($attr_name); ?>', '<?php echo esc_js($item['value']); ?>') ? ' (<?php echo esc_js(__('unavailable', 'kirki-ecommerce')); ?>)' : '')"
                                            x-bind:title="!isAttributeAvailable('<?php echo esc_js($attr_name); ?>', '<?php echo esc_js($item['value']); ?>') ? '<?php echo esc_js(__('Out of stock', 'kirki-ecommerce')); ?>' : null"
                                            x-on:click="selectAttribute('<?php echo esc_js($attr_name); ?>', '<?php echo esc_js($item['value']); ?>')"
                                            x-text="'<?php echo esc_js($item['value']); ?>'"
                                        ></button>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>

                <!-- Quantity -->
                <div class="kecom-product-variant-group">
                    <span class="kecom-product-variant-label"><?php esc_html_e('Quantity', 'kirki-ecommerce'); ?></span>
                    <div
                        x-data="quantitySelector({
                            min: 1,
                            max: () => maxQuantity,
                            initial: 1
                        })"
                        class="kecom-quantity"
                        id="product-quantity"
                    >
                        <button
                            class="kecom-quantity-btn"
                            type="button"
                            aria-label="<?php esc_attr_e('Decrease', 'kirki-ecommerce'); ?>"
                            x-bind:disabled="!selectedVariant?.available || isMin"
                            x-on:click="decrement"
                        >
                            <?php Icon::render('minus'); ?>
                        </button>

                        <input
                            class="kecom-quantity-input"
                            type="number"
                            x-bind:value="quantity"
                            x-on:change="handleBlur($el)"
                            onwheel="this.blur()"
                            min="1"
                            x-bind:max="max"
                            x-bind:disabled="!selectedVariant?.available"
                            aria-label="<?php esc_attr_e('Quantity', 'kirki-ecommerce'); ?>"
                            id="quantity-input"
                        >

                        <button
                            class="kecom-quantity-btn"
                            type="button"
                            aria-label="<?php esc_attr_e('Increase', 'kirki-ecommerce'); ?>"
                            x-bind:disabled="!selectedVariant?.available || isMax"
                            x-on:click="increment"
                        >
                            <?php Icon::render('plus'); ?>
                        </button>
                    </div>
                </div>

                <!-- Add to Cart Button -->
                <div class="kecom-product-info-button-group" x-data="wishlist(<?php echo (int) ($product['id'] ?? 0); ?>, kirki_ecommerce.is_wishlisted || false)">
                    <div x-data="addToCart({ variantId: selectedVariantId, cartUrl: '<?php echo esc_url(Url::get_cart_url()); ?>', watchVariantId: () => selectedVariantId, imageUrl: selectedVariant?.image || '<?php echo esc_url(Assets::get_url('images/product-fallback.webp')); ?>', containerClass: 'kecom-product-page' })" x-init="$watch('selectedVariant?.image', (val) => {
                    imageUrl = val || '<?php echo esc_url(Assets::get_url('images/product-fallback.webp')); ?>';
                })">
                        <button type="button" class="kecom-btn kecom-btn-primary kecom-btn-block kecom-btn-lg" x-on:click="add(document.getElementById('quantity-input')?.value || 1)" x-bind:disabled="!selectedVariant?.available || !hasMatchingVariant || loading" x-bind:class="{ 'kecom-btn-loading': loading }">
                            <?php Icon::render('shopping-cart'); ?>
                            <span x-text="selectedVariant?.available && hasMatchingVariant ? buttonText : '<?php echo esc_js(__('Out of Stock', 'kirki-ecommerce')); ?>'"></span>
                        </button>
                    </div>
                    <a class="kecom-btn kecom-btn-block kecom-btn-outline kecom-product-wishlist" href="<?php echo is_user_logged_in() ? '#' : esc_url(Url::get_login_url()) ?>" x-on:click="wishlistItem(selectedVariantId)" x-bind:class="{ 'active': isWishlisted }">
                        <?php Icon::render('heart'); ?>
                        <?php esc_html_e('Add to Wishlist', 'kirki-ecommerce'); ?>
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Bottom: Tabs -->
    <div class="kecom-product-information">
        <div class="kecom-container">
            <div class="kecom-product-tabs" x-data="tabs({ activeTab: 'description' })">
                <div class="kecom-product-tab-header">
                    <button class="kecom-product-tab-btn" x-bind:class="{ 'active': activeTab === 'description' }" x-on:click="activeTab = 'description'"><?php esc_html_e('Description', 'kirki-ecommerce'); ?></button>
                    <?php if (count($additional_info) > 0) : ?>
                        <?php foreach ($additional_info as $index => $info) : ?>
                            <button class="kecom-product-tab-btn" x-bind:class="{ 'active': activeTab === 'info-<?php echo esc_attr($index); ?>' }" x-on:click="activeTab = 'info-<?php echo esc_attr($index); ?>'"><?php echo esc_html($info['title']); ?></button>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                
                <div class="kecom-product-tab-content" x-bind:class="{ 'active': activeTab === 'description' }">
                    <?php echo wp_kses_post($product['description'] ?? ''); ?>
                </div>

                <?php foreach ($additional_info as $index => $info) : ?>
                    <div class="kecom-product-tab-content" x-bind:class="{ 'active': activeTab === 'info-<?php echo esc_attr($index); ?>' }">
                        <?php echo esc_html($info['description']); ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <?php if (!empty($product['reviews_section'])) : ?>
        <?php include_view('site.reviews.section', $product['reviews_section']); ?>
    <?php endif; ?>
</div>

<?php Template::get_footer(); ?>