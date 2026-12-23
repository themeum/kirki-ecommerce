<?php

/** Renders filter and sort options for the frontend script and the editor canvas. */

namespace Kirki\EcommerceElements\Http\Controllers;

use Kirki\EcommerceElements\Collections\ProductCollection;
use Kirki\EcommerceElements\Renderers\Items\Base\FilterItems;
use Kirki\EcommerceElements\Renderers\Items\ItemsFactory;
use Kirki\EcommerceElements\Renderers\Wrapper\FilterWrapper;
use WP_Error;
use Kirki\Ecommerce\Framework\Http\Request;

defined('ABSPATH') || exit;

class FilterController
{
    /** Most option lists one batch request may render (the scripts send at most 20). */
    protected const MAX_BATCH = 50;

    /**
     * GET /filters/render: one page of a filter's options, rendered with its item asset.
     *
     * Takes only settings and a library reference, never page blocks, so it is public:
     * it can render nothing but ecommerce library assets with store data.
     *
     * Query: type (items type, e.g. filter-category), key, assetId, assetVariantId,
     * selected ('1,2'), page, accordion, limit, limitEnabled, overflow, withStyle,
     * showEmpty ('true' from the editor canvas: keep options without products),
     * picked (filter-chips: the picked values as JSON, {"color": ["2"]}),
     * parentId (the item the filter is shown on, e.g. the product of a review filter).
     *
     * @param Request $request
     * @return array|WP_Error ['html' => string, 'hasMore' => bool]
     */
    public function render(Request $request)
    {
        return $this->render_list($request->all());
    }

    /**
     * GET /filters/count: how many products the picked filters leave, without rendering a collection
     * (the result count of a filter panel's Apply button, "Show 24 results"). Public like render():
     * it only counts published products.
     *
     * Query: filter[<key>]=1,2 as in the page URL, q (the page's search).
     *
     * @param Request $request
     * @return array ['count' => int]
     */
    public function count(Request $request)
    {
        $filters = $request->get('filter');

        return [
            'count' => (new ProductCollection())->count(
                FilterItems::picked(is_array($filters) ? $filters : []),
                sanitize_text_field((string) $request->get('q'))
            ),
        ];
    }

    /**
     * POST /filters/render-batch: several option lists in one request (every filter and sort on
     * the page, or every page of one list). Body: {items: [{id, ...the params of render()}]}.
     *
     * @param Request $request
     * @return array|WP_Error [{id, data}], data ['html', 'hasMore'] or null for an item that fails.
     */
    public function render_batch(Request $request)
    {
        $items = $request->get('items');
        if (!is_array($items) || count($items) > static::MAX_BATCH) {
            return new WP_Error('kirki_ecommerce_invalid_filter_batch', __('Invalid filter batch.', 'kirki-ecommerce'), ['status' => 400]);
        }

        $results = [];
        foreach ($items as $item) {
            $item = is_array($item) ? $item : [];
            $data = $this->render_list($item);

            $results[] = [
                'id'   => sanitize_text_field((string) ($item['id'] ?? '')),
                'data' => is_wp_error($data) ? null : $data,
            ];
        }

        return $results;
    }

    /**
     * @param array $params type, key, assetId, assetVariantId, selected, page, accordion, limit, limitEnabled, overflow, withStyle, picked, parentId.
     * @return array|WP_Error
     */
    protected function render_list(array $params)
    {
        $type  = sanitize_key((string) ($params['type'] ?? ''));
        $items = ItemsFactory::make(
            [
                'name'       => ItemsFactory::ELEMENT_NAME,
                'properties' => ['type' => $type],
            ]
        );

        if (!$items instanceof FilterItems || '' === (string) ($params['assetId'] ?? '')) {
            return new WP_Error('kirki_ecommerce_invalid_filter', __('Unknown filter.', 'kirki-ecommerce'), ['status' => 400]);
        }

        // Wrappers from imported templates (e.g. the shop page) have no key; use the same default as the frontend.
        $key = sanitize_key((string) ($params['key'] ?? ''));
        if ('' === $key) {
            $key = FilterWrapper::default_key($type);
        }

        // '1,2' from filter.js; an array (selected[]=1) is accepted too.
        $selected = $params['selected'] ?? '';
        $selected = sanitize_text_field(is_array($selected) ? implode(',', $selected) : (string) $selected);
        $filter   = FilterItems::context(
            [
                // The items type is the wrapper type (filter-category, sort, ...).
                'type'         => $type,
                'key'          => $key,
                'selected'     => '' === $selected ? [] : explode(',', $selected),
                'accordion'    => rest_sanitize_boolean($params['accordion'] ?? true),
                'limit'        => absint($params['limit'] ?? 0),
                'limitEnabled' => rest_sanitize_boolean($params['limitEnabled'] ?? false),
                'overflow'     => $params['overflow'] ?? '',
                'showEmpty'    => rest_sanitize_boolean($params['showEmpty'] ?? false),
                'picked'       => $params['picked'] ?? [],
                'parentId'     => $params['parentId'] ?? 0,
            ]
        );

        $result = $items->render_page(
            FilterItems::reference($params),
            $filter,
            max(1, absint($params['page'] ?? 1)),
            rest_sanitize_boolean($params['withStyle'] ?? false)
        );

        return [
            'html'    => $result['html'],
            'hasMore' => $result['has_more'],
        ];
    }
}
