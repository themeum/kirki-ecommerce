<?php

/** Buttons of a kirki-ecom-form: form-submit, form-cancel and form-retry. */

namespace Kirki\EcommerceElements\Renderers\Actions;

use Kirki\EcommerceElements\Renderers\Actions\Base\EcomAction;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * form-submit is the form's submit button. form-cancel resets the form and closes the overlay it is
 * in; form-retry only leaves the fail state and keeps what people typed (scripts/form/). All are
 * <button> elements with the right type.
 */
class FormButtonAction extends EcomAction
{
    protected function decorate(WP_HTML_Tag_Processor $tags, array $options)
    {
        if ('BUTTON' === $tags->get_tag()) {
            $tags->set_attribute('type', 'form-submit' === $this->type ? 'submit' : 'button');
        }
    }
}
