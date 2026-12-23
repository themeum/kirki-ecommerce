<?php

/** Delete the visitor's own review: kirki-ecom-action type "delete-review", inside a review item. */

namespace Kirki\EcommerceElements\Renderers\Actions;

use Kirki\EcommerceElements\Renderers\Actions\Base\StatefulAction;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * States: default ("Delete") and confirm ("Delete this review?"). The page loads in default; the
 * first click shows confirm, the second deletes (scripts/review/), so there is no browser confirm().
 * Show it only on the visitor's own review (visibility condition is_mine); the server checks too.
 */
class DeleteReviewAction extends StatefulAction
{
    protected function decorate(WP_HTML_Tag_Processor $tags, array $options)
    {
        $tags->set_attribute('data-ecom-state', (string) ($options['ecom_action']['state'] ?? ''));
        $review_id = (int) ($options['kirki_ecommerce_review']['id'] ?? 0);
        if ($review_id) {
            $tags->set_attribute('data-review-id', (string) $review_id);
        }
    }
}
