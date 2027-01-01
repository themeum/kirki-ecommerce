<?php

/** Base renderer of the option list of a filter or sort wrapper. */

namespace Kirki\EcommerceElements\Renderers\Items\Base;

use Kirki\EcommerceElements\Asset;
use Kirki\EcommerceElements\Renderers\Item\ItemFactory;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * A kirki-ecom-items inside a filter wrapper (FilterWrapper). Its only child is an `instance`
 * of the item asset (e.g. filter-category-item). That asset is rendered once per option through
 * ItemFactory / FilterItem, so each option carries a proper kirki-ecom-item="<type>" attribute:
 *
 * - assetState: 'checked' ('active' for sorts) when the option is selected, 'disabled' when it
 *   has no products, 'default' otherwise. On the frontend options without products are left out
 *   (with_products()); the editor canvas shows all of them (show_empty: the option list asks with
 *   showEmpty, a library instance is rendered by the library preview) so it shows every state. The
 *   asset's `states` root shows the matching state child;
 * - ecom_filter: the filter context, see context();
 * - ecom_filter_option: the option (id, title, count, color?, children?), also under
 *   item_type() so the existing title metas (category-title, brand-title) work.
 *
 * Options with children (subcategories) render the same asset again inside the item's
 * kirki-ecom-items of type "filter-children" (FilterChildrenItems leaves a marker there).
 * Elements with the attribute data-filter-toggle are hidden unless the filter has accordion
 * on and the option has children.
 *
 * A subclass only lists the options: options().
 */
abstract class FilterItems extends EcomItems
{
    /** Left by FilterChildrenItems where the sub options go. */
    public const CHILDREN_MARKER = '<!--kirki-filter-children-->';

    /** Options shown per page when the filter has no limit. */
    protected const MAX_PER_PAGE = 100;

    /** Wrapper types whose options are radios: one picked value at a time. */
    protected const SINGLE_CHOICE_TYPES = ['sort', 'filter-rating'];

    /**
     * All options of the filter, nested ones under 'children'.
     *
     * @param array $filter Filter context, see context().
     * @return array[] [['id' => '3', 'title' => 'Shoes', 'count' => 4, 'children' => [...]], ...]
     */
    abstract protected function options(array $filter): array;

    /**
     * Whether the option shows its checked (active) state. Price never does: its asset has only
     * a default state (see FilterPriceItems).
     */
    protected function is_selected(array $option, array $filter): bool
    {
        return in_array((string) $option['id'], $filter['selected'], true);
    }

    /**
     * Whether any option has products. FilterWrapper hides the whole filter when none has
     * (e.g. no product has a brand). An option without a count (stock, sorts) counts as having
     * products. Price overrides it.
     *
     * @param array[] $options All options, see options().
     */
    protected function has_products(array $options): bool
    {
        foreach ($options as $option) {
            if (!isset($option['count']) || (int) $option['count'] > 0 || $this->has_products($option['children'] ?? [])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Leaves out the options that have no products: a count of 0 and no sub option (at any depth)
     * with products, e.g. a parent category is kept for a subcategory that has products. Options
     * without a count (stock, sorts, price) are always kept.
     *
     * @param array[] $options See options().
     * @return array[]
     */
    protected function with_products(array $options): array
    {
        $kept = [];

        foreach ($options as $option) {
            if (isset($option['children'])) {
                $option['children'] = $this->with_products($option['children']);
            }

            if (!isset($option['count']) || (int) $option['count'] > 0 || !empty($option['children'])) {
                $kept[] = $option;
            }
        }

        return $kept;
    }

    /**
     * Render option key the option is also passed under, for metas that read their own key.
     */
    protected function item_type(): string
    {
        return 'kirki_ecommerce_filter_option';
    }

    public function render(array $props): string
    {
        $options   = $props['options'] ?? [];
        $filter    = $options['ecom_filter'] ?? static::context([]);
        $reference = $this->item_reference($props['elements'] ?? []);

        $html = (string) call_user_func($props['generate_element'], $this->element, $options);

        $list = $reference ? $this->render_page($reference, $filter, 1, true) : ['html' => '', 'has_more' => false, 'has_products' => true];

        $tags = new WP_HTML_Tag_Processor($html);
        if ($tags->next_tag()) {
            $tags->set_attribute('kirki-ecom-items', $this->type);
            $tags->set_attribute('data-page', '1');
            $tags->set_attribute('data-has-more', $list['has_more'] ? 'true' : 'false');
            $tags->set_attribute('data-has-products', $list['has_products'] ? 'true' : 'false');
            if ($reference) {
                $tags->set_attribute('data-asset-id', (string) $reference['assetId']);
                $tags->set_attribute('data-asset-variant-id', (string) ($reference['assetVariantId'] ?? ''));
            }
            $html = $tags->get_updated_html();
        }

        // The instance child rendered once as is; the option list replaces it.
        return $this->replace_inner_html($html, $list['html']);
    }

    /**
     * One page of top-level options, each with its sub options. Used by render() and by
     * GET /filters/render and POST /filters/render-batch (load more, re-render after a change, the editor canvas).
     *
     * @param array $reference  The item asset: library, sourceId, assetId, assetVariantId.
     * @param array $filter     Filter context, see context().
     * @param int   $page       1-based.
     * @param bool  $with_style Add the asset's styles (once per page load).
     * @return array ['html' => string, 'has_more' => bool, 'has_products' => bool]
     */
    public function render_page(array $reference, array $filter, int $page, bool $with_style): array
    {
        $all      = $filter['show_empty'] ? $this->options($filter) : $this->with_products($this->options($filter));
        $per_page = $filter['per_page'];
        $options  = array_slice($all, (max(1, $page) - 1) * $per_page, $per_page);
        $html     = '';

        foreach ($options as $option) {
            $html      .= $this->render_option($reference, $filter, $option, $with_style);
            $with_style = false;
        }

        return [
            'html'         => $html,
            'has_more'     => count($all) > $page * $per_page,
            'has_products' => $this->has_products($all),
        ];
    }

    /**
     * @return string The item asset for this option, rendered through ItemFactory / FilterItem,
     *                so the outer tag carries kirki-ecom-item="<type>". Sub options go inside.
     */
    protected function render_option(array $reference, array $filter, array $option, bool $with_style): string
    {
        $children = $option['children'] ?? [];
        $selected = $this->is_selected($option, $filter);
        $disabled = isset($option['count']) && 0 === (int) $option['count'] && empty($children);
        $picked   = 'sort' === $filter['type'] ? 'active' : 'checked';

        // Build a synthetic kirki-ecom-item element and route it through ItemFactory::make(),
        // which stamps kirki-ecom-item="<type>" on the outer tag for DOM visibility.
        $item_element = [
            'name'       => 'kirki-ecom-item',
            'properties' => ['type' => $filter['type']],
        ];

        $html = ItemFactory::make($item_element)->render(
            [
                'options' => [
                    'reference'          => $reference,
                    'with_style'         => $with_style,
                    'assetState'         => $selected ? $picked : ($disabled ? 'disabled' : 'default'),
                    'ecom_filter'        => $filter,
                    'ecom_filter_option' => $option,
                    $this->item_type()   => $option,
                ],
            ]
        );

        // Before the sub options go in, so only this option's own toggle and slot are touched.
        $tags = new WP_HTML_Tag_Processor($html);
        while ($tags->next_tag()) {
            $is_toggle = null !== $tags->get_attribute('data-filter-toggle');
            $is_slot   = 'filter-children' === $tags->get_attribute('kirki-ecom-items');

            if (($is_toggle && (!$filter['accordion'] || empty($children))) || ($is_slot && empty($children))) {
                $tags->set_attribute('style', trim($tags->get_attribute('style') . ';display:none', ';'));
            }
            if ($is_toggle) {
                $tags->set_attribute('aria-expanded', 'true');
            }
        }
        $html = $tags->get_updated_html();

        $children_html = '';
        foreach ($children as $child) {
            $children_html .= $this->render_option($reference, $filter, $child, false);
        }

        $marker = strpos($html, static::CHILDREN_MARKER);
        if (false === $marker) {
            return $html . $children_html;
        }

        return substr_replace($html, $children_html, $marker, strlen(static::CHILDREN_MARKER));
    }

    /**
     * The item asset referenced by this element's `instance` child.
     *
     * @param array $elements All elements of the page, by id.
     * @return array|null
     */
    protected function item_reference(array $elements)
    {
        foreach ($this->element['children'] ?? [] as $child_id) {
            $child = $elements[$child_id] ?? [];

            if ('instance' === ($child['name'] ?? '') && !empty($child['properties']['assetId'])) {
                return static::reference($child['properties']);
            }
        }

        return null;
    }

    /**
     * An ecommerce library reference, from an instance's properties or a request.
     *
     * @param array $values assetId, assetVariantId.
     * @return array
     */
    public static function reference(array $values): array
    {
        return [
            'library'        => 'ecommerce',
            'sourceId'       => 'kirki-ecommerce',
            'assetId'        => sanitize_key((string) ($values['assetId'] ?? '')),
            'assetVariantId' => sanitize_key((string) ($values['assetVariantId'] ?? '')),
        ];
    }

    /**
     * The filter context passed to its items, options and actions.
     *
     * @param array $settings The wrapper's properties.collectionFilter plus 'type' and 'selected'.
     * @return array {
     *     @type string   $type      Wrapper type, e.g. 'filter-category', 'sort'.
     *     @type string   $key       Filter key, also the URL key: ?filter[<key>]=1,2.
     *     @type string[] $selected  Picked option ids.
     *     @type bool     $accordion Show the toggles of options with children.
     *     @type int      $per_page  Options per page.
     *     @type string   $overflow  'load_more' or 'infinite_scroll'.
     *     @type bool     $show_empty Keep options and filters without products (editor canvas only).
     *     @type array    $picked    Picked values of every filter, key => ids (filter-chips only), see picked().
     *     @type bool     $single    One picked value at a time (radios): SINGLE_CHOICE_TYPES and the review filter.
     *     @type int      $parent_id The item the filter is shown on, e.g. the product of a review filter
     *                               (FilterWrapper data-parent-id); 0 when none.
     * }
     */
    public static function context(array $settings): array
    {
        $limit    = (int) ($settings['limit'] ?? 0);
        $type     = (string) ($settings['type'] ?? '');
        $key      = static::url_key(sanitize_key((string) ($settings['key'] ?? '')));
        $selected = array_values(array_map('strval', (array) ($settings['selected'] ?? [])));

        // The review filter has an "All" option: it is the picked one when nothing is.
        $is_review_filter = 'filter-list' === $type && 'review_rating' === $key;
        if ($is_review_filter && !$selected) {
            $selected = ['all'];
        }

        return [
            'type'       => $type,
            'key'        => $key,
            'selected'   => $selected,
            'accordion'  => !isset($settings['accordion']) || !empty($settings['accordion']),
            'per_page'   => !empty($settings['limitEnabled']) && $limit > 0 ? $limit : static::MAX_PER_PAGE,
            'overflow'   => 'infinite_scroll' === ($settings['overflow'] ?? '') ? 'infinite_scroll' : 'load_more',
            // The editor shows every option, also inside a library instance (rendered on the server).
            'show_empty' => !empty($settings['showEmpty']) || Asset::is_library_preview(),
            'picked'     => static::picked($settings['picked'] ?? []),
            'single'     => $is_review_filter || in_array($type, static::SINGLE_CHOICE_TYPES, true),
            'parent_id'  => absint($settings['parentId'] ?? 0),
        ];
    }

    /**
     * The URL key of a filter: its own key, except the review filter's. That one sets the same value as the
     * rating breakdown (one of All, Verified, 5 stars, Critical or a star row), see ReviewCollection.
     */
    public static function url_key(string $key): string
    {
        return 'review_filter' === $key ? 'review_rating' : $key;
    }

    /**
     * Picked values of every filter, for the active filter chips and counts. The sort is not a filter,
     * so it is left out.
     *
     * @param array|string $filters key => '1,2' or ['1', '2'] (?filter[...] of the URL), or that map as JSON.
     * @return array<string, string[]> e.g. ['category' => ['3'], 'price' => ['10-50']]
     */
    public static function picked($filters): array
    {
        if (is_string($filters)) {
            $filters = json_decode($filters, true);
        }

        $picked = [];
        foreach ((array) $filters as $key => $values) {
            $key    = sanitize_key((string) $key);
            $values = is_array($values) ? $values : explode(',', (string) $values);
            $values = array_values(array_filter(array_map('sanitize_text_field', array_map('strval', $values)), 'strlen'));

            if ('' !== $key && 'sort' !== $key && $values) {
                $picked[$key] = $values;
            }
        }

        return $picked;
    }

    /**
     * picked() of the page's URL (?filter[category]=1,2). Inside a filter panel the script narrows
     * it to the panel's filters once the page loads (scripts/filter/summary.js).
     *
     * @return array<string, string[]>
     */
    public static function picked_from_url(): array
    {
        $filters = wp_unslash($_GET['filter'] ?? []); // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

        return static::picked(is_array($filters) ? $filters : []);
    }

    /**
     * Option ids picked in the URL: ?filter[category]=1,2 => ['1', '2'].
     *
     * @param string $key
     * @return string[]
     */
    public static function selected_from_url(string $key): array
    {
        $value = $_GET['filter'][$key] ?? ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash
        if (!is_string($value) || '' === $value) {
            return [];
        }

        return array_values(array_filter(explode(',', sanitize_text_field(wp_unslash($value))), 'strlen'));
    }
}
