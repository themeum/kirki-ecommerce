<?php

/**
 * Review Window Template Part.
 *
 * @package Kirki\Ecommerce\Templates
 * @author Themeum <support@themeum.com>
 * @link https://themeum.com
 * @since 1.1.0
 *
 * A button opens it with the kecom-review-open event. Print it one time on a page. Guests and stores with reviews off get nothing.
 */

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Services\ReviewService;
use Kirki\Ecommerce\App\Supports\Icon;

use function Kirki\Ecommerce\Framework\app;

if (!is_user_logged_in() || !app(ReviewService::class)->is_enabled()) {
    return;
}
?>
<dialog class="kecom-modal-content kecom-review-dialog" x-data="reviewModal()" x-on:kecom-review-open.window="open($event.detail)" x-on:close="handleClosed()" x-on:mousedown.self="close()" aria-labelledby="kecom-review-window-title">
    <form class="kecom-review-form" x-on:submit.prevent="submit()" novalidate>
        <div class="kecom-modal-header">
            <h2 class="kecom-modal-header-title" id="kecom-review-window-title" x-text="heading"></h2>
            <button type="button" class="kecom-modal-header-close" x-on:click="close()" aria-label="<?php esc_attr_e('Close', 'kirki-ecommerce'); ?>">
                <?php Icon::render('x', ['size' => 16]); ?>
            </button>
        </div>

        <div class="kecom-modal-body">
            <p class="kecom-review-muted" x-show="entries.length > 1 && !isEditing"><?php esc_html_e('Rate the products you want. Products with no rating are skipped.', 'kirki-ecommerce'); ?></p>

            <template x-for="(entry, index) in entries" x-bind:key="entry.product_id">
                <div class="kecom-review-entry">
                    <div class="kecom-review-entry-product">
                        <img x-bind:src="entry.image" alt="" width="56" height="56">
                        <div class="kecom-review-entry-info">
                            <template x-if="entry.purchase">
                                <span class="kecom-review-muted" x-text="purchaseLine(entry.purchase)"></span>
                            </template>
                            <div class="kecom-review-entry-title" x-text="entry.product_title"></div>
                            <template x-if="entry.purchase && entry.purchase.variant">
                                <span class="kecom-review-muted" x-text="entry.purchase.variant"></span>
                            </template>
                            <template x-if="!entry.purchase">
                                <span class="kecom-review-muted"><?php esc_html_e('Not a verified purchase. Your review will show without the Verified purchase badge.', 'kirki-ecommerce'); ?></span>
                            </template>
                        </div>
                    </div>

                    <fieldset class="kecom-review-stars">
                        <legend class="kecom-field-label"><?php esc_html_e('Your rating', 'kirki-ecommerce'); ?> <span class="kecom-sr-only" x-text="entry.product_title"></span></legend>
                        <template x-for="star in 5" x-bind:key="star">
                            <label x-bind:class="{ 'active': star <= (entry.hover || entry.rating) }" x-on:mouseenter="entry.hover = star" x-on:mouseleave="entry.hover = 0">
                                <input type="radio" class="kecom-sr-only" x-bind:name="'kecom-rating-' + index" x-bind:value="star" x-bind:checked="entry.rating === star" x-on:change="entry.rating = star">
                                <span class="kecom-sr-only" x-text="star + ' / 5, ' + ratingWord(star)"></span>
                                <?php Icon::render('star', ['size' => 28]); ?>
                            </label>
                        </template>
                        <span class="kecom-review-muted" aria-hidden="true" x-text="ratingWord(entry.hover || entry.rating)"></span>
                    </fieldset>

                    <div class="kecom-review-entry-fields" x-show="entry.rating > 0 || entries.length === 1">
                        <div class="kecom-field">
                            <label class="kecom-field-label" x-bind:for="'kecom-review-title-' + index"><?php esc_html_e('Review title (optional)', 'kirki-ecommerce'); ?></label>
                            <input type="text" class="kecom-input" maxlength="150" x-bind:id="'kecom-review-title-' + index" x-model="entry.title" placeholder="<?php esc_attr_e('Sum up your experience', 'kirki-ecommerce'); ?>">
                        </div>
                        <div class="kecom-field" x-bind:class="{ 'kecom-field-error-state': entry.error }">
                            <label class="kecom-field-label" x-bind:for="'kecom-review-content-' + index"><?php esc_html_e('Your review (optional)', 'kirki-ecommerce'); ?></label>
                            <textarea class="kecom-textarea" rows="4" maxlength="1500" x-bind:id="'kecom-review-content-' + index" x-model="entry.content" x-on:input="entry.error = ''" x-bind:aria-invalid="Boolean(entry.error)" placeholder="<?php esc_attr_e('What did you like or dislike? How do you use it?', 'kirki-ecommerce'); ?>"></textarea>
                            <span class="kecom-field-error" role="alert" x-show="entry.error" x-text="entry.error"></span>
                            <span class="kecom-review-muted" x-text="entry.content.length + ' / 1500'"></span>
                        </div>
                    </div>
                </div>
            </template>

            <div class="kecom-review-hp" aria-hidden="true">
                <label><?php esc_html_e('Leave this field empty', 'kirki-ecommerce'); ?> <input type="text" name="website" tabindex="-1" autocomplete="off" x-model="website"></label>
            </div>

            <p class="kecom-field-error" role="alert" x-show="error" x-text="error"></p>
        </div>

        <div class="kecom-modal-footer">
            <button type="button" class="kecom-btn kecom-btn-outline" x-on:click="close()"><?php esc_html_e('Cancel', 'kirki-ecommerce'); ?></button>
            <button type="submit" class="kecom-btn kecom-btn-primary" x-bind:disabled="ratedEntries.length === 0 || isSaving" x-bind:class="{ 'kecom-btn-loading': isSaving }" x-text="submitLabel"></button>
        </div>
    </form>
</dialog>
