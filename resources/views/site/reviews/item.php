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
use Kirki\Ecommerce\App\Supports\Icon;

use function Kirki\Ecommerce\Framework\include_view;

$review = $data['review'];
$is_own = !empty($data['is_own']);
$status = $review['status'] ?? ReviewStatus::APPROVED;
$is_edited = $review['updated_at'] && strtotime($review['updated_at'] . ' UTC') > strtotime($review['created_at'] . ' UTC');
$is_rejected = in_array($status, [ReviewStatus::SPAM, ReviewStatus::HIDDEN], true);

$format_date = fn($date) => wp_date(get_option('date_format'), strtotime($date . ' UTC'));
?>
<article class="kecom-review">
    <div>
        <div class="kecom-review-name">
            <?php echo esc_html($review['author_name']); ?>
            <?php if ($is_own) : ?>
                <span class="kecom-review-muted"><?php esc_html_e('(you)', 'kirki-ecommerce'); ?></span>
            <?php endif; ?>
            <?php if ($review['is_verified']) : ?>
                <span class="kecom-review-verified" role="img" aria-label="<?php esc_attr_e('Verified Buyer', 'kirki-ecommerce'); ?>" title="<?php esc_attr_e('Verified Buyer', 'kirki-ecommerce'); ?>">
                    <?php Icon::render('badge-check'); ?>
                </span>
            <?php endif; ?>
        </div>
        <time class="kecom-review-date" datetime="<?php echo esc_attr($review['created_at']); ?>"><?php echo esc_html($format_date($review['created_at'])); ?></time>
        <?php if ($is_edited) : ?>
            <time class="kecom-review-date" datetime="<?php echo esc_attr($review['updated_at']); ?>">
                <?php /* translators: %s: date */ ?>
                <?php printf(esc_html__('Edited on %s', 'kirki-ecommerce'), esc_html($format_date($review['updated_at']))); ?>
            </time>
        <?php endif; ?>
    </div>

    <div class="kecom-review-body">
        <div class="kecom-review-rating">
            <?php include_view('site.reviews.stars', ['rating' => $review['rating']]); ?>
            <?php if (empty($review['title']) && empty($review['content'])) : ?>
                <span class="kecom-review-muted"><?php esc_html_e('Rating only, no written review', 'kirki-ecommerce'); ?></span>
            <?php endif; ?>
            <?php if ($status === ReviewStatus::PENDING) : ?>
                <span class="kecom-badge kecom-badge-caution-light"><?php esc_html_e('Waiting for approval', 'kirki-ecommerce'); ?></span>
            <?php elseif ($is_rejected) : ?>
                <span class="kecom-badge kecom-badge-default"><?php esc_html_e('Not published', 'kirki-ecommerce'); ?></span>
            <?php endif; ?>
        </div>

        <?php if (!empty($review['title'])) : ?>
            <h3 class="kecom-review-title"><?php echo esc_html($review['title']); ?></h3>
        <?php endif; ?>
        <?php if (!empty($review['content'])) : ?>
            <?php $text_id = 'kecom-review-text-' . (int) $review['id']; ?>
            <div class="kecom-review-content" x-data="{ isLong: false, isOpen: false }" x-init="$nextTick(() => isLong = $refs.text.scrollHeight > $refs.text.clientHeight + 1)">
                <p class="kecom-review-text kecom-review-text-clamped" id="<?php echo esc_attr($text_id); ?>" x-ref="text" x-bind:class="{ 'kecom-review-text-clamped': !isOpen }"><?php echo nl2br(esc_html($review['content'])); ?></p>
                <button type="button" class="kecom-btn kecom-btn-link kecom-btn-sm" aria-controls="<?php echo esc_attr($text_id); ?>" x-show="isLong" x-cloak x-bind:aria-expanded="isOpen" x-on:click="isOpen = !isOpen" x-text="isOpen ? '<?php echo esc_js(__('Read less', 'kirki-ecommerce')); ?>' : '<?php echo esc_js(__('Read more', 'kirki-ecommerce')); ?>'"><?php esc_html_e('Read more', 'kirki-ecommerce'); ?></button>
            </div>
        <?php endif; ?>

        <?php if ($is_own) : ?>
            <div class="kecom-review-actions">
                <button type="button" class="kecom-review-link" x-on:click="openWindow()">
                    <?php Icon::render('pen-line', ['size' => 14]); ?>
                    <?php esc_html_e('Change your review', 'kirki-ecommerce'); ?>
                </button>
                <?php if (!$is_rejected) : ?>
                    <button type="button" class="kecom-review-link kecom-review-link-critical" x-on:click="$refs.deleteDialog.showModal()">
                        <?php Icon::render('trash-2', ['size' => 14]); ?>
                        <?php esc_html_e('Delete', 'kirki-ecommerce'); ?>
                    </button>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php foreach ($review['replies'] as $reply) : ?>
            <div class="kecom-review-reply">
                <div class="kecom-review-reply-head">
                    <span class="kecom-review-reply-name"><?php echo esc_html($reply['author_name'] ?: get_bloginfo('name')); ?></span>
                    <time class="kecom-review-date" datetime="<?php echo esc_attr($reply['created_at']); ?>"><?php echo esc_html($format_date($reply['created_at'])); ?></time>
                </div>
                <p class="kecom-review-text"><?php echo nl2br(esc_html($reply['content'])); ?></p>
            </div>
        <?php endforeach; ?>
    </div>
</article>
