<?php

/**
 * Account Dashboard Page Template.
 *
 * @package Kirki\Ecommerce\Templates
 * @author Themeum <support@themeum.com>
 * @link https://themeum.com
 * @since 1.0.0
 */

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Supports\Icon;
use Kirki\Ecommerce\App\Supports\Template;
use Kirki\Ecommerce\App\Supports\Url;
use Kirki\Ecommerce\App\Wordpress\User;

use function Kirki\Ecommerce\Framework\include_view;
use function Kirki\Ecommerce\Framework\session;
use function Kirki\Ecommerce\Framework\view_data;

/**
 * @var Kirki\Ecommerce\App\Wordpress\User $user
 * @var Kirki\Ecommerce\App\Models\Customer $customer
 * @var array $orders
 */
$user = view_data('user');
$customer = view_data('customer');
$orders = view_data('orders', []);

$display_name = $user->get_display_name() ?: $user->get_username() ?: __('Customer', 'kirki-ecommerce');
$user_email = $user->get_email() ?: '';

$billing_address = $customer ? $customer->get_billing_address() : null;
$shipping_address = $customer ? $customer->get_shipping_address() : null;
$register_since = $user ? gmdate('M j, Y', strtotime($user->get()->user_registered)) : '';
$email_verified = $user->email_verified();
$verification_sent_at = $user->get_email_verification_sent_at();
$cooldown_duration = MINUTE_IN_SECONDS * 2;
$cooldown_remaining = 0;
if ($verification_sent_at && (time() - $verification_sent_at) < $cooldown_duration) {
    $cooldown_remaining = $cooldown_duration - (time() - $verification_sent_at);
}
$has_sent_verification = !empty($verification_sent_at);
?>

<?php Template::get_header(); ?>

<div class="kecom-page-wrapper">
    <div class="kecom-account-page">
        <!-- Account Center 2-Column Grid -->
        <div class="kecom-account-grid">
            <!-- Left Sidebar Navigation -->
            <?php include_view('site.account.sidebar'); ?>

            <!-- Right Content Area -->
            <main class="kecom-account-content">
                <div class="kecom-account-dashboard" x-data="accountDashboard(<?php echo (int) $cooldown_remaining; ?>, <?php echo $has_sent_verification ? 'true' : 'false'; ?>)">

                    <?php if (session()->has('errors')) : ?>
                        <div class="kecom-alert kecom-alert-error kecom-mb-10">
                            <?php Icon::render('information-fill', ['size' => 20]); ?>
                            <?php foreach (session('errors') as $error) : ?>
                                <p><?php echo esc_html($error); ?></p>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <?php if (session()->has('success')) : ?>
                        <div class="kecom-alert kecom-alert-success kecom-mb-10">
                            <?php Icon::render('information-fill', ['size' => 20]); ?>
                            <p><?php echo esc_html(session('success')); ?></p>
                        </div>
                    <?php endif; ?>

                    <?php if (!$email_verified) : ?>
                    <div class="kecom-alert kecom-alert-info kecom-mb-10">
                        <?php Icon::render('information-fill', ['size' => 20]); ?>
                        <p x-show="!verificationSent"><?php esc_html_e('Confirm your email address to check for past orders and link them to your account', 'kirki-ecommerce'); ?></p>
                        <p x-show="verificationSent" x-cloak><?php esc_html_e('A confirmation link has been sent to your email address. Please check your inbox', 'kirki-ecommerce'); ?></p>

                        <button type="button" class="kecom-alert-action" x-on:click="resendVerificationEmail()" x-bind:disabled="verificationLoading || cooldownRemaining > 0" x-bind:style="cooldownRemaining > 0 ? 'text-decoration: none; cursor: default;' : ''">
                            <span x-show="cooldownRemaining > 0" x-cloak x-text="`<?php esc_html_e('Resend after', 'kirki-ecommerce'); ?> ${cooldownRemaining} <?php esc_html_e('sec', 'kirki-ecommerce'); ?>`"></span>
                            <span x-show="cooldownRemaining <= 0 && !verificationLoading" x-text="hasSentVerification ? '<?php echo esc_js(__('Resend', 'kirki-ecommerce')); ?>' : '<?php echo esc_js(__('Confirm Email', 'kirki-ecommerce')); ?>'">
                                <?php echo $has_sent_verification ? esc_html__('Resend', 'kirki-ecommerce') : esc_html__('Confirm Email', 'kirki-ecommerce'); ?>
                            </span>
                            <span x-show="cooldownRemaining <= 0 && verificationLoading" x-cloak><?php esc_html_e('Sending...', 'kirki-ecommerce'); ?></span>
                        </button>
                    </div>
                    <?php endif; ?>

                    <!-- Welcome Greeting -->
                    <div class="kecom-account-welcome">
                        <span class="kecom-account-welcome-label"><?php esc_html_e('Welcome back,', 'kirki-ecommerce'); ?></span>
                        <h1 class="kecom-account-welcome-name"><?php echo esc_html($display_name); ?></h1>
                    </div>

                    <!-- Recent Orders Section -->
                    <div class="kecom-account-recent-orders-section">
                        <div class="kecom-account-section-header">
                            <h2 class="kecom-account-section-title"><?php esc_html_e('Recent Orders', 'kirki-ecommerce'); ?></h2>
                            <?php if (!empty($orders['results'])) : ?>
                                <a href="<?php echo esc_url(Url::get_account_url('orders')); ?>" class="kecom-account-section-link">
                                    <?php esc_html_e('View All Orders', 'kirki-ecommerce'); ?>
                                </a>
                            <?php endif; ?>
                        </div>

                        <!-- Orders List Partial -->
                        <?php include_view('site.account.orders.table', ['orders' => $orders['results'] ?? []]); ?>
                    </div>

                    <!-- Account Details & Saved Addresses Cards -->
                    <div class="kecom-account-cards-grid">
                        <!-- Account Details Card -->
                        <div class="kecom-card">
                            <div class="kecom-card-header">
                                <h3 class="kecom-card-title"><?php esc_html_e('Account Details', 'kirki-ecommerce'); ?></h3>
                                <a href="<?php echo esc_url(Url::get_account_url('manage')); ?>" class="kecom-btn kecom-btn-outline kecom-btn-sm">
                                    <?php esc_html_e('Edit', 'kirki-ecommerce'); ?>
                                </a>
                            </div>

                            <div class="kecom-card-body">
                                <div class="kecom-account-field">
                                    <span class="kecom-account-field-label"><?php esc_html_e('FULL NAME', 'kirki-ecommerce'); ?></span>
                                    <span class="kecom-account-field-value"><?php echo esc_html($display_name); ?></span>
                                </div>

                                <div class="kecom-account-field">
                                    <span class="kecom-account-field-label"><?php esc_html_e('EMAIL ADDRESS', 'kirki-ecommerce'); ?></span>
                                    <span class="kecom-account-field-value"><?php echo esc_html($user_email); ?></span>
                                </div>

                                <div class="kecom-account-field">
                                    <span class="kecom-account-field-label"><?php esc_html_e('REGISTERED SINCE', 'kirki-ecommerce'); ?></span>
                                    <span class="kecom-account-field-value"><?php echo esc_html($register_since); ?></span>
                                </div>
                            </div>
                        </div>

                        <!-- Saved Addresses Card -->
                        <div class="kecom-card">
                            <div class="kecom-card-header">
                                <h3 class="kecom-card-title"><?php esc_html_e('Saved Addresses', 'kirki-ecommerce'); ?></h3>
                                <a href="<?php echo esc_url(Url::get_account_url('addresses')); ?>" class="kecom-btn kecom-btn-outline kecom-btn-sm">
                                    <?php esc_html_e('Manage', 'kirki-ecommerce'); ?>
                                </a>
                            </div>

                            <div class="kecom-card-body kecom-addresses-split">
                                <div class="kecom-account-address-col">
                                    <span class="kecom-account-field-label"><?php esc_html_e('SHIPPING ADDRESS', 'kirki-ecommerce'); ?></span>
                                    <div class="kecom-account-address-lines">
                                        <?php if (!empty($shipping_address) && (!empty($shipping_address->address_line1) || !empty($shipping_address->first_name))) : ?>
                                            <p><?php echo esc_html(trim(($shipping_address->first_name ?? '') . ' ' . ($shipping_address->last_name ?? '')) ?: $display_name); ?></p>
                                            <p><?php echo esc_html($shipping_address->address_line1 ?? ''); ?></p>
                                            <p><?php echo esc_html(trim(($shipping_address->city ?? '') . ', ' . ($shipping_address->state ?? '') . ' ' . ($shipping_address->postal_code ?? ''))); ?></p>
                                            <p><?php echo esc_html($shipping_address->country ?? ''); ?></p>
                                        <?php else : ?>
                                            <p><?php echo esc_html($display_name); ?></p>
                                            <p class="kecom-empty-text"><?php esc_html_e('No shipping address added yet.', 'kirki-ecommerce'); ?></p>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <div class="kecom-account-address-col">
                                    <span class="kecom-account-field-label"><?php esc_html_e('BILLING ADDRESS', 'kirki-ecommerce'); ?></span>
                                    <div class="kecom-account-address-lines">
                                        <?php if (!empty($billing_address) && (!empty($billing_address->address_line1) || !empty($billing_address->first_name))) : ?>
                                            <p><?php echo esc_html(trim(($billing_address->first_name ?? '') . ' ' . ($billing_address->last_name ?? '')) ?: $display_name); ?></p>
                                            <p><?php echo esc_html($billing_address->address_line1 ?? ''); ?></p>
                                            <p><?php echo esc_html(trim(($billing_address->city ?? '') . ', ' . ($billing_address->state ?? '') . ' ' . ($billing_address->postal_code ?? ''))); ?></p>
                                            <p><?php echo esc_html($billing_address->country ?? ''); ?></p>
                                        <?php else : ?>
                                            <p><?php echo esc_html($display_name); ?></p>
                                            <p class="kecom-empty-text"><?php esc_html_e('No billing address added yet.', 'kirki-ecommerce'); ?></p>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>
</div>

<?php include_view('site.reviews.modal'); ?>
<?php Template::get_footer(); ?>