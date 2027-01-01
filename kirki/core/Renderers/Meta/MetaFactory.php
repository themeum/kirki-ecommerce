<?php

/** Picks the renderer of a kirki-ecom-meta element by its type. */

namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;

defined('ABSPATH') || exit;

class MetaFactory
{
    public const ELEMENT_NAME = 'kirki-ecom-meta';

    protected const META = [
        'category-title'  => CategoryTitleMeta::class,
        'product-title'   => ProductTitleMeta::class,
        'gallery-main-product-image' => GalleryMainImageMeta::class,
        'gallery-indicator' => GalleryIndicatorMeta::class,
        'variant-name'    => VariantNameMeta::class,
        'variant-value'   => VariantValueMeta::class,
        'variant-selected-value' => VariantValueMeta::class,
        'currency-symbol' => CurrencyMeta::class,
        'regular-price'   => RegularPriceMeta::class,
        'regular-price-amount' => RegularPriceMeta::class,
        'sale-price'      => SalePriceMeta::class,
        'sale-price-amount' => SalePriceMeta::class,
        'discount-amount' => DiscountAmountMeta::class,
        'cart-item-price' => CartItemPriceMeta::class,
        'cart-item-price-amount' => CartPriceAmountMeta::class,
        'cart-subtotal'   => CartSubtotalMeta::class,
        'cart-subtotal-amount' => CartPriceAmountMeta::class,
        'cart-total'      => CartTotalMeta::class,
        'cart-total-amount' => CartPriceAmountMeta::class,
        'cart-count'         => CartCountMeta::class,
        'cart-item-quantity' => CartItemQuantityMeta::class,
        'cart-item-variant'  => CartItemVariantMeta::class,
        'cart-currency'      => CurrencyMeta::class,
        'currency-code'      => CurrencyMeta::class,
        'currency-name'      => CurrencyMeta::class,
        'currency-flag'      => CurrencyMeta::class,
        'currency-sublabel'  => CurrencyMeta::class,
        'cart-hidden-count'  => CartHiddenCountMeta::class,
        'free-shipping-remaining' => FreeShippingRemainingMeta::class,
        'free-shipping-threshold' => FreeShippingThresholdMeta::class,
        'free-shipping-progress'  => FreeShippingProgressMeta::class,
        'wishlist-count'     => WishlistCountMeta::class,
        'product-image'      => ProductImageMeta::class,
        'shipping-price'  => ShippingPriceMeta::class,
        'shipping-price-amount' => CartPriceAmountMeta::class,
        'tax-price'       => TaxPriceMeta::class,
        'tax-price-amount' => CartPriceAmountMeta::class,
        'rating'          => RatingMeta::class,
        'rating-average'  => RatingAverageMeta::class,
        'rating-count'    => RatingCountMeta::class,
        'rating-percent'  => RatingPercentMeta::class,
        'count-label'     => CountLabelMeta::class,
        'description'     => DescriptionMeta::class,
        'quantity-info'   => QuantityInfoMeta::class,
        'ribbon'          => RibbonMeta::class,
        'brand-title'     => BrandTitleMeta::class,
        'filter-title'    => FilterTitleMeta::class,
        'filter-count'    => FilterCountMeta::class,
        'filter-name'     => FilterNameMeta::class,
        'filter-active-count'   => FilterSummaryMeta::class,
        'filter-selected-count' => FilterSummaryMeta::class,
        'filter-result-count'   => FilterSummaryMeta::class,
        'sort-label'      => SortLabelMeta::class,
        'price-min'       => PriceRangeMeta::class,
        'price-min-amount' => PriceRangeMeta::class,
        'price-max'       => PriceRangeMeta::class,
        'price-max-amount' => PriceRangeMeta::class,
        'overlay'         => OverlayMeta::class,
        'popup-error'     => FieldMeta::class,
        'field-error'     => FieldMeta::class,
        'field-count'     => FieldMeta::class,
        'rating-label'    => FieldMeta::class,
        'form-message'    => FieldMeta::class,
        'form-button-label' => FormButtonLabelMeta::class,
        'review-notice'   => ReviewNoticeMeta::class,
        'review-order'    => ReviewOrderMeta::class,
    ];

    public static function make(array $element): EcomMeta
    {
        if (($element['name'] ?? '') !== static::ELEMENT_NAME) {
            return new EcomMeta($element);
        }

        $type  = (string) ($element['properties']['type'] ?? '');
        $class = static::META[$type] ?? EcomMeta::class;

        return new $class($element);
    }
}
