<?php

namespace Kirki\Ecommerce\Tests\Integration;

use Exception;
use Kirki\Ecommerce\App\Payment\PaymentGatewayCatalog;
use Kirki\Ecommerce\App\Services\OnlinePaymentService;
use Kirki\Ecommerce\Framework\Supports\Facades\Option;
use WP_UnitTestCase;

class PaymentGatewaySlugMigrationTest extends WP_UnitTestCase
{
    protected const SLUGS = ['kirki-stripe', 'kirki-bkash', 'kirki-ecommerce-stripe', 'kirki-ecommerce-bkash'];

    protected function tearDown(): void
    {
        foreach (static::SLUGS as $slug) {
            $file = WP_PLUGIN_DIR . "/{$slug}/{$slug}.php";

            if (file_exists($file)) {
                unlink($file);
                rmdir(dirname($file));
            }
        }

        wp_clean_plugins_cache(false);
        parent::tearDown();
    }

    protected function add_plugin(string $slug): void
    {
        wp_mkdir_p(WP_PLUGIN_DIR . "/{$slug}");
        file_put_contents(WP_PLUGIN_DIR . "/{$slug}/{$slug}.php", "<?php\n/**\n * Plugin Name: {$slug}\n * Version: 1.0.0\n */\n");
        wp_clean_plugins_cache(false);
    }

    protected function gateway(string $id): array
    {
        $slug = "kirki-ecommerce-{$id}";

        return [
            'id' => $id,
            'slug' => $slug,
            'name' => $id,
            'description' => '',
            'version' => '1.0.1',
            'requires_kirki_ecommerce' => '',
            'requires_wp' => '',
            'requires_php' => '',
            'icon_url' => '',
            'download_url' => (new PaymentGatewayCatalog())->base_url() . "/{$slug}/{$slug}-1.0.1.zip",
            'sha256' => str_repeat('a', 64),
        ];
    }

    /**
     * A service whose catalog is fixed and whose install writes the plugin file without a download.
     *
     * The dummy plugin files register no provider, so `find_or_fail()` finds nothing to check.
     *
     * @param string[] $failing Download URLs whose install fails.
     */
    protected function service(array $gateways, array $failing = []): OnlinePaymentService
    {
        $catalog = new class ($gateways) extends PaymentGatewayCatalog {
            protected $gateways;

            public function __construct(array $gateways)
            {
                $this->gateways = $gateways;
            }

            public function all()
            {
                return $this->gateways;
            }

            public function flush()
            {
            }
        };

        return new class ($catalog, $failing) extends OnlinePaymentService {
            protected $failing;

            public function __construct(PaymentGatewayCatalog $catalog, array $failing)
            {
                parent::__construct($catalog);
                $this->failing = $failing;
            }

            public function find_or_fail(string $id)
            {
                return null;
            }

            protected function install_package(string $download_url, bool $activate = true)
            {
                if (in_array($download_url, $this->failing, true)) {
                    throw new Exception('install failed');
                }

                $slug = basename(dirname($download_url));
                wp_mkdir_p(WP_PLUGIN_DIR . "/{$slug}");
                file_put_contents(WP_PLUGIN_DIR . "/{$slug}/{$slug}.php", "<?php\n/**\n * Plugin Name: {$slug}\n * Version: 1.0.1\n */\n");
                wp_clean_plugins_cache(false);
            }
        };
    }

    /**
     * Press "Update" for a gateway, as the Payments settings do.
     */
    protected function move(OnlinePaymentService $service, string $id): void
    {
        ob_start();

        try {
            $service->update_plugin($id);
        } finally {
            ob_end_clean();
        }
    }

    public function test_an_active_old_gateway_is_replaced_at_the_same_position(): void
    {
        $this->add_plugin('kirki-stripe');
        Option::set('active_plugins', ['a/a.php', 'kirki-stripe/kirki-stripe.php', 'z/z.php'], null, false);

        $this->move($this->service([$this->gateway('stripe')]), 'stripe');

        $this->assertSame(['a/a.php', 'kirki-ecommerce-stripe/kirki-ecommerce-stripe.php', 'z/z.php'], get_option('active_plugins'));
        $this->assertFileExists(WP_PLUGIN_DIR . '/kirki-ecommerce-stripe/kirki-ecommerce-stripe.php');
        $this->assertDirectoryDoesNotExist(WP_PLUGIN_DIR . '/kirki-stripe');
    }

    public function test_an_inactive_old_gateway_is_moved_and_stays_inactive(): void
    {
        $this->add_plugin('kirki-bkash');
        Option::set('active_plugins', ['a/a.php'], null, false);

        $this->move($this->service([$this->gateway('bkash')]), 'bkash');

        $this->assertSame(['a/a.php'], get_option('active_plugins'));
        $this->assertFileExists(WP_PLUGIN_DIR . '/kirki-ecommerce-bkash/kirki-ecommerce-bkash.php');
        $this->assertDirectoryDoesNotExist(WP_PLUGIN_DIR . '/kirki-bkash');
    }

    public function test_a_failed_install_keeps_the_old_gateway(): void
    {
        $this->add_plugin('kirki-stripe');
        Option::set('active_plugins', ['kirki-stripe/kirki-stripe.php'], null, false);
        $stripe = $this->gateway('stripe');

        try {
            $this->move($this->service([$stripe], [$stripe['download_url']]), 'stripe');
            $this->fail('The failed install must throw.');
        } catch (Exception $exception) {
            $this->assertSame('install failed', $exception->getMessage());
        }

        $this->assertSame(['kirki-stripe/kirki-stripe.php'], get_option('active_plugins'));
        $this->assertFileExists(WP_PLUGIN_DIR . '/kirki-stripe/kirki-stripe.php');
    }

    public function test_an_untrusted_package_is_not_moved(): void
    {
        $this->add_plugin('kirki-stripe');
        $stripe = array_merge($this->gateway('stripe'), ['download_url' => 'https://evil.example.com/kirki-ecommerce-stripe/x.zip']);

        try {
            $this->move($this->service([$stripe]), 'stripe');
            $this->fail('An untrusted package must throw.');
        } catch (Exception $exception) {
            $this->assertStringContainsString('trusted source', $exception->getMessage());
        }

        $this->assertFileExists(WP_PLUGIN_DIR . '/kirki-stripe/kirki-stripe.php');
        $this->assertDirectoryDoesNotExist(WP_PLUGIN_DIR . '/kirki-ecommerce-stripe');
    }

    public function test_the_version_update_leaves_an_old_gateway_alone(): void
    {
        $this->add_plugin('kirki-stripe');
        Option::set('active_plugins', ['kirki-stripe/kirki-stripe.php'], null, false);
        $requests = 0;
        $count = function ($response) use (&$requests) {
            $requests++;

            return $response;
        };
        add_filter('pre_http_request', $count);

        $callbacks = require dirname(__DIR__, 2) . '/config/version-updates.php';
        $callbacks['1.0.4']();

        remove_filter('pre_http_request', $count);
        $this->assertSame(0, $requests);
        $this->assertSame(['kirki-stripe/kirki-stripe.php'], get_option('active_plugins'));
        $this->assertFileExists(WP_PLUGIN_DIR . '/kirki-stripe/kirki-stripe.php');
        $this->assertDirectoryDoesNotExist(WP_PLUGIN_DIR . '/kirki-ecommerce-stripe');
    }

    public function test_a_network_active_old_gateway_is_moved_and_stays_network_active(): void
    {
        if (!is_multisite()) {
            $this->markTestSkipped('Needs multisite.');
        }

        $this->add_plugin('kirki-stripe');
        Option::set('active_plugins', [], null, false);
        update_site_option('active_sitewide_plugins', ['a/a.php' => 1, 'kirki-stripe/kirki-stripe.php' => 2, 'z/z.php' => 3]);

        $this->move($this->service([$this->gateway('stripe')]), 'stripe');

        $this->assertSame(
            ['a/a.php' => 1, 'kirki-ecommerce-stripe/kirki-ecommerce-stripe.php' => 2, 'z/z.php' => 3],
            get_site_option('active_sitewide_plugins')
        );
        $this->assertSame([], get_option('active_plugins'));
        $this->assertFileExists(WP_PLUGIN_DIR . '/kirki-ecommerce-stripe/kirki-ecommerce-stripe.php');
        $this->assertDirectoryDoesNotExist(WP_PLUGIN_DIR . '/kirki-stripe');
    }
}
