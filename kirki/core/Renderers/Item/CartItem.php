<?php

/** One cart line (kirki-ecom-item type cart). */

namespace Kirki\EcommerceElements\Renderers\Item;

use Kirki\EcommerceElements\Renderers\Instance\QuantityStepperInstance;
use Kirki\EcommerceElements\Renderers\Item\Base\EcomItem;
use Kirki\EcommerceElements\Renderers\Wrapper\CartWrapper;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * Without a cart (the editor, the hidden footer copy) the item renders as designed.
 *
 * With a cart in kirki_ecommerce_cart (GlobalAssetController), the first cart item is the design
 * of a line: it renders once per cart line, and the sample cart items after it are left out.
 * Each line passes kirki_ecommerce_cart_item and its product as kirki_ecommerce_product to the
 * metas inside.
 *
 * Inside a cart wrapper (CartWrapper) only the lines of the pages shown render.
 */
class CartItem extends EcomItem
{
    /** Render option: rendering one line of the loop, so the item renders itself. */
    protected const IN_LINE = 'ecom_cart_line';

    public function render(array $props): string
    {
        // For the elements inside, e.g. RemoveFromCartAction reads removeButton.
        $settings = $this->element['properties']['settings'] ?? [];

        $props['options']['kirki_ecommerce_cart_item_settings'] = is_array($settings) ? $settings : [];

        $options = $props['options'];

        $has_cart    = isset($options['kirki_ecommerce_cart']);
        $is_one_line = !empty($options[static::IN_LINE]);
        if (!$has_cart || $is_one_line) {
            return parent::render($props);
        }

        if (!$this->is_first_cart_item($props)) {
            return '';
        }

        $html = '';
        foreach (static::line_options($options) as $line_options) {
            $props['options'] = $line_options;
            $html            .= parent::render($props);
        }

        return $html;
    }

    /**
     * Render options of each cart line shown (inside a cart wrapper, only the lines of the pages
     * shown): the line as kirki_ecommerce_cart_item and its product as kirki_ecommerce_product.
     * Also used by CartItemInstance.
     */
    public static function line_options(array $options): array
    {
        $lines = array_values($options['kirki_ecommerce_cart']['items'] ?? []);
        $limit = CartWrapper::line_limit($options);
        if (null !== $limit) {
            $lines = array_slice($lines, 0, $limit);
        }

        $all_line_options = [];
        foreach ($lines as $line) {
            $line_options                              = $options;
            $line_options['kirki_ecommerce_cart_item'] = $line;
            $line_options['kirki_ecommerce_product']   = $line['product'] ?? [];
            $line_options[static::IN_LINE]             = true;

            $all_line_options[] = $line_options;
        }

        return $all_line_options;
    }

    /**
     * For the quantity and remove buttons inside the line: data-cart-item-id (PUT / DELETE
     * cart/items/{id}), data-variant-id, data-quantity and data-max-quantity (empty when unlimited).
     */
    protected function decorate(WP_HTML_Tag_Processor $tags, array $options)
    {
        $line = $options['kirki_ecommerce_cart_item'] ?? [];
        if (empty($line['id'])) {
            return;
        }

        $tags->set_attribute('data-cart-item-id', (string) $line['id']);
        $tags->set_attribute('data-variant-id', (string) ($line['product']['variant_id'] ?? ''));
        $quantity = (int) ($line['quantity'] ?? 1);
        $product  = $line['product'] ?? [];
        // A line that can not be ordered can only go down.
        $max = '' === QuantityStepperInstance::unavailable_message($product) ? $this->max_quantity($product) : (string) $quantity;

        $tags->set_attribute('data-quantity', (string) $quantity);
        $tags->set_attribute('data-max-quantity', $max);
    }

    /** The most the shopper can order: stock when it is tracked without back orders, and the per-order limit. */
    protected function max_quantity(array $product): string
    {
        $limits = [];

        if (!empty($product['track_inventory']) && empty($product['allow_back_order'])) {
            $limits[] = (int) ($product['available_quantity'] ?? 0);
        }

        if (!empty($product['has_limit_per_order']) && null !== ($product['max_per_order'] ?? null)) {
            $limits[] = (int) $product['max_per_order'];
        }

        return $limits ? (string) min($limits) : '';
    }

    /** True when no earlier sibling is a cart item too. */
    protected function is_first_cart_item(array $props): bool
    {
        $elements  = $props['elements'] ?? [];
        $parent_id = $this->element['parentId'] ?? '';
        $siblings  = $elements[$parent_id]['children'] ?? [];

        foreach ($siblings as $sibling_id) {
            if ($sibling_id === $this->element['id']) {
                return true;
            }

            $sibling      = $elements[$sibling_id] ?? [];
            $is_cart_item = 'kirki-ecom-item' === ($sibling['name'] ?? '') && 'cart' === ($sibling['properties']['type'] ?? '');
            if ($is_cart_item) {
                return false;
            }
        }

        return true;
    }
}
