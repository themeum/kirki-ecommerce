<?php

/** The write-a-review button: kirki-ecom-action type "submit-review". */

namespace Kirki\EcommerceElements\Renderers\Actions;

use Kirki\EcommerceElements\Renderers\Actions\Base\StatefulAction;
use Kirki\EcommerceElements\Renderers\Traits\OpensGlobalAssets;
use Kirki\EcommerceElements\Resource\ReviewResource;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * States from the visitor's eligibility for the page's product (ReviewResource::eligibility()):
 * write (can review), login (must log in), blocked (other reasons; the review-notice meta shows why). With an
 * order that is not delivered yet the button is hidden: a separate notice element explains (condition
 * has_open_order, review-order meta).
 * Reviews off, no product, or the visitor already has a review: the button is hidden, not left out
 * (the review has its own "Change your review" button, EditReviewAction). scripts/review/ handles a click: write opens
 * the global asset of settings.popup (review-form-popup, data-ecom-popup with data-product-id; OpensGlobalAssets), or
 * without one goes to a review form on the page; login goes to the login page.
 */
class SubmitReviewAction extends StatefulAction
{
    use OpensGlobalAssets;

    protected function default_state(): string
    {
        return 'write';
    }

    /**
     * With no state the button is still rendered, hidden (data-element_hide), so scripts/review/review.js
     * can replace it with the visible one after the visitor's review is deleted.
     */
    public function render(array $props): string
    {
        $html = parent::render($props);
        if ('' !== $html) {
            return $html;
        }

        $props['options']['ecom_review_hidden'] = true;

        return parent::render($props);
    }

    protected function state(array $options): string
    {
        if (!empty($options['ecom_review_hidden'])) {
            return $this->default_state();
        }

        $eligibility = ReviewResource::eligibility((int) ($options['kirki_ecommerce_product']['id'] ?? 0));
        if ($eligibility['has_own_review']) {
            return '';
        }
        if ($eligibility['can_review']) {
            return 'write';
        }

        switch ($eligibility['reason']) {
            case 'login_required':
                return 'login';
            case 'disabled':
            case 'product_unavailable':
                return '';
            default:
                return $eligibility['open_order'] ? '' : 'blocked';
        }
    }

    protected function decorate(WP_HTML_Tag_Processor $tags, array $options)
    {
        $tags->set_attribute('data-ecom-state', (string) ($options['ecom_action']['state'] ?? ''));
        $this->add_global_assets($tags, ['popup']);
        $this->add_product_attributes($tags, $options);
        if (!empty($options['ecom_review_hidden'])) {
            $tags->set_attribute('data-element_hide', 'true');
        }
    }
}