<?php

/** One value of a product attribute: base of the variant-color and variant-list items. */

namespace Kirki\EcommerceElements\Renderers\Item;

use Kirki\EcommerceElements\Renderers\Item\Base\EcomItem;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * Without an attribute the item renders as designed, its state, value id and color taken from
 * properties.settings.
 *
 * With kirki_ecommerce_attribute (VariantItem), the first value item is the design of an option:
 * it renders once per attribute value, the selected value active, and the sample items after it
 * are left out. Each passes its value as VALUE to the variant-value meta inside.
 */
class VariantValueItem extends EcomItem
{
    /** Render option: the attribute value of the option being rendered. */
    public const VALUE = 'ecom_variant_value';

    public function render(array $props): string
    {
        $options = $props['options'] ?? [];
        $options['kirki_ecommerce_variant_name'] = (bool) ($this->element['properties']['settings']['variantName'] ?? false);
        $props['options'] = $options;
        $attribute        = $options['kirki_ecommerce_attribute'] ?? null;
        if (empty($attribute['values']) || isset($options[static::VALUE])) {
            return parent::render($props);
        }

        if (!$this->is_first_of_type($props)) {
            return '';
        }

        $samples       = $this->state_samples($props);
        $state_classes = [];
        foreach ($samples as $state => $sample) {
            $state_classes[$state] = $this->class_names($sample, $props);
        }

        $html = '';
        // Render each value of the attribute, skipping unavailable ones if the user has chosen to hide them.
        foreach ($attribute['values'] as $value) {
            $unavailable = $this->is_unavailable($value, $options);
            if ($unavailable && !empty($options['kirki_ecommerce_variant_settings']['hideUnavailable'])) {
                continue;
            }

            $selected = VariantItem::selected_value($attribute);
            $is_selected       = (int) ($selected['id'] ?? 0) === (int) ($value['id'] ?? 0);
            $state             = $unavailable ? 'disabled' : ($is_selected ? 'active' : 'default');
            $sample            = $samples[$state] ?? $this->element;
            $options_for_value = $options;
            $options_for_value[static::VALUE] = $value;
            $options_for_value['kirki_ecommerce_variant_name'] = (bool) ($sample['properties']['settings']['variantName'] ?? false);
            $options_for_value['kirki_ecommerce_variant_classes'] = $state_classes;
            $props['options'] = $options_for_value;

            $renderer = ($sample['id'] ?? '') === ($this->element['id'] ?? '') ? $this : new static($sample);
            $html    .= $renderer->render($props);
        }

        return $html;
    }

    protected function decorate(WP_HTML_Tag_Processor $tags, array $options)
    {
        $settings = $this->element['properties']['settings'] ?? [];
        $state    = (string) ($settings['state'] ?? '');
        $value_id = (int) ($settings['valueId'] ?? 0);
        $color    = (string) ($settings['color'] ?? '');

        $value = $options[static::VALUE] ?? null;
        if (is_array($value)) {
            $selected = VariantItem::selected_value($options['kirki_ecommerce_attribute']);
            $value_id = (int) ($value['id'] ?? 0);
            $is_selected = (int) ($selected['id'] ?? 0) === $value_id;
            $state       = $is_selected ? 'active' : 'default';
            if ($this->is_unavailable($value, $options)) {
                $state = 'disabled';
            }
            $color    = (string) ($value['color'] ?? '');
            $tags->set_attribute('aria-label', (string) ($value['value'] ?? ''));
            $tags->set_attribute('aria-pressed', $is_selected ? 'true' : 'false');
        }

        if (in_array($state, ['default', 'active', 'disabled'], true)) {
            $tags->set_attribute('data-variant-state', $state);
        }
        foreach ($options['kirki_ecommerce_variant_classes'] ?? [] as $variant_state => $class_names) {
            $tags->set_attribute('data-variant-classes-' . $variant_state, $class_names);
        }
        if ($value_id > 0) {
            $tags->set_attribute('data-variant-value-id', (string) $value_id);
        }

        $style = $this->style($state, $value_id, sanitize_hex_color($color) ?: '');
        if ('' !== $style) {
            $tags->set_attribute('style', $style);
        }
    }

    /** Inline style of the option; '' for none. */
    protected function style(string $state, int $value_id, string $color): string
    {
        return '';
    }

    /** Whether a value has any purchasable variant in this product. */
    protected function is_unavailable($value, array $options): bool
    {
        $product  = $options['kirki_ecommerce_product'] ?? [];
        $variants = is_array($product) ? ($product['variants'] ?? []) : [];
        if (!is_array($value) || empty($variants)) {
            return false;
        }

        $value_id = (int) ($value['id'] ?? 0);
        foreach ($variants as $variant) {
            if (!is_array($variant) || !in_array($value_id, array_map('intval', $variant['attribute_values'] ?? []), true)) {
                continue;
            }
            if (!empty($variant['track_inventory'])) {
                if (!empty($variant['allow_back_order']) || (int) ($variant['available_quantity'] ?? 0) > 0) {
                    return false;
                }
            } elseif (!empty($variant['in_stock'])) {
                return false;
            }
        }

        return true;
    }

    /** State samples in the asset template supply user-authored styles for each option state. */
    protected function state_samples(array $props): array
    {
        $samples = array_fill_keys(['default', 'active', 'disabled'], $this->element);
        $parent  = $props['elements'][$this->element['parentId'] ?? ''] ?? [];

        foreach ($parent['children'] ?? [] as $child_id) {
            $sample = $props['elements'][$child_id] ?? [];
            if (($sample['name'] ?? '') !== 'kirki-ecom-item' || ($sample['properties']['type'] ?? '') !== $this->type) {
                continue;
            }

            $state = $sample['properties']['settings']['state'] ?? '';
            if (isset($samples[$state])) {
                $samples[$state] = $sample;
            }
        }

        return $samples;
    }

    /** Class names are carried per state so the preview can switch to the user's state styling. */
    protected function class_names(array $element, array $props): string
    {
        $sample = $element;
        unset($sample['children']);
        $html = (string) call_user_func($props['generate_element'], $sample, $props['options'] ?? []);
        $tags = new WP_HTML_Tag_Processor($html);
        if ($tags->next_tag()) {
            return (string) ($tags->get_attribute('class') ?? '');
        }

        return '';
    }
}
