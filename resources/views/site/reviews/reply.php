<?php

/**
 * Review Reply Template Part.
 *
 * @package Kirki\Ecommerce\Templates
 * @author Themeum <support@themeum.com>
 * @link https://themeum.com
 * @since 1.1.0
 *
 * @var array $data `reply` is a ReviewReplyResource array; `is_own` is true when the visitor wrote the review.
 */

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\Review\ReviewReplyAuthor;

use function Kirki\Ecommerce\Framework\include_view;

$reply = $data['reply'];
$is_own = !empty($data['is_own']);
$reply_id = (int) $reply['id'];
$is_customer = $reply['author_type'] === ReviewReplyAuthor::CUSTOMER;
$can_manage = $is_own && $is_customer;

if ($is_customer && $is_own) {
    $label = __('Your reply', 'kirki-ecommerce');
} elseif ($is_customer) {
    /* translators: %s: name of the customer who wrote the review */
    $label = sprintf(__('Reply from %s', 'kirki-ecommerce'), $reply['author_name']);
} elseif ($reply['author_name'] !== '') {
    /* translators: %s: store name */
    $label = sprintf(__('Reply from %s', 'kirki-ecommerce'), $reply['author_name']);
} else {
    $label = __('Reply from the store', 'kirki-ecommerce');
}
?>
<div class="kecom-review-reply" id="kecom-review-reply-<?php echo esc_attr($reply_id); ?>">
    <div class="kecom-review-meta">
        <span class="kecom-review-reply-name"><?php echo esc_html($label); ?></span>
        <span class="kecom-review-meta-dot" aria-hidden="true">&middot;</span>
        <time datetime="<?php echo esc_attr($reply['created_at']); ?>"><?php echo esc_html(wp_date(get_option('date_format'), strtotime($reply['created_at'] . ' UTC'))); ?></time>
        <?php if ($can_manage) : ?>
            <div class="kecom-review-menu">
                <?php
                include_view('site.components.popover', [
                    'trigger_label' => __('Reply options', 'kirki-ecommerce'),
                    'trigger_icon'  => 'ellipsis',
                    'items'         => [
                        ['label' => __('Edit', 'kirki-ecommerce'), 'icon' => 'pen-line', 'click' => 'editReply(' . $reply_id . ', ' . wp_json_encode($reply['content']) . ')'],
                        ['label' => __('Delete', 'kirki-ecommerce'), 'icon' => 'trash-2', 'click' => 'askDeleteReply(' . $reply_id . ')', 'is_danger' => true],
                    ],
                ]);
                ?>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($can_manage) : ?>
        <div class="kecom-review-reply-view" x-show="editingReplyId !== <?php echo esc_attr($reply_id); ?>">
    <?php endif; ?>

    <p class="kecom-review-text"><?php echo nl2br(esc_html($reply['content'])); ?></p>

    <?php if ($can_manage) : ?>
            <div class="kecom-review-confirm" x-show="confirmReplyId === <?php echo esc_attr($reply_id); ?>" x-cloak>
                <span class="kecom-review-confirm-text"><?php esc_html_e('Delete this reply? You cannot undo this.', 'kirki-ecommerce'); ?></span>
                <button type="button" class="kecom-btn kecom-btn-destructive kecom-btn-sm" x-on:click="deleteReply(<?php echo esc_attr($reply_id); ?>)" x-bind:disabled="isSaving" x-bind:class="{ 'kecom-btn-loading': isSaving }"><?php esc_html_e('Delete reply', 'kirki-ecommerce'); ?></button>
                <button type="button" class="kecom-btn kecom-btn-outline kecom-btn-sm" x-on:click="closeForms()"><?php esc_html_e('Keep', 'kirki-ecommerce'); ?></button>
                <p class="kecom-field-error" role="alert" x-show="error" x-text="error"></p>
            </div>
        </div>
        <template x-if="editingReplyId === <?php echo esc_attr($reply_id); ?>">
            <?php include_view('site.reviews.reply-form', ['id' => 'kecom-review-reply-edit-' . $reply_id, 'label' => __('Edit your reply', 'kirki-ecommerce'), 'submit' => __('Save reply', 'kirki-ecommerce')]); ?>
        </template>
    <?php endif; ?>
</div>
