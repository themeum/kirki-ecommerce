<?php

/** Base renderer of kirki-ecom-items elements. */

namespace Kirki\EcommerceElements\Renderers\Items\Base;

use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

class EcomItems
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
        $html    = (string) call_user_func($props['generate_element'], $this->element, $options);
        $tags    = new WP_HTML_Tag_Processor($html);

        if (!$tags->next_tag()) {
            return $html;
        }

        $tags->set_attribute('kirki-ecom-items', $this->type);
        $this->decorate($tags, $options);

        return $tags->get_updated_html();
    }

    /** Changes the rendered markup. The processor stands on the element's own tag. */
    protected function decorate(WP_HTML_Tag_Processor $tags, array $options)
    {
    }

    /**
     * Replaces everything between the element's opening and closing tag.
     * Kirki renders children from its own data by element id, so they cannot be left out
     * of generate_element(); renderers that build their own content swap it in afterwards.
     */
    protected function replace_inner_html(string $html, string $inner): string
    {
        $open  = strpos($html, '>');
        $close = strrpos($html, '</');

        if (false === $open || false === $close || $close < $open) {
            return $html . $inner;
        }

        return substr($html, 0, $open + 1) . $inner . substr($html, $close);
    }
}
