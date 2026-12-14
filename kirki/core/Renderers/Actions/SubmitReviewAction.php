<?php

/** The write-a-review button: kirki-ecom-action type "submit-review". */

namespace Kirki\EcommerceElements\Renderers\Actions;

use Kirki\EcommerceElements\Renderers\Actions\Base\StatefulAction;
use Kirki\EcommerceElements\Resource\ReviewResource;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * States from the visitor's eligibility for the page's product (ReviewResource::eligibility()):
 * write (can review), login (must log in), blocked (other reasons; the review-notice meta shows why).
 * Reviews off, no product, or the visitor already has a review: nothing (the review has its own
 * "Change your review" button, EditReviewAction). scripts/review/ handles a click: write goes to the
 * review form on the page, login to the login page.
 */
class SubmitReviewAction extends StatefulAction
{
    protected function default_state(): string
    {
        return 'write';
    }

    protected function state(array $options): string
    {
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
                return 'blocked';
        }
    }

    protected function decorate(WP_HTML_Tag_Processor $tags, array $options)
    {
        $tags->set_attribute('data-ecom-state', (string) ($options['ecom_action']['state'] ?? ''));
    }
}
