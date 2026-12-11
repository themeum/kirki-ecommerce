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

        // The variant selectors placed in the group: an instance, or an item wrapping one.
        $templates = [];
        foreach ($this->element['children'] ?? [] as $child_id) {
            $child    = $props['elements'][$child_id] ?? [];
            $item     = 'instance' === ($child['name'] ?? '') ? null : $child;
            $instance = $item ? ($props['elements'][$item['children'][0] ?? ''] ?? []) : $child;
            if (InstanceFactory::handles($instance)) {
                $templates[$instance['properties']['assetId']] = [$item, $instance];
            }
        }

        // One selector per product attribute, in the product's order.
        $children = '';
        foreach ($attributes as $attribute) {
            $type = VariantInstance::type_for($attribute);
            if (empty($attribute['values']) || empty($templates[$type])) {
                continue;
            }

            [$item, $instance] = $templates[$type];
            $attribute_props = $props;
            $attribute_props['options']['kirki_ecommerce_attribute'] = $attribute;

            $instance['id'] = wp_unique_id('k-ecom-');
            $instance_html  = InstanceFactory::make($instance)->render($attribute_props);
            if ('' === $instance_html) {
                continue;
            }

            if ($item) {
                $item['id'] = wp_unique_id('k-ecom-');
                unset($item['children']);
                $instance_html = $this->insert_content(ItemFactory::make($item)->render($attribute_props), $instance_html);
            }
            $children .= $instance_html;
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
