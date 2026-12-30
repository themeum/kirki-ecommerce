<?php

/** Base renderer of ecommerce library instances. */

namespace Kirki\EcommerceElements\Renderers\Instance\Base;

use Kirki\EcommerceElements\Renderers\Traits\RendersLibraryAsset;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * Renders an `instance` element (properties: library "ecommerce", sourceId, assetId,
 * assetVariantId) with its accepted asset template inside.
 *
 * The ecom elements of the template fill in the data themselves from the render options
 * (kirki_ecommerce_product, kirki_ecommerce_attribute, ...), as on any page.
 * Assets that render more than one state extend this class and override asset_html().
 */
class EcomInstance
{
    use RendersLibraryAsset;

    /** @var array The instance element. */
    protected $element;

    /** @var array|null State names of the accepted template, filled on first use. */
    public $asset_states = null;

    public function __construct(array $element)
    {
        $this->element = $element;
    }

    /**
     * @param array $props Kirki's element generator props: options, elements, generate_element, ...
     * @return string '' when the asset is not accepted.
     */
    public function render(array $props): string
    {
        $options    = $props['options'] ?? [];
        $asset_html = $this->asset_html($options);
        if ('' === $asset_html) {
            return '';
        }

        // Keep the instance element around the asset so its layout styles and
        // attributes apply on the frontend, as they do in the editor canvas.
        $wrapper     = (string) call_user_func($props['generate_element'], $this->element, $options);
        $closing_tag = strrpos($wrapper, '</');
        if (false === $closing_tag) {
            return $wrapper . $asset_html;
        }

        return substr($wrapper, 0, $closing_tag) . $asset_html . substr($wrapper, $closing_tag);
    }

    /** The asset without the instance element around it, for global assets (GlobalAssetRenderer). */
    public function render_asset(array $options): string
    {
        return $this->asset_html($options);
    }

    /** The accepted template rendered with the given options. */
    protected function asset_html(array $options): string
    {
        return $this->render_library_asset($this->element['properties'] ?? [], $options);
    }

    /** State names from the direct children of the accepted template's states root. */
    protected function asset_states(): array
    {
        if (null !== $this->asset_states) {
            return $this->asset_states;
        }

        $template = $this->library_asset_template($this->element['properties'] ?? []);
        $blocks   = $template['blocks'] ?? [];
        $root     = $blocks[$template['root'] ?? ''] ?? [];
        $states   = [];

        if ('states' === ($root['name'] ?? '')) {
            foreach ($root['children'] ?? [] as $child_id) {
                $state = $blocks[$child_id]['properties']['state'] ?? null;
                if (is_string($state) && '' !== $state) {
                    $states[] = $state;
                }
            }
        }

        $this->asset_states = array_values(array_unique($states));

        return $this->asset_states;
    }

    /**
     * Renders the template once per state (options assetState), with $attributes[ state ] on the
     * root of each copy, for the preview scripts to switch between them.
     *
     * @param array $options    Render options.
     * @param array $attributes state => attributes of that copy's root; a null value is left out.
     */
    protected function render_states(array $options, array $attributes): string
    {
        $html = '';
        foreach ($attributes as $state => $state_attributes) {
            $options['assetState'] = $state;
            $state_html            = $this->render_library_asset($this->element['properties'] ?? [], $options);
            $html                 .= $this->add_root_attributes($state_html, $state_attributes);
        }

        return $html;
    }

    /** The rendered template may start with style tags, so find its first element. */
    protected function add_root_attributes(string $html, array $attributes): string
    {
        $tags = new WP_HTML_Tag_Processor($html);
        while ($tags->next_tag()) {
            if ('STYLE' === $tags->get_tag()) {
                continue;
            }

            foreach ($attributes as $name => $value) {
                if (null !== $value) {
                    $tags->set_attribute($name, $value);
                }
            }
            return $tags->get_updated_html();
        }

        return $html;
    }
}
