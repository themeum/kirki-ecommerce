<?php

/** One state of a form's feedback: kirki-ecom-item type "form-state". */

namespace Kirki\EcommerceElements\Renderers\Item;

use Kirki\EcommerceElements\Renderers\Item\Base\EcomItem;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * properties.state: default, submitting, success or fail. Every state renders, as data-form-state;
 * the ones not in use are hidden with data-element_hide, for the form script to switch. The shown
 * state comes from the form around it (ecom_form render option, EcomForm::context()): default on
 * a page, the state picked in the form's settings on the canvas.
 */
class FormStateItem extends EcomItem
{
    protected function decorate(WP_HTML_Tag_Processor $tags, array $options)
    {
        $state = (string) ($this->element['properties']['state'] ?? 'default');
        $tags->set_attribute('data-form-state', $state);
        if ($state !== ($options['ecom_form']['state'] ?? 'default')) {
            $tags->set_attribute('data-element_hide', 'true');
        }
    }
}
