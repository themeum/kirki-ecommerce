<?php

/** Form states instance: renders every state of a form's feedback. */

namespace Kirki\EcommerceElements\Renderers\Instance;

use Kirki\EcommerceElements\Renderers\Instance\Base\EcomInstance;

defined('ABSPATH') || exit;

/**
 * The form asset has one state per direct child of its `states` root: default (empty), submitting,
 * success and fail. Every state renders, as data-form-state; all but `default` start hidden
 * (data-element_hide), for src/preview/scripts/form/form.js to switch. The metas inside read the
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
