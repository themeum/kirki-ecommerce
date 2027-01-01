<?php

/** Base renderer of kirki-ecom-action elements. */

namespace Kirki\EcommerceElements\Renderers\Actions\Base;

use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * Renders an action (filter, add-to-cart, ...) with Kirki's own markup, marked
 * kirki-ecom-action="<type>" for the preview scripts.
 *
 * Types that need more markup extend this class and override decorate().
 * Types without a class of their own render with this one (ActionFactory).
 */
class EcomAction
{
    /** @var array The element being rendered. */
    protected $element;

    /** @var string Its properties.type, e.g. 'filter'. */
    protected $type;

    public function __construct(array $element)
    {
        $this->element = $element;
        $this->type    = (string) ($element['properties']['type'] ?? '');
    }

    /**
     * @param array $props Kirki's element generator props: options, elements, generate_element, ...
     */
    public function render(array $props): string
    {
        $options = $props['options'] ?? [];
        $html    = (string) call_user_func($props['generate_element'], $this->element, $options);

        $tags = new WP_HTML_Tag_Processor($html);
        if (!$tags->next_tag()) {
            return $html;
        }

        $tags->set_attribute('kirki-ecom-action', $this->type);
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
}
