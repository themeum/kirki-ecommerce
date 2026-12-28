<?php

/**
 * Inline Review Reply Form Template Part.
 *
 * @package Kirki\Ecommerce\Templates
 * @author Themeum <support@themeum.com>
 * @link https://themeum.com
 * @since 1.1.0
 *
 * Works inside the ownReview Alpine component. It posts a new reply, or saves the reply in `editingReplyId`.
 *
 * @var array $data `id` of the text box, its `label`, and the `submit` button text.
 */

defined('ABSPATH') || exit;
?>
<form class="kecom-review-inline-form kecom-review-reply-form" x-on:submit.prevent="saveReply()" x-on:keydown.escape.stop="closeForms()" novalidate>
    <label class="kecom-field-label" for="<?php echo esc_attr($data['id']); ?>"><?php echo esc_html($data['label']); ?></label>
    <textarea class="kecom-textarea" id="<?php echo esc_attr($data['id']); ?>" rows="3" maxlength="1500" x-model="replyDraft" x-init="$nextTick(() => $el.focus())" placeholder="<?php esc_attr_e('Write a public reply', 'kirki-ecommerce'); ?>"></textarea>
    <p class="kecom-field-error" role="alert" x-show="error" x-text="error"></p>
    <div class="kecom-review-inline-actions">
        <button type="submit" class="kecom-btn kecom-btn-primary kecom-btn-sm" x-bind:disabled="isSaving || replyDraft.trim() === ''" x-bind:class="{ 'kecom-btn-loading': isSaving }"><?php echo esc_html($data['submit']); ?></button>
        <button type="button" class="kecom-btn kecom-btn-outline kecom-btn-sm" x-on:click="closeForms()"><?php esc_html_e('Cancel', 'kirki-ecommerce'); ?></button>
    </div>
</form>
