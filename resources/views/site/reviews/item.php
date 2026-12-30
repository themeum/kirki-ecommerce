<?php

/**
 * Customer Review Template Part.
 *
 * @package Kirki\Ecommerce\Templates
 * @author Themeum <support@themeum.com>
 * @link https://themeum.com
 * @since 1.1.0
 *
 * @var array $data `review` is a ReviewResource array; the visitor's own review also has `status`, and `is_own` is true.
 */

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\Review\ReviewStatus;
use Kirki\Ecommerce\App\Supports\Facades\Settings;
use Kirki\Ecommerce\App\Supports\Icon;

use function Kirki\Ecommerce\Framework\include_view;

$review = $data['review'];
$review_id = (int) $review['id'];
$is_own = !empty($data['is_own']);
$status = $review['status'] ?? ReviewStatus::APPROVED;
$is_rejected = in_array($status, [ReviewStatus::SPAM, ReviewStatus::HIDDEN], true);
$can_reply = $is_own && $status === ReviewStatus::APPROVED;

if ($is_own) {
    $own_config = array_intersect_key($review, array_flip(['id', 'rating', 'title', 'content']));
    $store_name = (string) Settings::get('general.store_name', '');
    /* translators: %s: store name */
    $reply_label = $store_name !== '' ? sprintf(__('Reply to %s', 'kirki-ecommerce'), $store_name) : __('Reply to the store', 'kirki-ecommerce');
}
?>
<article class="kecom-review<?php echo $is_own ? ' kecom-review-own' : ''; ?>"<?php if ($is_own) : ?> x-data="ownReview(<?php echo esc_attr(wp_json_encode($own_config)); ?>)"<?php endif; ?>>
    <div class="kecom-review-view"<?php echo $is_own ? ' x-show="mode !== \'edit\'"' : ''; ?>>
        <div class="kecom-review-rating">
            <?php include_view('site.reviews.stars', ['rating' => $review['rating']]); ?>
            <?php if ($status === ReviewStatus::PENDING) : ?>
                <span class="kecom-badge kecom-badge-caution-light"><?php esc_html_e('Waiting for approval', 'kirki-ecommerce'); ?></span>
            <?php elseif ($is_rejected) : ?>
                <span class="kecom-badge kecom-badge-default"><?php esc_html_e('Not published', 'kirki-ecommerce'); ?></span>
            <?php endif; ?>
        </div>

        <?php if (!empty($review['title'])) : ?>
            <h3 class="kecom-review-title"><?php echo esc_html($review['title']); ?></h3>
        <?php endif; ?>

        <div class="kecom-review-meta">
            <span><?php echo esc_html($review['author_name']); ?></span>
            <span class="kecom-review-meta-dot" aria-hidden="true">&middot;</span>
            <time datetime="<?php echo esc_attr($review['created_at']); ?>"><?php echo esc_html(wp_date(get_option('date_format'), strtotime($review['created_at'] . ' UTC'))); ?></time>
            <?php if ($review['is_verified']) : ?>
                <span class="kecom-review-verified">
                    <?php Icon::render('badge-check', ['size' => 16]); ?>
                    <?php esc_html_e('Verified purchase', 'kirki-ecommerce'); ?>
                </span>
            <?php endif; ?>
            <?php if ($is_own) : ?>
                <span class="kecom-review-chip"><?php esc_html_e('Your review', 'kirki-ecommerce'); ?></span>
            <?php endif; ?>
        </div>

        <?php if (!empty($review['content'])) : ?>
            <?php $text_id = 'kecom-review-text-' . $review_id; ?>
            <div class="kecom-review-content" x-data="{ isLong: false, isOpen: false }" x-init="$nextTick(() => isLong = $refs.text.scrollHeight > $refs.text.clientHeight + 1)">
                <p class="kecom-review-text kecom-review-text-clamped" id="<?php echo esc_attr($text_id); ?>" x-ref="text" x-bind:class="{ 'kecom-review-text-clamped': !isOpen }"><?php echo nl2br(esc_html($review['content'])); ?></p>
                <button type="button" class="kecom-btn kecom-btn-link kecom-btn-sm" aria-controls="<?php echo esc_attr($text_id); ?>" x-show="isLong" x-cloak x-bind:aria-expanded="isOpen" x-on:click="isOpen = !isOpen" x-text="isOpen ? '<?php echo esc_js(__('Read less', 'kirki-ecommerce')); ?>' : '<?php echo esc_js(__('Read more', 'kirki-ecommerce')); ?>'"><?php esc_html_e('Read more', 'kirki-ecommerce'); ?></button>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($is_own) : ?>
        <template x-if="mode === 'edit'">
            <form class="kecom-review-inline-form" x-on:submit.prevent="saveReview()" x-on:keydown.escape.stop="closeForms()" novalidate>
                <fieldset class="kecom-review-stars">
                    <legend class="kecom-field-label"><?php esc_html_e('Your rating', 'kirki-ecommerce'); ?></legend>
                    <template x-for="star in 5" x-bind:key="star">
                        <label x-bind:class="{ 'active': star <= (hover || rating) }" x-on:mouseenter="hover = star" x-on:mouseleave="hover = 0">
                            <input type="radio" class="kecom-sr-only" name="kecom-own-rating" x-bind:value="star" x-bind:checked="rating === star" x-on:change="rating = star">
                            <span class="kecom-sr-only" x-text="star + ' / 5'"></span>
                            <?php Icon::render('star', ['size' => 28]); ?>
                        </label>
                    </template>
                </fieldset>
                <div class="kecom-field">
                    <label class="kecom-field-label" for="kecom-own-review-title"><?php esc_html_e('Review title (optional)', 'kirki-ecommerce'); ?></label>
                    <input type="text" class="kecom-input" id="kecom-own-review-title" maxlength="150" x-model="title" x-init="$nextTick(() => $el.focus())">
                </div>
                <div class="kecom-field" x-bind:class="{ 'kecom-field-error-state': contentError }">
                    <label class="kecom-field-label" for="kecom-own-review-content"><?php esc_html_e('Your review (optional)', 'kirki-ecommerce'); ?></label>
                    <textarea class="kecom-textarea" id="kecom-own-review-content" rows="4" maxlength="1500" x-model="content" x-on:input="contentError = ''" x-bind:aria-invalid="Boolean(contentError)"></textarea>
                    <span class="kecom-field-error" role="alert" x-show="contentError" x-text="contentError"></span>
                    <span class="kecom-review-muted" x-text="content.length + ' / 1500'"></span>
                </div>
                <p class="kecom-field-error" role="alert" x-show="error" x-text="error"></p>
                <div class="kecom-review-inline-actions">
                    <button type="submit" class="kecom-btn kecom-btn-primary kecom-btn-sm" x-bind:disabled="isSaving" x-bind:class="{ 'kecom-btn-loading': isSaving }"><?php esc_html_e('Save changes', 'kirki-ecommerce'); ?></button>
                    <button type="button" class="kecom-btn kecom-btn-outline kecom-btn-sm" x-on:click="closeForms()"><?php esc_html_e('Cancel', 'kirki-ecommerce'); ?></button>
                </div>
            </form>
        </template>
    <?php endif; ?>

    <?php if ($is_own || !empty($review['replies'])) : ?>
        <div class="kecom-review-thread"<?php echo $is_own ? ' x-ref="replies"' : ''; ?>>
            <?php foreach ($review['replies'] as $reply) : ?>
                <?php include_view('site.reviews.reply', ['reply' => $reply, 'is_own' => $is_own]); ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($is_own) : ?>
        <div class="kecom-review-actions" x-show="mode === 'view'">
            <?php if ($can_reply) : ?>
                <button type="button" class="kecom-review-link" x-on:click="openForm('reply')">
                    <?php Icon::render('reply', ['size' => 16]); ?>
                    <?php esc_html_e('Reply', 'kirki-ecommerce'); ?>
                </button>
            <?php endif; ?>
            <button type="button" class="kecom-review-link" x-on:click="openForm('edit')">
                <?php Icon::render('pen-line', ['size' => 16]); ?>
                <?php esc_html_e('Edit', 'kirki-ecommerce'); ?>
            </button>
            <?php if (!$is_rejected) : ?>
                <button type="button" class="kecom-review-link kecom-review-link-critical" x-on:click="openForm('delete')">
                    <?php Icon::render('trash-2', ['size' => 16]); ?>
                    <?php esc_html_e('Delete', 'kirki-ecommerce'); ?>
                </button>
            <?php endif; ?>
        </div>

        <?php if (!$is_rejected) : ?>
            <div class="kecom-review-confirm" x-show="mode === 'delete'" x-cloak x-on:keydown.escape.stop="closeForms()">
                <span class="kecom-review-confirm-text"><?php esc_html_e('Delete this review? You cannot undo this.', 'kirki-ecommerce'); ?></span>
                <button type="button" class="kecom-btn kecom-btn-destructive kecom-btn-sm" x-on:click="deleteReview()" x-bind:disabled="isSaving" x-bind:class="{ 'kecom-btn-loading': isSaving }"><?php esc_html_e('Delete review', 'kirki-ecommerce'); ?></button>
                <button type="button" class="kecom-btn kecom-btn-outline kecom-btn-sm" x-on:click="closeForms()"><?php esc_html_e('Keep', 'kirki-ecommerce'); ?></button>
                <p class="kecom-field-error" role="alert" x-show="error" x-text="error"></p>
            </div>
        <?php endif; ?>

        <?php if ($can_reply) : ?>
            <template x-if="mode === 'reply'">
                <?php include_view('site.reviews.reply-form', ['id' => 'kecom-review-reply-new', 'label' => $reply_label, 'submit' => __('Post reply', 'kirki-ecommerce')]); ?>
            </template>
        <?php endif; ?>
    <?php endif; ?>
</article>
