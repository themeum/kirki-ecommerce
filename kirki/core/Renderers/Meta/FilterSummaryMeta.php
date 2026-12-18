<?php

/** Counts of the picked filters: all of them, one filter's, and the products they leave. */

namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Collections\ProductCollection;
use Kirki\EcommerceElements\Renderers\Items\Base\FilterItems;
use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;

defined('ABSPATH') || exit;

/**
 * Types, from the page URL (?filter[color]=2,3&filter[size]=31):
 *   filter-active-count   picked values of every filter, 3 ("Filters (3)");
 *   filter-selected-count picked values of one filter, 2 for color ("Color · 2"): the filter it sits in,
 *                         or properties.filterKey (e.g. on a tab), kept in data-filter-key;
 *   filter-result-count   products they leave ("Show 24 results").
 *
 * Ecommerce/src/preview/scripts/filter/summary.js updates them after every change, inside a filter
 * panel with the panel's filters and its picks not applied yet.
 */
class FilterSummaryMeta extends EcomMeta
{
    public function render(array $props): string
    {
        if ('filter-active-count' === $this->type) {
            $parent_id = $this->element['parentId'] ?? '';
            while ($parent_id && isset($props['elements'][$parent_id])) {
                $parent = $props['elements'][$parent_id];
                if ('filters-button' === ($parent['properties']['type'] ?? '')) {
                    $key = sanitize_key((string) ($parent['properties']['filterKey'] ?? ''));
                    if ('' !== $key) {
                        $this->type = 'filter-selected-count';
                        $this->element['properties']['filterKey'] = $key;
                    }
                    break;
                }
                $parent_id = $parent['parentId'] ?? '';
            }
        }

        $html = parent::render($props);
        if ('filter-selected-count' !== $this->type) {
            return $html;
        }

        $tags = new \WP_HTML_Tag_Processor($html);
        if ($tags->next_tag()) {
            $tags->set_attribute('data-filter-key', $this->key($props['options'] ?? []));
        }

        return $tags->get_updated_html();
    }

    protected function value(array $options): ?string
    {
        $picked = FilterItems::picked_from_url();

        if ('filter-result-count' === $this->type) {
            $search = sanitize_text_field(wp_unslash((string) ($_GET['q'] ?? ''))); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            return (string) (new ProductCollection())->count($picked, $search);
        }

        if ('filter-selected-count' === $this->type) {
            return (string) count($picked[$this->key($options)] ?? []);
        }

        return (string) array_sum(array_map('count', $picked));
    }

    /** The filter key of a filter-selected-count. */
    protected function key(array $options): string
    {
        $key = $options['ecom_filter']['key'] ?? $this->element['properties']['filterKey'] ?? '';

        return sanitize_key((string) $key);
    }
}
