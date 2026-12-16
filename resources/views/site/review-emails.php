<?php

/**
 * Review Request Emails Preference Template.
 *
 * @package Kirki\Ecommerce\Templates
 * @author Themeum <support@themeum.com>
 * @link https://themeum.com
 * @since 1.1.0
 */

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Supports\Template;
use Kirki\Ecommerce\App\Supports\Url;

use function Kirki\Ecommerce\Framework\view_data;

$user_id = (int) view_data('user_id');
$config  = [
    'userId'       => $user_id,
    'token'        => view_data('token'),
    'isSubscribed' => (bool) view_data('is_subscribed'),
];

Template::get_header();
?>

<div class="kecom-page-wrapper">
    <?php if (!$user_id) : ?>
        <main class="kecom-review-emails">
            <h1><?php esc_html_e('This link is not valid', 'kirki-ecommerce'); ?></h1>
            <p><?php esc_html_e('Open the link from your newest review request email.', 'kirki-ecommerce'); ?></p>
            <a class="kecom-btn kecom-btn-primary" href="<?php echo esc_url(Url::get_shop_url()); ?>"><?php esc_html_e('Browse Products', 'kirki-ecommerce'); ?></a>
        </main>
    <?php else : ?>
        <main class="kecom-review-emails" x-data="reviewEmails(<?php echo esc_attr(wp_json_encode($config)); ?>)" aria-live="polite">
            <h1><?php esc_html_e('Review request emails', 'kirki-ecommerce'); ?></h1>
            <p x-show="isSubscribed"<?php echo $config['isSubscribed'] ? '' : ' x-cloak'; ?>><?php esc_html_e('We ask for your opinion after a delivery. Do you want to stop these emails? You will still get the emails about your orders.', 'kirki-ecommerce'); ?></p>
            <p x-show="!isSubscribed"<?php echo $config['isSubscribed'] ? ' x-cloak' : ''; ?>><?php esc_html_e('You do not get review request emails. You still get the emails about your orders.', 'kirki-ecommerce'); ?></p>
            <p class="kecom-field-error" role="alert" x-show="error" x-text="error" x-cloak></p>
            <button type="button" class="kecom-btn kecom-btn-primary" x-show="isSubscribed" x-on:click="save(false)" x-bind:disabled="isSaving" x-bind:class="{ 'kecom-btn-loading': isSaving }"<?php echo $config['isSubscribed'] ? '' : ' x-cloak'; ?>><?php esc_html_e('Unsubscribe', 'kirki-ecommerce'); ?></button>
            <button type="button" class="kecom-btn kecom-btn-outline" x-show="!isSubscribed" x-on:click="save(true)" x-bind:disabled="isSaving" x-bind:class="{ 'kecom-btn-loading': isSaving }"<?php echo $config['isSubscribed'] ? ' x-cloak' : ''; ?>><?php esc_html_e('Subscribe again', 'kirki-ecommerce'); ?></button>
        </main>
    <?php endif; ?>
</div>

<?php Template::get_footer(); ?>
