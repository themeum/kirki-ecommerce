<?php

/** Base renderer of kirki-ecom-item elements. */

namespace Kirki\EcommerceElements\Renderers\Item\Base;

use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

class EcomItem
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

        $tags->set_attribute('kirki-ecom-item', $this->type);
        $this->decorate($tags, $options);

        return $tags->get_updated_html();
    }

    protected function decorate(WP_HTML_Tag_Processor $tags, array $options)
    {
    }

    /**
     * True when no earlier sibling is an item of the same type. A renderer that repeats its item
     * once per collection entry (product images, variant values) uses the first item as the
     * design and leaves out the sample items after it.
     */
    protected function is_first_of_type(array $props): bool
    {
        $elements  = $props['elements'] ?? [];
        $parent_id = $this->element['parentId'] ?? '';

        foreach ($elements[$parent_id]['children'] ?? [] as $sibling_id) {
            if ($sibling_id === ($this->element['id'] ?? '')) {
                return true;
            }

            $sibling = $elements[$sibling_id] ?? [];
            if (($sibling['name'] ?? '') === $this->element['name'] && ($sibling['properties']['type'] ?? '') === $this->type) {
                return false;
            }
        }

        return true;
    }
}
