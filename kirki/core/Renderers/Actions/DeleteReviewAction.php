<?php

/** Delete the visitor's own review: kirki-ecom-action type "delete-review", inside a review item. */

namespace Kirki\EcommerceElements\Renderers\Actions;

use Kirki\EcommerceElements\Renderers\Actions\Base\StatefulAction;
use Kirki\EcommerceElements\Renderers\Traits\OpensGlobalAssets;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * The button keeps its default label and opens the shared confirmation asset.
 * Older pages wrap the label in an action-state item. StatefulAction supplies
 * the default state so that item still renders alongside newer plain labels.
 */
class DeleteReviewAction extends StatefulAction
{
    use OpensGlobalAssets;

    protected const DEFAULT_POPUP = 'delete-review';

    protected function decorate(WP_HTML_Tag_Processor $tags, array $options)
    {
        $tags->set_attribute('data-ecom-state', (string) ($options['ecom_action']['state'] ?? ''));
        $review_id = (int) ($options['kirki_ecommerce_review']['id'] ?? 0);
        if ($review_id) {
            if (!isset($this->element['properties']['settings']['popup'])) {
                $this->element['properties']['settings']['popup'] = static::DEFAULT_POPUP;
            }
            $this->add_global_assets($tags, ['popup']);
            $tags->set_attribute('aria-haspopup', 'dialog');
            $tags->set_attribute('data-review-id', (string) $review_id);
        }
    }
}
