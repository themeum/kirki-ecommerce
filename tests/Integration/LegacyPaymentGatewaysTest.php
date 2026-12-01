<?php

namespace Kirki\Ecommerce\Tests\Integration;

use Kirki\Ecommerce\App\Payment\LegacyPaymentGateways;
use Kirki\Ecommerce\App\Wordpress\Hooks\Actions\ShowLegacyPaymentGatewayNotice;
use WP_UnitTestCase;

class LegacyPaymentGatewaysTest extends WP_UnitTestCase
{
    protected const OLD_PLUGIN = 'kirki-stripe/kirki-stripe.php';

    protected function tearDown(): void
    {
        if (file_exists(WP_PLUGIN_DIR . '/' . static::OLD_PLUGIN)) {
            unlink(WP_PLUGIN_DIR . '/' . static::OLD_PLUGIN);
            rmdir(WP_PLUGIN_DIR . '/kirki-stripe');
        }

        parent::tearDown();
    }

    protected function install_old_stripe(): void
    {
        wp_mkdir_p(WP_PLUGIN_DIR . '/kirki-stripe');
        file_put_contents(WP_PLUGIN_DIR . '/' . static::OLD_PLUGIN, "<?php\n/**\n * Plugin Name: Kirki Stripe\n * Version: 1.0.0\n */\n");
    }

    protected function notice_output(string $role): string
    {
        wp_set_current_user(self::factory()->user->create(['role' => $role]));

        if ($role === 'administrator' && is_multisite()) {
            grant_super_admin(get_current_user_id());
        }

        ob_start();
        (new ShowLegacyPaymentGatewayNotice())->handle();

        return (string) ob_get_clean();
    }

    public function test_old_slug_is_found_only_for_released_gateways(): void
    {
        $this->assertSame('kirki-stripe', LegacyPaymentGateways::old_slug('kirki-ecommerce-stripe'));
        $this->assertNull(LegacyPaymentGateways::old_slug('kirki-ecommerce-pro'));
        $this->assertNull(LegacyPaymentGateways::old_slug('kirki-stripe'));
        $this->assertSame('kirki-ecommerce-stripe', LegacyPaymentGateways::new_slug('kirki-stripe'));
    }

    public function test_an_old_slug_icon_url_points_at_the_new_folder(): void
    {
        $this->assertSame(
            plugins_url('kirki-ecommerce-stripe/assets/logo.svg'),
            LegacyPaymentGateways::icon_url(plugins_url('kirki-stripe/assets/logo.svg'))
        );
    }

    public function test_other_icon_urls_stay_the_same(): void
    {
        $urls = [
            plugins_url('kirki-ecommerce-stripe/assets/logo.svg'),
            plugins_url('kirki-ecommerce/app/Payment/Providers/logo.svg'),
            plugins_url('kirki-pro/assets/logo.svg'),
            'https://cdn.example.com/kirki-stripe/assets/logo.svg',
            '',
        ];

        foreach ($urls as $url) {
            $this->assertSame($url, LegacyPaymentGateways::icon_url($url), $url);
        }

        $this->assertNull(LegacyPaymentGateways::icon_url(null));
    }

    public function test_installed_lists_old_gateway_files_only(): void
    {
        $this->assertSame([], LegacyPaymentGateways::installed());

        $this->install_old_stripe();

        $this->assertSame([static::OLD_PLUGIN => 'Kirki Stripe'], LegacyPaymentGateways::installed());
    }

    public function test_the_notice_names_old_gateways_for_an_administrator(): void
    {
        $this->install_old_stripe();

        $output = $this->notice_output('administrator');

        $this->assertStringContainsString('notice-warning', $output);
        $this->assertStringContainsString('Kirki Stripe', $output);
        $this->assertStringContainsString('activate it first', $output);
        $this->assertStringContainsString(esc_url(admin_url('admin.php?page=kirki-ecommerce#/settings/payments')), $output);
    }

    public function test_the_notice_is_hidden_without_old_gateways(): void
    {
        $this->assertSame('', $this->notice_output('administrator'));
    }

    public function test_the_notice_is_hidden_from_users_who_cannot_install_plugins(): void
    {
        $this->install_old_stripe();

        $this->assertSame('', $this->notice_output('editor'));
    }
}
