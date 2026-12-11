<?php

/** Product search box: kirki-ecom-action with type "product-search", "product-search-input" or "product-search-clear". */

namespace Kirki\EcommerceElements\Renderers\Actions;

use Kirki\EcommerceElements\Renderers\Actions\Base\EcomAction;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * The search box searches the product collections by the page's ?q= (ProductCollection gets it as the query's search):
 *
 *   kirki-ecom-action  type: product-search          the box; properties.collectionFilter.collectionId links a collection
 *   ├─ kirki-ecom-action  type: product-search-input  <input type="search" name="q">
 *   └─ kirki-ecom-action  type: product-search-clear  the X button, hidden while ?q= is empty
 *
 * The box also stores Kirki's search link (properties.dynamicContent.related / relatedCollection, the editor keeps it equal
 * to collectionFilter.collectionId), so Kirki keeps ?q= when it renders that collection on page load.
 * kirki/src/preview/scripts/filter/search.js applies a new search.
 */
class ProductSearchAction extends EcomAction
{
    /** The search of the page (?q=). */
    public static function search(): string
    {
        return sanitize_text_field(wp_unslash((string) ($_GET['q'] ?? ''))); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    }

    protected function decorate(WP_HTML_Tag_Processor $tags, array $options)
    {
        if ('product-search' === $this->type) {
            $tags->set_attribute('data-collection-id', (string) ($this->element['properties']['collectionFilter']['collectionId'] ?? ''));
            return;
        }

        $search = static::search();

        if ('product-search-input' === $this->type) {
            $tags->set_attribute('name', 'q');
            $tags->set_attribute('value', $search);
            return;
        }

        if ('' === $search) {
            $tags->set_attribute('data-element_hide', 'true');
        }
    }
}
