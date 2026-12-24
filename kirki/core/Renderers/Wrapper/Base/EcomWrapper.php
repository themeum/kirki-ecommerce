<?php

/** Base renderer of kirki-ecom-wrapper elements. */

namespace Kirki\EcommerceElements\Renderers\Wrapper\Base;

use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

class EcomWrapper
{
    protected $element;

    public function __construct(array $element)
    {
        $this->element = $element;
    }

    public function render(array $props): string
    {
        $options = $props['options'] ?? [];
        $html    = (string) call_user_func($props['generate_element'], $this->element, $options);
        $tags    = new WP_HTML_Tag_Processor($html);

        if (!$tags->next_tag()) {
            return $html;
        }

        $tags->set_attribute('kirki-ecom-wrapper', $this->asset_id());

        // The wrapper's custom settings (dismiss, animation, ...) for its preview script.
        $settings = $this->element['properties']['settings'] ?? [];
        if ($settings) {
            $tags->set_attribute('data-ecom-settings', wp_json_encode($settings));
        }

        $this->decorate($tags, $options);

        return $tags->get_updated_html();
    }

    /**
     * Changes the rendered markup. The processor stands on the element's own tag.
     *
     * @param WP_HTML_Tag_Processor $tags
     * @param array                 $options Render options: current collection item, relation_type, ...
     */
    protected function decorate(WP_HTML_Tag_Processor $tags, array $options)
    {
    }

    /**
     * Marks the wrapper as a dropdown from properties.dropdown, the right panel's Show on and Dismiss settings
     * (like a Kirki navigation item): { showOn: click|hover|always, dismissOn: click|mouseleave }.
     * src/preview/scripts/dropdown/dropdown.js opens and closes it. A wrapper without settings opens and closes on click.
     *
     * @param WP_HTML_Tag_Processor $tags The processor, standing on the wrapper's own tag.
     */
    protected function dropdown(WP_HTML_Tag_Processor $tags)
    {
        $settings   = (array) ($this->element['properties']['dropdown'] ?? []);
        $show_on    = (string) ($settings['showOn'] ?? '');
        $dismiss_on = (string) ($settings['dismissOn'] ?? '');

        $tags->set_attribute('data-dropdown', in_array($show_on, ['click', 'hover', 'always'], true) ? $show_on : 'click');
        $tags->set_attribute('data-dropdown-dismiss', in_array($dismiss_on, ['click', 'mouseleave'], true) ? $dismiss_on : 'click');
    }

    protected function asset_id(): string
    {
        return (string) ($this->element['properties']['assetId'] ?? '');
    }
}
