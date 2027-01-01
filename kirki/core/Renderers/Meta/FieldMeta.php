<?php

/** Form field and message metas. */

namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Input\RatingInput;
use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * properties.field names the field, as on its kirki-ecom-input. The form script fills them:
 *
 * - field-error:  the browser check's or the server's (422) message; hidden while empty.
 * - field-count:  "42 / 1500" while the shopper types (the field's maxlength).
 * - rating-label: the word of the picked rating ("Very good"), empty while none is picked.
 * - popup-error: a popup failure message, independent of form fields.
 * - form-message: the server's message after a submit (properties.field not used).
 */
class FieldMeta extends EcomMeta
{
    public function render(array $props): string
    {
        $options = $props['options'] ?? [];
        $field   = sanitize_key((string) ($this->element['properties']['field'] ?? ''));
        $form    = (array) ($options['ecom_form'] ?? []);
        $rules   = (array) ($form['fields'][$field] ?? []);
        $value   = (string) ($form['values'][$field] ?? '');
        $html    = parent::render(array_merge($props, ['options' => array_merge($options, ['ecom_field_value' => $this->text($rules, $value)])]));
        $tags    = new WP_HTML_Tag_Processor($html);

        if (!$tags->next_tag()) {
            return $html;
        }

        if ('popup-error' !== $this->type) {
            $tags->set_attribute('data-field', $field);
        }
        if ('field-count' === $this->type && isset($rules['maxlength'])) {
            $tags->set_attribute('data-max', (string) (int) $rules['maxlength']);
        }
        if ('field-error' === $this->type || 'popup-error' === $this->type) {
            $tags->set_attribute('role', 'alert');
        }
        if ('field-error' === $this->type) {
            $tags->set_attribute('data-element_hide', 'true');
        }
        if ('form-message' === $this->type) {
            $tags->set_attribute('aria-live', 'polite');
        }

        return $tags->get_updated_html();
    }

    protected function value(array $options): ?string
    {
        return $options['ecom_field_value'] ?? null;
    }

    /**
     * @param array  $rules See EcomForm::fields().
     * @param string $value The field's value.
     * @return string|null The text the meta starts with; null keeps the designed text (the canvas sample).
     */
    protected function text(array $rules, string $value): ?string
    {
        switch ($this->type) {
            case 'field-count':
                return isset($rules['maxlength']) ? sprintf('%d / %d', mb_strlen($value), (int) $rules['maxlength']) : null;
            case 'rating-label':
                return RatingInput::labels()[(int) $value] ?? '';
            case 'popup-error':
            case 'field-error':
            case 'form-message':
                return '';
            default:
                return null;
        }
    }
}
