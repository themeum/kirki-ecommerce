<?php

/** Renderer for a single filter or sort option item. */

namespace Kirki\EcommerceElements\Renderers\Item;

use Kirki\EcommerceElements\Renderers\Item\Base\EcomItem;
use Kirki\EcommerceElements\Renderers\Traits\RendersLibraryAsset;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * Wraps one rendered option of a filter or sort into a kirki-ecom-item element.
 *
 * FilterItems builds a synthetic kirki-ecom-item element for each option and
 * passes it through ItemFactory so the item goes through the standard ecom-item
 * path instead of being generated ad-hoc in FilterItems.
 *
 * The element carries no real children in the page tree; render() calls
 * render_library_asset() with the option context (assetState, ecom_filter,
 * ecom_filter_option) and stamps kirki-ecom-item="<type>" on the outer tag.
 *
 * Required options (passed by FilterItems::render_option()):
 *   - reference      array  The item asset: library, sourceId, assetId, assetVariantId.
 *   - assetState     string 'default' | 'checked' | 'active' | 'disabled'.
 *   - ecom_filter    array  Filter context, see FilterItems::context().
 *   - ecom_filter_option array The option data: id, title, count, color?, children?.
 *   - with_style     bool   Whether to include the asset styles.
 */
class FilterItem extends EcomItem
{
    use RendersLibraryAsset;

    public function render(array $props): string
    {
        $options   = $props['options'] ?? [];
        $reference = $options['reference'] ?? [];

        // If no library asset reference is present, treat as a standard ecom-item.
        if (empty($reference)) {
            return parent::render($props);
        }

        $with_style = (bool) ($options['with_style'] ?? true);

        // Remove internal keys before passing options to the asset renderer.
        $asset_options = array_diff_key(
            $options,
            ['reference' => true, 'with_style' => true]
        );

        $html = $this->render_library_asset($reference, $asset_options, $with_style);

        if ('' === $html) {
            return '';
        }

        $tags = new WP_HTML_Tag_Processor($html);

        // Skip style/script tags to find the first real visual element.
        while ($tags->next_tag()) {
            $tag = strtolower($tags->get_tag());
            if ('style' !== $tag && 'script' !== $tag) {
                break;
            }
        }

        if (null === $tags->get_tag()) {
            return $html;
        }

        $tags->set_attribute('kirki-ecom-item', $this->type);
        $this->decorate($tags, $options);

        return $tags->get_updated_html();
    }

    protected function decorate(WP_HTML_Tag_Processor $tags, array $options)
    {
        $option = $options['ecom_filter_option'] ?? null;
        if (is_array($option) && !empty($option['id'])) {
            $tags->set_attribute('data-filter-option-id', (string) $option['id']);
        }
    }
}
