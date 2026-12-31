<?php

/** Filter and sort wrappers: one per filter (category, brand, price, color, list) or sort. */

namespace Kirki\EcommerceElements\Renderers\Wrapper;

use Kirki\EcommerceElements\Collections\ProductCollection;
use Kirki\EcommerceElements\Renderers\Items\Base\FilterItems;
use Kirki\EcommerceElements\Renderers\Wrapper\Base\EcomWrapper;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * The wrapper keeps the filter's settings in properties.collectionFilter:
 *   { collectionId, type: 'filter'|'sort', key, overflow, limit, limitEnabled, accordion, single }
 * (collectionId: the product collection or dynamic product slider it was added from, set by Kirki's "Filter & sort").
 *
 * It passes them to its children as the `ecom_filter` render option (FilterItems::context())
 * and exposes them to kirki/src/preview/scripts/filter/filter.js as data attributes. On the product page
 * the product's id goes in the context and data-parent-id, so a filter of the product's reviews (a
 * collection of another source, e.g. ReviewCollection) can count them. A review filter with no reviews is
 * rendered hidden (data-element_hide), not left out.
 */
class FilterWrapper extends EcomWrapper
{
    public function render(array $props): string
    {
        $type     = (string) ($this->element['properties']['type'] ?? '');
        $settings = (array) ($this->element['properties']['collectionFilter'] ?? []);
        $key      = sanitize_key((string) ($settings['key'] ?? ''));
        if ('' === $key) {
            $key             = static::default_key($type);
            $settings['key'] = $key;
        }

        $filter = FilterItems::context(
            array_merge(
                $settings,
                [
                    'type'     => $type,
                    'selected' => FilterItems::selected_from_url(FilterItems::url_key($key)),
                    // The product page's product: a review filter counts that product's reviews.
                    'parentId' => $props['options']['kirki_ecommerce_product']['id'] ?? 0,
                ]
            )
        );

        $options = array_merge($props['options'] ?? [], ['ecom_filter' => $filter]);
        $html    = (string) call_user_func($props['generate_element'], $this->element, $options);
        $tags    = new WP_HTML_Tag_Processor($html);

        if (!$tags->next_tag()) {
            return $html;
        }

        $tags->set_attribute('kirki-ecom-wrapper', $type);
        if ('sort' === $type) {
            $this->dropdown($tags);
        }
        $tags->set_attribute('data-filter-key', $filter['key']);
        $tags->set_attribute('data-collection-id', (string) ($settings['collectionId'] ?? ''));
        $tags->set_attribute('data-overflow', $filter['overflow']);
        $tags->set_attribute('data-accordion', $filter['accordion'] ? 'true' : 'false');
        $tags->set_attribute('data-limit', (string) $filter['per_page']);
        // Single choice, on unless turned off: the options stay checkboxes, the script unticks the others
        // (events/handleChange.js). Radios ($filter['single']) and the price range do not need it.
        if (!$filter['single'] && 'filter-price' !== $type && ($settings['single'] ?? true)) {
            $tags->set_attribute('data-single', 'true');
        }
        if ($filter['parent_id']) {
            $tags->set_attribute('data-parent-id', (string) $filter['parent_id']);
        }

        $html = $this->toggle_load_more($tags->get_updated_html(), $filter);

        // No option has products (e.g. no product has a brand): the whole filter is left out.
        // The editor canvas keeps it, its options disabled, so it can be designed.
        if (!$filter['show_empty'] && false !== strpos($html, 'data-has-products="false"')) {
            // A review filter stays, hidden: scripts/review/review.js swaps it for the visible one after
            // the first review is sent (and back when the last one is deleted).
            return 0 === strpos($key, 'review_') ? $this->hide($html) : '';
        }

        return $html;
    }

    protected function hide(string $html): string
    {
        $tags = new WP_HTML_Tag_Processor($html);
        if ($tags->next_tag()) {
            $tags->set_attribute('data-element_hide', 'true');
        }

        return $tags->get_updated_html();
    }

    /**
     * A filter added without a key (e.g. from the shop page prebuilt) uses the first filter of its
     * type: a color or list filter the store's first attribute of that kind (the "By" setting
     * picks another one), a sort the sort. Also used by FilterController for the editor canvas.
     */
    public static function default_key(string $type): string
    {
        $collection = new ProductCollection();
        foreach (array_merge($collection->filters(), $collection->sorts()) as $filter) {
            if ($type === $filter['type']) {
                return (string) $filter['id'];
            }
        }

        return '';
    }

    /**
     * Hides the filter's "Load more" button (kirki-ecom-action="filter-load-more") unless the
     * overflow is load_more and the option list has another page. filter.js keeps it in sync.
     */
    protected function toggle_load_more(string $html, array $filter): string
    {
        $has_more = false;
        $tags     = new WP_HTML_Tag_Processor($html);

        while ($tags->next_tag()) {
            if ('true' === $tags->get_attribute('data-has-more')) {
                $has_more = true;
            }

            if ('filter-load-more' === $tags->get_attribute('kirki-ecom-action') && (!$has_more || 'load_more' !== $filter['overflow'])) {
                $tags->set_attribute('style', trim($tags->get_attribute('style') . ';display:none', ';'));
            }
        }

        return $tags->get_updated_html();
    }
}
