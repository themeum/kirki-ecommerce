<?php

/** The word of a form button: kirki-ecom-meta type "form-button-label". */

namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;

defined('ABSPATH') || exit;

/**
 * Sits inside a form button of the `form` asset and shows that button's word: the button passes its key
 * ('submit', 'cancel', 'retry') as the `ecom_form_button` render option (FormButtonAction), and the form class
 * gives the word (EcomForm::labels(), through `ecom_form`), e.g. "Submit review". Outside a form button, or for
 * a key the form does not list, it keeps the designed text, as the canvas and Library Edit show it. It changes
 * only the text, never the button's role or the form's request.
 */
class FormButtonLabelMeta extends EcomMeta
{
    protected function value(array $options): ?string
    {
        $label  = (string) ($options['ecom_form_button'] ?? '');
        $labels = (array) ($options['ecom_form']['labels'] ?? []);

        return isset($labels[$label]) ? (string) $labels[$label] : null;
    }
}
