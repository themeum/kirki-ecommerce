<?php

/** Form states: renders every state of a form, for the form and review-form assets. */

namespace Kirki\EcommerceElements\Renderers\Instance;

use Kirki\EcommerceElements\Renderers\Instance\Base\EcomInstance;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * The asset has one state per direct child of its `states` root, and sits inside a form: default, submitting,
 * success and fail. In the form asset default holds the buttons; in the review-form asset (inside the form of both
 * review-form-popup variants) default holds the fields and buttons, and submitting a copy of them. Every state
 * renders, as data-form-state; all but `default` start hidden (data-element_hide) with their inputs disabled, so
 * only the default fields are sent. src/preview/scripts/form/form.js switches them. The metas inside read the form
 * from the `ecom_form` render option, as everywhere in the form.
 */
class FormInstance extends EcomInstance
{
    protected const DEFAULT_STATE = 'default';

    protected function asset_html(array $options): string
    {
        $html = '';

        foreach ($this->asset_states() as $state) {
            $is_default = static::DEFAULT_STATE === $state;
            $state_html = $this->render_states(
                $options,
                [
                    $state => [
                        'data-form-state'   => $state,
                        'data-element_hide' => $is_default ? null : 'true',
                    ],
                ]
            );
            $html .= $is_default ? $state_html : $this->disable_inputs($state_html);
        }

        return $html;
    }

    /** Disables the inputs of a hidden state, so the form does not send them. */
    protected function disable_inputs(string $html): string
    {
        $tags = new WP_HTML_Tag_Processor($html);
        while ($tags->next_tag()) {
            if (in_array($tags->get_tag(), ['INPUT', 'TEXTAREA'], true)) {
                $tags->set_attribute('disabled', true);
            }
        }

        return $tags->get_updated_html();
    }
}
