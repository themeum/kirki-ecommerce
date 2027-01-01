<?php

namespace Kirki\Ecommerce\Tests\Integration;

use Exception;
use Kirki\Ecommerce\App\Payment\PaymentGatewayCatalog;
use Kirki\Ecommerce\App\Payment\PaymentGatewayUpdates;
use Kirki\Ecommerce\App\Wordpress\Hooks\Filters\InjectPaymentGatewayUpdates;
use Kirki\Ecommerce\Framework\Supports\Facades\Cache;
use WP_UnitTestCase;

use function Kirki\Ecommerce\Framework\app;

class PaymentGatewayUpdatesTest extends WP_UnitTestCase
{
    protected const OLD_PLUGIN = 'kirki-payfast/kirki-payfast.php';

    protected function gateway(array $overrides = []): array
    {
        return array_merge([
            'id' => 'payfast',
            'slug' => 'kirki-ecommerce-payfast',
            'name' => 'PayFast',
            'description' => '',
            'version' => '1.0.1',
            'requires_kirki_ecommerce' => '',
            'requires_wp' => '',
            'requires_php' => '',
            'icon_url' => '',
            'download_url' => 'https://gateways.example.com/kirki-ecommerce-payfast/kirki-ecommerce-payfast-1.0.1.zip',
            'sha256' => str_repeat('a', 64),
        ], $overrides);
    }

    protected function installed(string $version): array
    {
        return ['kirki-ecommerce-payfast/kirki-ecommerce-payfast.php' => ['Name' => 'Kirki eCommerce PayFast', 'Version' => $version]];
    }

    protected function catalog(array $gateways, bool $fail = false): PaymentGatewayCatalog
    {
        return new class ($gateways, $fail) extends PaymentGatewayCatalog {
            protected $gateways;
            protected $fail;

            public function __construct(array $gateways, bool $fail)
            {
                $this->gateways = $gateways;
                $this->fail = $fail;
            }

            public function all()
            {
                if ($this->fail) {
                    throw new Exception('down');
                }

                return $this->gateways;
            }
        };
    }

    public function test_a_newer_catalog_version_is_an_update(): void
    {
        $state = (new PaymentGatewayUpdates($this->catalog([])))->state($this->gateway(), $this->installed('1.0.0'));

        $this->assertSame('kirki-ecommerce-payfast/kirki-ecommerce-payfast.php', $state['plugin']);
        $this->assertSame('1.0.0', $state['installed_version']);
        $this->assertTrue($state['update_available']);
        $this->assertNull($state['update_blocked_reason']);
    }

    public function test_the_same_or_an_older_catalog_version_is_not_an_update(): void
    {
        $updates = new PaymentGatewayUpdates($this->catalog([]));

        $this->assertFalse($updates->state($this->gateway(), $this->installed('1.0.1'))['update_available']);
        $this->assertFalse($updates->state($this->gateway(), $this->installed('1.0.2'))['update_available']);
    }

    public function test_a_gateway_that_is_not_installed_has_no_update(): void
    {
        $state = (new PaymentGatewayUpdates($this->catalog([])))->state($this->gateway(), []);

        $this->assertNull($state['installed_version']);
        $this->assertFalse($state['update_available']);
        $this->assertNull($state['update_blocked_reason']);
    }

    public function test_each_requirement_can_block_an_update(): void
    {
        $updates = new PaymentGatewayUpdates($this->catalog([]));

        $cases = [
            'requires_kirki_ecommerce' => 'This update needs Kirki eCommerce 99.0.0 or newer (you have ' . app()->version() . '). Update Kirki eCommerce first, then update this gateway.',
            'requires_wp' => 'This update needs WordPress 99.0.0 or newer (you have ' . get_bloginfo('version') . '). Update WordPress first, then update this gateway.',
            'requires_php' => 'This update needs PHP 99.0.0 or newer (you have ' . PHP_VERSION . '). Ask your hosting provider to upgrade PHP, then update this gateway.',
        ];

        foreach ($cases as $field => $reason) {
            $state = $updates->state($this->gateway([$field => '99.0.0']), $this->installed('1.0.0'));

            $this->assertFalse($state['update_available'], $field);
            $this->assertSame($reason, $state['update_blocked_reason'], $field);
        }
    }

    public function test_met_requirements_do_not_block_an_update(): void
    {
        $gateway = $this->gateway(['requires_kirki_ecommerce' => '1.0.0', 'requires_wp' => '5.0', 'requires_php' => '7.0']);

        $state = (new PaymentGatewayUpdates($this->catalog([])))->state($gateway, $this->installed('1.0.0'));

        $this->assertTrue($state['update_available']);
    }

    public function test_a_blocked_requirement_is_not_reported_without_a_newer_version(): void
    {
        $state = (new PaymentGatewayUpdates($this->catalog([])))->state($this->gateway(['requires_kirki_ecommerce' => '99.0.0']), $this->installed('1.0.1'));

        $this->assertNull($state['update_blocked_reason']);
    }

    public function test_states_are_keyed_by_gateway_id(): void
    {
        $states = (new PaymentGatewayUpdates($this->catalog([$this->gateway()])))->states();

        $this->assertArrayHasKey('payfast', $states);
        $this->assertNull($states['payfast']['installed_version']);
    }

    public function test_a_catalog_failure_gives_no_updates(): void
    {
        $this->assertSame([], (new PaymentGatewayUpdates($this->catalog([], true)))->states());
    }

    public function test_an_unknown_package_url_is_not_verified(): void
    {
        $result = (new PaymentGatewayUpdates($this->catalog([$this->gateway()])))->verified_package('https://gateways.example.com/other.zip');

        $this->assertWPError($result);
        $this->assertSame('kirki_payment_package_unknown', $result->get_error_code());
    }

    public function test_an_old_slug_install_is_an_update_whatever_its_version(): void
    {
        $updates = new PaymentGatewayUpdates($this->catalog([]));

        foreach (['1.0.0', '1.0.1', '9.0.0'] as $version) {
            $state = $updates->state($this->gateway(), $this->old_install($version));

            $this->assertSame(static::OLD_PLUGIN, $state['plugin'], $version);
            $this->assertSame($version, $state['installed_version'], $version);
            $this->assertTrue($state['is_legacy'], $version);
            $this->assertTrue($state['update_available'], $version);
        }
    }

    public function test_an_old_slug_next_to_the_new_one_is_still_legacy(): void
    {
        $plugins = $this->old_install('1.0.0') + $this->installed('1.0.1');

        $state = (new PaymentGatewayUpdates($this->catalog([])))->state($this->gateway(), $plugins);

        $this->assertSame(static::OLD_PLUGIN, $state['plugin']);
        $this->assertTrue($state['is_legacy']);
        $this->assertTrue($state['update_available']);
    }

    public function test_a_new_slug_install_is_not_legacy(): void
    {
        $state = (new PaymentGatewayUpdates($this->catalog([])))->state($this->gateway(), $this->installed('1.0.0'));

        $this->assertFalse($state['is_legacy']);
    }

    public function test_a_plugin_outside_the_old_slug_list_is_not_legacy(): void
    {
        $gateway = $this->gateway(['id' => 'pro', 'slug' => 'kirki-ecommerce-pro']);
        $plugins = ['kirki-pro/kirki-pro.php' => ['Name' => 'Kirki Pro', 'Version' => '1.0.0']];

        $state = (new PaymentGatewayUpdates($this->catalog([])))->state($gateway, $plugins);

        $this->assertFalse($state['is_legacy']);
        $this->assertNull($state['installed_version']);
        $this->assertFalse($state['update_available']);
    }

    public function test_a_requirement_blocks_the_move_of_an_old_slug(): void
    {
        $state = (new PaymentGatewayUpdates($this->catalog([])))->state($this->gateway(['requires_kirki_ecommerce' => '99.0.0']), $this->old_install('1.0.0'));

        $this->assertTrue($state['is_legacy']);
        $this->assertFalse($state['update_available']);
        $this->assertStringContainsString('Kirki eCommerce 99.0.0', $state['update_blocked_reason']);
    }

    public function test_the_wordpress_update_list_skips_old_slug_installs(): void
    {
        $base_url = (new PaymentGatewayCatalog())->base_url();
        $gateway = $this->gateway([
            'version' => '1.0.2',
            'download_url' => $base_url . '/kirki-ecommerce-payfast/kirki-ecommerce-payfast-1.0.2.zip',
        ]);

        add_filter('pre_http_request', function ($reply, $args, $url) use ($base_url, $gateway) {
            return $url === $base_url . '/payments'
                ? ['headers' => [], 'body' => json_encode([$gateway]), 'response' => ['code' => 200, 'message' => 'OK'], 'cookies' => []]
                : $reply;
        }, 10, 3);

        Cache::forget(PaymentGatewayCatalog::CACHE_KEY);
        wp_mkdir_p(WP_PLUGIN_DIR . '/kirki-payfast');
        file_put_contents(WP_PLUGIN_DIR . '/' . static::OLD_PLUGIN, "<?php\n/**\n * Plugin Name: Kirki PayFast\n * Version: 1.0.1\n */\n");
        wp_clean_plugins_cache(false);

        try {
            $wporg_entry = (object) ['slug' => 'kirki-payfast', 'new_version' => '9.0.0', 'package' => 'https://downloads.wordpress.org/plugin/kirki-payfast.zip'];
            $transient = (new InjectPaymentGatewayUpdates())->handle((object) ['response' => [static::OLD_PLUGIN => $wporg_entry], 'no_update' => []]);
        } finally {
            remove_all_filters('pre_http_request');
            Cache::forget(PaymentGatewayCatalog::CACHE_KEY);
            unlink(WP_PLUGIN_DIR . '/' . static::OLD_PLUGIN);
            rmdir(WP_PLUGIN_DIR . '/kirki-payfast');
            wp_clean_plugins_cache(false);
        }

        $this->assertArrayNotHasKey(static::OLD_PLUGIN, $transient->response);
        $this->assertArrayNotHasKey(static::OLD_PLUGIN, $transient->no_update);
    }

    protected function old_install(string $version): array
    {
        return [static::OLD_PLUGIN => ['Name' => 'Kirki PayFast', 'Version' => $version]];
    }
}
