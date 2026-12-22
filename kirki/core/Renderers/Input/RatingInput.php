<?php

/** Star rating input: kirki-ecom-input type "rating". */

namespace Kirki\EcommerceElements\Renderers\Input;

use Kirki\EcommerceElements\Renderers\Input\Base\EcomInput;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * A container (role radiogroup) whose children with data-rating-value="1".."5" are the stars, so the
 * designer can use any icon. It holds a hidden input with the field's name, which the form script
 * sends. The script (scripts/form/rating.js) moves the value on a click and with the arrow keys and
 * puts data-rating-active on the stars up to the value; a kirki-ecom-meta of type rating-label shows
 * the word of the value (data-rating-labels).
 */
class RatingInput extends EcomInput
{
    public function render(array $props): string
    {
        $options = $props['options'] ?? [];
        $form    = (array) ($options['ecom_form'] ?? []);
        $rules   = (array) ($form['fields'][$this->field] ?? []);
        $value   = (int) ($form['values'][$this->field] ?? 0);
        $html    = (string) call_user_func($props['generate_element'], $this->element, $options);
        $tags    = new WP_HTML_Tag_Processor($html);

        if (!$tags->next_tag()) {
            return $html;
        }

        $tags->set_attribute('kirki-ecom-input', $this->type);
        $tags->set_attribute('data-field', $this->field);
        $tags->set_attribute('role', 'radiogroup');
        $tags->set_attribute('data-initial-rating', (string) $value);
        $tags->set_attribute('data-rating-labels', (string) wp_json_encode(static::labels()));
        if (!empty($rules['required'])) {
            $tags->set_attribute('aria-required', 'true');
        }

        // The stars: one radio each; the picked one (or the first when none) is the tab stop.
        while ($tags->next_tag()) {
            $star = (int) $tags->get_attribute('data-rating-value');
            if ($star < 1) {
                continue;
            }

            $tags->set_attribute('role', 'radio');
            $tags->set_attribute('aria-checked', $star === $value ? 'true' : 'false');
            $tags->set_attribute('aria-label', static::labels()[$star] ?? (string) $star);
            $tags->set_attribute('tabindex', $star === max(1, $value) ? '0' : '-1');
            if ($star <= $value) {
                $tags->set_attribute('data-rating-active', 'true');
            }
        }
        $html = $tags->get_updated_html();

        $end    = strrpos($html, '</');
        $hidden = sprintf('<input type="hidden" name="%s" value="%s">', esc_attr($this->field), $value ? (string) $value : '');

        return false === $end ? $html . $hidden : substr_replace($html, $hidden, $end, 0);
    }

    /** @return array<int, string> The word shown for each value. */
    public static function labels(): array
    {
        return [
            1 => __('Poor', 'kirki-ecommerce'),
            2 => __('Fair', 'kirki-ecommerce'),
            3 => __('Good', 'kirki-ecommerce'),
            4 => __('Very good', 'kirki-ecommerce'),
            5 => __('Excellent', 'kirki-ecommerce'),
        ];
    }
}
