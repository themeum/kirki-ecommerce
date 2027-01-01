<?php

/** Edit the visitor's own review: kirki-ecom-action type "edit-review", inside a review item. */

namespace Kirki\EcommerceElements\Renderers\Actions;

use Kirki\EcommerceElements\GlobalAssets\GlobalAssetRegistry;
use Kirki\EcommerceElements\Renderers\Actions\Base\EcomAction;
use Kirki\EcommerceElements\Renderers\Instance\InstanceFactory;
use Kirki\EcommerceElements\Renderers\Traits\OpensGlobalAssets;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * A "Change your review" button beside a review. Show it only on the visitor's own review (visibility condition
 * is_mine, set on the row that holds it). With settings.popup (review-form-popup), the INLINE_VARIANT variant of
 * that asset renders hidden right after the button, in a data-ecom-inline-form container, with the visitor's
 * review filled in; a click hides the review and shows the form in its place (scripts/review/). The write button
 * (SubmitReviewAction) opens the asset's base variant as a popup. Without settings.popup a click goes to a review
 * form on the page.
 */
class EditReviewAction extends EcomAction
{
    use OpensGlobalAssets;

    public const INLINE_FORM_ATTRIBUTE = 'data-ecom-inline-form';

    public const INLINE_VARIANT = 'inline';

    public function render(array $props): string
    {
        $html = parent::render($props);
        if ('' === $this->inline_variant()) {
            return $html;
        }

        $form = InstanceFactory::make(
            [
                'properties' => array_merge(
                    GlobalAssetRegistry::reference($this->popup()),
                    ['assetVariantId' => $this->inline_variant()]
                ),
            ]
        )->render_asset($props['options'] ?? []);
        if ('' === $form) {
            return $html;
        }

        return $html . sprintf('<div %s hidden>%s</div>', static::INLINE_FORM_ATTRIBUTE, $form);
    }

    protected function decorate(WP_HTML_Tag_Processor $tags, array $options)
    {
        if ('BUTTON' === $tags->get_tag()) {
            $tags->set_attribute('type', 'button');
        }
        $review_id = (int) ($options['kirki_ecommerce_review']['id'] ?? 0);
        if ($review_id) {
            $tags->set_attribute('data-review-id', (string) $review_id);
        }
        $this->add_product_attributes($tags, $options);
    }

    /** The asset of settings.popup, '' when it is not a global asset. */
    protected function popup(): string
    {
        $asset_id = (string) ($this->element['properties']['settings']['popup'] ?? '');

        return GlobalAssetRegistry::has($asset_id) ? $asset_id : '';
    }

    /** The variant of the popup asset that renders in place, '' without a popup asset. */
    protected function inline_variant(): string
    {
        return '' === $this->popup() ? '' : static::INLINE_VARIANT;
    }
}
