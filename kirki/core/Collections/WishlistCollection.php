<?php

/** The visitor's wishlist as a collection source, used by the mini wishlist asset. */

namespace Kirki\EcommerceElements\Collections;

use Kirki\App\ExternalCollections\CollectionQuery;
use Kirki\App\ExternalCollections\CollectionResult;
use Kirki\EcommerceElements\Helpers\HelperFunctions;
use Kirki\EcommerceElements\Resource\WishlistResource;

defined('ABSPATH') || exit;

/**
 * Not listed (is_listed()), so it is not offered in the collection pickers or the insert panel: it
 * only lives in the mini wishlist asset, where the user edits it with the collection settings.
 *
 * Its items are products (WishlistResource::current()), so it shares the product item type, fields and
 * find_item(): product metas and bound fields read them as in a product collection.
 */
class WishlistCollection extends ProductCollection
{
    public function collection_type()
    {
        return 'kirki_ecommerce_wishlist';
    }

    public function title()
    {
        return __('Wishlist', 'kirki-ecommerce');
    }

    public function is_listed()
    {
        return false;
    }

    public function filters()
    {
        return [];
    }

    public function sorts()
    {
        return [];
    }

    /** One page of the logged-in visitor's wishlist; empty for guests. */
    public function items(CollectionQuery $query)
    {
        $products = WishlistResource::current() ?? [];

        // The editor loads collections through admin-ajax. With the editor's own wishlist empty,
        // it shows products, so the item can still be designed.
        if (empty($products) && wp_doing_ajax() && HelperFunctions::user_has_post_edit_access()) {
            return parent::items($query);
        }

        $start = $query->offset + ($query->page - 1) * $query->per_page;

        return new CollectionResult(array_slice($products, $start, $query->per_page), count($products));
    }
}
