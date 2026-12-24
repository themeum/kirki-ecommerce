<?php

/** Edit the visitor's own review: kirki-ecom-action type "edit-review", inside a review item. */

namespace Kirki\EcommerceElements\Renderers\Actions;

use Kirki\EcommerceElements\Renderers\Actions\Base\EcomAction;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * A "Change your review" button beside a review. A click goes to the review form on the page, which holds
 * the visitor's review (scripts/review/). Show it only on the visitor's own review (visibility condition
 * is_mine, set on the row that holds it).
 */
class EditReviewAction extends EcomAction
{
    protected function decorate(WP_HTML_Tag_Processor $tags, array $options)
    {
        if ('BUTTON' === $tags->get_tag()) {
            $tags->set_attribute('type', 'button');
        }
        $review_id = (int) ($options['kirki_ecommerce_review']['id'] ?? 0);
        if ($review_id) {
            $tags->set_attribute('data-review-id', (string) $review_id);
        }
    }
}
