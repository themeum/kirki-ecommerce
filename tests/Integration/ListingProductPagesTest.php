<?php

namespace Kirki\Ecommerce\App\Supports {
    if (!function_exists(__NAMESPACE__ . '\\headers_sent')) {
        /**
         * PHPUnit has already printed output, so `Url::redirect()` would not send the status.
         *
         * @return bool
         */
        function headers_sent(): bool
        {
            return empty($GLOBALS['kecom_test_pretend_no_output']) && \headers_sent();
        }
    }
}

namespace Kirki\Ecommerce\Tests\Integration {

use Kirki\Ecommerce\App\Constants\Hooks\DevHookNames;
use Kirki\Ecommerce\App\Hooks\Actions\AddWpHeadMeta;
use Kirki\Ecommerce\Framework\Route;
use Kirki\Ecommerce\Framework\Routing\CurrentRoute;
use Kirki\Ecommerce\Framework\View\ViewContext;
use Kirki\Ecommerce\Tests\Support\RestTestCase;
use Kirki\Ecommerce\Tests\Support\VisitsListingPages;

use function Kirki\Ecommerce\Framework\app;

/**
 * A product opens at an address inside its category, brand or collection, and keeps one permanent address.
 */
class ListingProductPagesTest extends RestTestCase
{
    use VisitsListingPages;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepare_storefront();
    }

    protected function tearDown(): void
    {
        CurrentRoute::reset();
        app(ViewContext::class)->clear();
        remove_all_filters(DevHookNames::TEMPLATE_OVERRIDE);
        parent::tearDown();
    }

    protected function breadcrumb(string $path): string
    {
        $list = strstr(strstr($this->visit_html($path), '<ol class="kecom-breadcrumb-list">'), '</ol>', true);

        return trim(preg_replace('/\s+/', ' ', wp_strip_all_tags($list)));
    }

    /**
     * Open an address that redirects, and get the status and the target.
     *
     * @param string $path Path with an optional query string.
     * @return array{0: int, 1: string}
     */
    protected function redirect_of(string $path): array
    {
        $redirect = null;
        $stop = function ($location, $status) use (&$redirect) {
            $redirect = [$status, $location];
            throw new \Error('stop before exit');
        };
        add_filter('wp_redirect', $stop, 10, 2);
        $GLOBALS['kecom_test_pretend_no_output'] = true;

        try {
            $this->visit($path);
        } catch (\Error $error) {
            $this->assertSame('stop before exit', $error->getMessage());
        } finally {
            remove_filter('wp_redirect', $stop, 10);
            unset($GLOBALS['kecom_test_pretend_no_output']);
        }

        $this->assertNotNull($redirect, $path . ' did not redirect.');

        return $redirect;
    }

    public function test_the_breadcrumb_names_the_listing_in_the_address(): void
    {
        $clothing = $this->make_category('clothing');
        $denim = $this->make_category('denim', ['parent' => $clothing]);
        $brand = $this->make_brand('arden');
        $this->create_product(['title' => 'Straight Jeans', 'slug' => 'straight-jeans', 'brand_id' => $brand->id, 'categories' => [$denim->id]]);

        $this->assertSame('Home Denim Straight Jeans', $this->breadcrumb('/categories/denim/products/straight-jeans'));
        $this->assertSame('Home Clothing Straight Jeans', $this->breadcrumb('/categories/clothing/products/straight-jeans'));
        $this->assertSame('Home Arden Straight Jeans', $this->breadcrumb('/brands/arden/products/straight-jeans'));
    }

    public function test_the_permanent_address_names_the_deepest_active_category(): void
    {
        $clothing = $this->make_category('clothing');
        $denim = $this->make_category('denim', ['parent' => $clothing]);
        $raw = $this->make_category('raw', ['parent' => $denim, 'is_active' => 0]);
        $this->create_product(['title' => 'Jeans', 'slug' => 'jeans', 'categories' => [$clothing->id, $denim->id, $raw->id]]);
        $this->create_product(['title' => 'Loose', 'slug' => 'loose']);

        $this->assertSame('Home Denim Jeans', $this->breadcrumb('/shop/jeans'));
        $this->assertSame('Home Shop Loose', $this->breadcrumb('/shop/loose'));
    }

    public function test_a_product_outside_the_listing_redirects_to_the_permanent_address(): void
    {
        $this->make_collection('winter-sale');
        $this->make_brand('closed', ['is_active' => 0]);
        $this->create_product(['title' => 'Jeans', 'slug' => 'jeans']);

        $this->assertSame([301, home_url('/shop/jeans') . '?variant_id=7&utm_campaign=a+%26+b'], $this->redirect_of('/collections/winter-sale/products/jeans?variant_id=7&utm_campaign=a%20%26%20b'));
        $this->assertSame([301, home_url('/shop/jeans')], $this->redirect_of('/categories/old-name/products/jeans'));
        $this->assertSame([301, home_url('/shop/jeans')], $this->redirect_of('/brands/closed/products/jeans'));
    }

    public function test_the_contextual_address_is_the_product_page_with_the_permanent_canonical(): void
    {
        $denim = $this->make_category('denim');
        $this->create_product(['title' => 'Jeans', 'slug' => 'jeans', 'categories' => [$denim->id]]);
        $this->visit('/categories/denim/products/jeans?utm_source=mail');

        $this->assertTrue(Route::is('shop.single'));

        ob_start();
        (new AddWpHeadMeta())->handle();
        $head = (string) ob_get_clean();
        $url = home_url('/shop/jeans');

        $this->assertSame(1, substr_count($head, 'rel="canonical"'));
        $this->assertStringContainsString('<link rel="canonical" href="' . $url . '">', $head);
        $this->assertStringContainsString('<meta property="og:url" content="' . $url . '">', $head);
        preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $head, $matches);
        $this->assertSame($url, json_decode($matches[1], true)['url']);
        $this->assertSame('Denim', json_decode($matches[1], true)['category']);
    }

    public function test_a_replaced_product_page_is_also_used_on_a_contextual_address(): void
    {
        $denim = $this->make_category('denim');
        $this->create_product(['title' => 'Jeans', 'slug' => 'jeans', 'categories' => [$denim->id]]);
        $slug = null;
        add_filter(DevHookNames::TEMPLATE_OVERRIDE, function ($template, $name, $request) use (&$slug) {
            $slug = $request->string('slug', '');

            return $name === 'shop.single' ? __FILE__ : $template;
        }, 10, 3);

        $this->assertSame(__FILE__, $this->visit('/categories/denim/products/jeans'));
        $this->assertSame('jeans', $slug);
    }
}
}
