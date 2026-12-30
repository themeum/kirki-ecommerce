<?php

/** Form states: renders every state of a form, for the form and review-form-popup assets. */

namespace Kirki\EcommerceElements\Renderers\Instance;

use Kirki\EcommerceElements\Renderers\Instance\Base\EcomInstance;

defined('ABSPATH') || exit;

/**
 * The asset has one state per direct child of its `states` root. The form asset sits inside a form: default
 * (the buttons), submitting, success and fail. The review-form-popup global asset holds the whole form: default
 * (the form), submitting (the form, disabled), success and fail (no form element). Every state renders, as
 * data-form-state; all but `default` start hidden (data-element_hide), for src/preview/scripts/form/form.js to switch. The metas inside read the
 * form from the `ecom_form` render option, as everywhere in the form.
 */
class FormInstance extends EcomInstance
{
    protected const DEFAULT_STATE = 'default';

    protected function asset_html(array $options): string
    {
        $attributes = [];

        foreach ($this->asset_states() as $state) {
            $attributes[$state] = [
                'data-form-state'   => $state,
                'data-element_hide' => static::DEFAULT_STATE === $state ? null : 'true',
            ];
        }

        return $this->render_states($options, $attributes);
    }
}
