<?php

/** Base renderer of kirki-ecom-meta elements. */

namespace Kirki\EcommerceElements\Renderers\Meta\Base;

use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

class EcomMeta
{
    protected $element;
    protected $type;

    public function __construct(array $element)
    {
        $this->element = $element;
        $this->type    = (string) ($element['properties']['type'] ?? '');
    }

    public function render(array $props): string
    {
        $options = $props['options'] ?? [];
        $element = $this->element;
        $value   = $this->value($options);

        if (null !== $value) {
            $element['properties']['contents'] = [$value];
            unset($element['properties']['dynamicContent']);
        }
        if (empty($element['children']) && isset($element['properties']['contents'])) {
            unset($element['children']);
        }

        $html = (string) call_user_func($props['generate_element'], $element, $options);
        $tags = new WP_HTML_Tag_Processor($html);
        if (!$tags->next_tag()) {
            return $html;
        }

        $tags->set_attribute('kirki-ecom-meta', $this->type);

        return $tags->get_updated_html();
    }

    protected function value(array $options): ?string
    {
        return null;
    }

    protected function product(array $options): array
    {
        $product = $options['kirki_ecommerce_product'] ?? [];

        return is_array($product) ? $product : [];
    }

    /**
     * Reads the display name from an item that may be either an array or an object.
     * Checks 'title' first, then 'name'. Returns null when neither is set.
     *
     * @param mixed $item
     * @return string|null
     */
    protected static function get_name_from($item): ?string
    {
        if (is_array($item)) {
            $name = $item['title'] ?? $item['name'] ?? null;
        } elseif (is_object($item)) {
            $name = $item->title ?? $item->name ?? null;
        } else {
            return null;
        }

        $name = is_string($name) ? trim($name) : '';

        return '' !== $name ? $name : null;
    }

    /**
     * Resolves the "current item" for filter and category metas from the options bag.
     *
     * Priority:
     *  1. $options[ $primary_key ]        – e.g. 'kirki_ecommerce_category', 'ecom_filter_option'
     *  2. $options['itemType'] key         – when inside a typed collection item
     *  3. $options['term'] / $options['post']  – legacy / generic fallbacks
     *
     * @param array  $options
     * @param string ...$primary_keys  Option keys to check first, in order.
     * @return mixed  array|object|null
     */
    protected static function resolve_item(array $options, string ...$primary_keys)
    {
        foreach ($primary_keys as $key) {
            if (!empty($options[$key])) {
                return $options[$key];
            }
        }

        if (!empty($options['itemType']) && !empty($options[$options['itemType']])) {
            return $options[$options['itemType']];
        }

        return $options['term'] ?? $options['post'] ?? null;
    }
}
