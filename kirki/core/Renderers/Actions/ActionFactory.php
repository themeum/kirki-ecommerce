<?php

/** Picks the renderer of a kirki-ecom-action element by its type. */

namespace Kirki\EcommerceElements\Renderers\Actions;

use Kirki\EcommerceElements\Renderers\Actions\Base\EcomAction;

defined('ABSPATH') || exit;

class ActionFactory
{
    public const ELEMENT_NAME = 'kirki-ecom-action';

    /**
     * properties.type => renderer. New type: add a class extending EcomAction and list it here.
     * Types not listed render with EcomAction.
     */
    protected const ACTIONS = [
        'add-to-cart'          => AddToCartAction::class,
        'remove-from-cart'     => RemoveFromCartAction::class,
        'view-cart'            => ViewCartAction::class,
        'cart-show-more'       => CartShowMoreAction::class,
        'add-to-wishlist'      => AddToWishlistAction::class,
        'remove-from-wishlist' => AddToWishlistAction::class,
        'quantity-add'         => EcomAction::class,
        'quantity-subtract'    => EcomAction::class,
        'quantity-input'       => EcomAction::class,
        'previous-image'       => GalleryArrowAction::class,
        'next-image'           => GalleryArrowAction::class,
        'filter'               => FilterAction::class,
        'price-range'          => PriceRangeAction::class,
        'price-min'            => PriceHandleAction::class,
        'price-max'            => PriceHandleAction::class,
        'sort'                 => FilterAction::class,
        'quick-view'           => QuickViewAction::class,
        'product-view-toggle'    => ProductViewToggleAction::class,
        'view-cart-link'       => LinkAction::class,
        'checkout'             => LinkAction::class,
        'continue-shopping'    => LinkAction::class,
        'view-wishlist'        => LinkAction::class,
        'login'                => LinkAction::class,
        'product-link'         => ProductLinkAction::class,
        'filter-apply'         => FilterApplyAction::class,
        'filter-clear'         => FilterClearAction::class,
        'filter-button'        => FilterButtonAction::class,
        'product-search'       => ProductSearchAction::class,
        'product-search-input' => ProductSearchAction::class,
        'product-search-clear' => ProductSearchAction::class,
        'form-submit'          => FormButtonAction::class,
        'form-cancel'          => FormButtonAction::class,
        'form-retry'           => FormButtonAction::class,
        'submit-review'        => SubmitReviewAction::class,
        'delete-review'        => DeleteReviewAction::class,
        'edit-review'          => EditReviewAction::class,
        'review-order-link'    => ReviewOrderLinkAction::class,
    ];

    public static function make(array $element): EcomAction
    {
        if (($element['name'] ?? '') !== static::ELEMENT_NAME) {
            return new EcomAction($element);
        }

        $type  = (string) ($element['properties']['type'] ?? '');
        $class = static::ACTIONS[$type] ?? EcomAction::class;

        return new $class($element);
    }
}
