<?php

/** Picks the renderer of a kirki-ecom-wrapper element by its asset ID. */

namespace Kirki\EcommerceElements\Renderers\Wrapper;

use Kirki\EcommerceElements\Renderers\Wrapper\Base\EcomWrapper;

defined('ABSPATH') || exit;

class WrapperFactory
{
    public const ELEMENT_NAME = 'kirki-ecom-wrapper';

    /** Asset IDs (or, without one, properties.type) => renderer. */
    protected const WRAPPERS = [
        'floating-cart'            => FloatingCartWrapper::class,
        'cart-wrapper'             => CartWrapper::class,
        'currency-dropdown'        => CurrencyDropdownWrapper::class,
        'price-with-currency'      => PriceWithCurrencyWrapper::class,
        'mini-cart-overlay'        => MiniCartOverlayWrapper::class,
        'cart-success-toast'       => CartSuccessToastWrapper::class,
        'cart-success-banner'      => CartSuccessBannerWrapper::class,
        'cart-success-response'    => CartSuccessResponseWrapper::class,
        'cart-fail-toast'          => CartFailToastWrapper::class,
        'cart-fail-banner'         => CartFailBannerWrapper::class,
        'cart-fail-response'       => CartFailBannerWrapper::class,
        'quick-view-side-panel'    => QuickViewSidePanelWrapper::class,
        'quick-view-popup'         => QuickViewPopupWrapper::class,
        'quick-view-bottom-drawer' => QuickViewBottomDrawerWrapper::class,
        'quick-view-card-overlay'  => QuickViewCardOverlayWrapper::class,
        'wishlist-success-banner'  => WishlistSuccessBannerWrapper::class,
        'wishlist-fail-banner'     => WishlistFailBannerWrapper::class,
        'wishlist-success-toast'   => WishlistSuccessToastWrapper::class,
        'wishlist-fail-toast'      => WishlistFailToastWrapper::class,
        'mini-wishlist'            => MiniWishlistWrapper::class,
        'login-prompt-overlay'     => LoginPromptOverlayWrapper::class,
        'delete-review'            => EcomWrapper::class,
        'review-form-popup'        => ReviewFormPopupWrapper::class,
        'rating'                   => RatingWrapper::class,
        'rating-count'             => RatingCountWrapper::class,
        'filter-category'          => FilterWrapper::class,
        'filter-brand'             => FilterWrapper::class,
        'filter-color'             => FilterWrapper::class,
        'filter-list'              => FilterWrapper::class,
        'filter-price'             => FilterWrapper::class,
        'filter-rating'            => FilterWrapper::class,
        'sort'                     => FilterWrapper::class,
        'filter-panel'             => FilterPanelWrapper::class,
        'filter-selected-group'    => FilterSelectedGroupWrapper::class,
        'customer-contact-info'    => EcomWrapper::class,
        'related-products'         => EcomWrapper::class,
        'free-shipping'            => EcomWrapper::class,
    ];

    public static function make(array $element): EcomWrapper
    {
        if (($element['name'] ?? '') !== static::ELEMENT_NAME) {
            return new EcomWrapper($element);
        }

        $asset_id = (string) ($element['properties']['assetId'] ?? $element['properties']['type'] ?? '');
        $class    = static::WRAPPERS[$asset_id] ?? EcomWrapper::class;

        return new $class($element);
    }
}