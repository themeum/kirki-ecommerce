<?php

/**
 * Star Rating Template Part.
 *
 * @package Kirki\Ecommerce\Templates
 * @author Themeum <support@themeum.com>
 * @link https://themeum.com
 * @since 1.1.0
 *
 * @var array $data `rating` from 0 to 5; optional `count` of reviews for the text alternative, and icon `size`.
 */

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Supports\Icon;

$rating = (float) ($data['rating'] ?? 0);
$count  = (int) ($data['count'] ?? 0);
$size   = (int) ($data['size'] ?? 16);

/* translators: %s: rating, for example 4.3 */
$label = sprintf(__('Rated %s out of 5', 'kirki-ecommerce'), number_format_i18n($rating, floor($rating) === $rating ? 0 : 1));

if ($count > 0) {
    $label = sprintf(
        /* translators: 1: average rating, for example 4.3; 2: number of reviews */
        _n('Rated %1$s out of 5 from %2$s review', 'Rated %1$s out of 5 from %2$s reviews', $count, 'kirki-ecommerce'),
        number_format_i18n($rating, 1),
        number_format_i18n($count)
    );
}
?>
<span class="kecom-stars" role="img" aria-label="<?php echo esc_attr($label); ?>">
    <span class="kecom-stars-row">
        <?php for ($star = 0; $star < 5; $star++) : ?>
            <?php Icon::render('star', ['size' => $size]); ?>
        <?php endfor; ?>
    </span>
    <span class="kecom-stars-row kecom-stars-fill" style="width: <?php echo esc_attr(round($rating / 5 * 100, 1)); ?>%;">
        <?php for ($star = 0; $star < 5; $star++) : ?>
            <?php Icon::render('star', ['size' => $size]); ?>
        <?php endfor; ?>
    </span>
</span>
