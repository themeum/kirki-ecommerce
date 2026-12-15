<?php

/** Product variants group renderer. */

namespace Kirki\EcommerceElements\Renderers\Items;

use Kirki\EcommerceElements\Renderers\Item\ItemFactory;
use Kirki\EcommerceElements\Renderers\Items\Base\EcomItems;
use Kirki\EcommerceElements\Renderers\Instance\InstanceFactory;
use Kirki\EcommerceElements\Renderers\Instance\VariantInstance;

defined('ABSPATH') || exit;

class VariantsItems extends EcomItems
{
    public function render(array $props): string
    {
        $has_product = !empty($props['options']['kirki_ecommerce_product']);
        $product    = $props['options']['kirki_ecommerce_product'] ?? [];
        $attributes = is_array($product) ? ($product['attributes'] ?? []) : [];
        if (empty($attributes)) {
            return $has_product ? '' : parent::render($props);
        }

        // The variant selectors placed in the group, in the group's order: an instance, or an item wrapping one.
        $children = '';
        $rendered = [];
        foreach ($this->element['children'] ?? [] as $child_id) {
            $child    = $props['elements'][$child_id] ?? [];
            $item     = 'instance' === ($child['name'] ?? '') ? null : $child;
            $instance = $item ? ($props['elements'][$item['children'][0] ?? ''] ?? []) : $child;
            $type     = $instance['properties']['assetId'] ?? '';
            if (!InstanceFactory::handles($instance) || isset($rendered[$type])) {
                continue;
            }
            $rendered[$type] = true;

            // A bare instance renders every attribute of its type in one wrapper (VariantInstance),
            // as the editor canvas does, so the instance's own gap spaces them on both.
            if (!$item) {
                $instance['id'] = wp_unique_id('k-ecom-');
                $children      .= InstanceFactory::make($instance)->render($props);
                continue;
            }

            // An item wrapping an instance repeats once per attribute of its type, in the product's order.
            foreach ($attributes as $attribute) {
                if (empty($attribute['values']) || VariantInstance::type_for($attribute) !== $type) {
                    continue;
                }

                $attribute_props = $props;
                $attribute_props['options']['kirki_ecommerce_attribute'] = $attribute;

                $instance['id'] = wp_unique_id('k-ecom-');
                $instance_html  = InstanceFactory::make($instance)->render($attribute_props);
                if ('' === $instance_html) {
                    continue;
                }

                $item_element       = $item;
                $item_element['id'] = wp_unique_id('k-ecom-');
                unset($item_element['children']);
                $children .= $this->insert_content(ItemFactory::make($item_element)->render($attribute_props), $instance_html);
            }
        }
        if ('' === $children) {
            return '';
        }

        $group = $this->element;
        $group['id'] = wp_unique_id('k-ecom-');
        unset($group['children']);
        $html = (new EcomItems($group))->render($props);

        return $this->insert_content($html, $children);
    }

    protected function insert_content(string $html, string $content): string
    {
        $closing_tag = strrpos($html, '</');
        if (false === $closing_tag) {
            return $html;
        }

        return substr($html, 0, $closing_tag) . $content . substr($html, $closing_tag);
    }
}
