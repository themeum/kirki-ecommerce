<?php

/** One state of a form field's design: kirki-ecom-item type "field-state". */

namespace Kirki\EcommerceElements\Renderers\Item;

use Kirki\EcommerceElements\Renderers\Item\Base\EcomItem;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * A field has one of these per state (properties.state: default, error) side by side in its group, each with
 * its own blocks: the input (or rating) as designed for that state, and in the error state the message. The page
 * loads in the default state: every other state is hidden with data-element_hide and its inputs are disabled, so
 * only the shown state's input is sent. src/preview/scripts/form/form.js switches them (setFieldState).
 */
class FieldStateItem extends EcomItem
{
    protected const DEFAULT_STATE = 'default';

    public function render(array $props): string
    {
        $html = parent::render($props);
        if (static::DEFAULT_STATE === $this->state()) {
            return $html;
        }

        $tags = new WP_HTML_Tag_Processor($html);
        while ($tags->next_tag()) {
            if (in_array($tags->get_tag(), ['INPUT', 'TEXTAREA'], true)) {
                $tags->set_attribute('disabled', true);
            }
        }

        return $tags->get_updated_html();
    }

    protected function decorate(WP_HTML_Tag_Processor $tags, array $options)
    {
        $tags->set_attribute('data-field-state', $this->state());
        if (static::DEFAULT_STATE !== $this->state()) {
            $tags->set_attribute('data-element_hide', 'true');
        }
    }

    protected function state(): string
    {
        return (string) ($this->element['properties']['state'] ?? '');
    }
}
