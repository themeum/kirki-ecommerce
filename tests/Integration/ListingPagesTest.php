<?php

namespace Kirki\Ecommerce\Tests\Integration;

use Kirki\Ecommerce\App\Constants\Hooks\DevHookNames;
use Kirki\Ecommerce\App\Constants\Product\ProductStatus;
use Kirki\Ecommerce\App\Hooks\Actions\AddWpHeadMeta;
use Kirki\Ecommerce\App\Hooks\Filters\AddProductRobots;
use Kirki\Ecommerce\App\Hooks\Filters\ReplaceSiteTitle;
use Kirki\Ecommerce\Framework\Routing\CurrentRoute;
use Kirki\Ecommerce\Framework\View\ViewContext;
use Kirki\Ecommerce\Tests\Support\RestTestCase;
use Kirki\Ecommerce\Tests\Support\VisitsListingPages;

use function Kirki\Ecommerce\Framework\app;

/**
 * Category, brand and collection pages show their header, products and links, and print their head tags.
 */
class ListingPagesTest extends RestTestCase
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
        remove_all_filters(DevHookNames::SHOP_PER_PAGE);
        remove_all_filters(DevHookNames::TEMPLATE_OVERRIDE);
        remove_all_filters(DevHookNames::SEO_HEAD_ENABLED);
        parent::tearDown();
    }

    protected function create_attachment(): int
    {
        $id = static::factory()->attachment->create_object('logo.jpg', 0, ['post_mime_type' => 'image/jpeg']);
        update_post_meta($id, '_wp_attached_file', 'logo.jpg');
        wp_update_attachment_metadata($id, ['width' => 1200, 'height' => 630, 'file' => 'logo.jpg', 'sizes' => []]);

        return $id;
    }

    protected function list_products(array $params): array
    {
        return $this->assert_api_success($this->request('GET', 'shop/products', $params))['data'];
    }

    protected function head(): string
    {
        ob_start();
        (new AddWpHeadMeta())->handle();

        return (string) ob_get_clean();
    }

    protected function title(): string
    {
        return (new ReplaceSiteTitle())->handle('');
    }

    protected function robots(): array
    {
        return (new AddProductRobots())->handle([]);
    }

    public function test_header_shows_name_description_and_image(): void
    {
        $this->make_collection('winter-sale', ['title' => 'Winter <b>Sale</b>', 'description' => 'Warm & cheap <script>', 'banner' => $this->create_attachment()]);

        $html = $this->visit_html('/collections/winter-sale');

        $this->assertStringContainsString('Winter &lt;b&gt;Sale&lt;/b&gt;</h1>', $html);
        $this->assertStringContainsString('Warm &amp; cheap &lt;script&gt;', $html);
        $this->assertMatchesRegularExpression('#<img class="kecom-listing-image" src="[^"]+logo\.jpg" alt="">#', $html);
        $this->assertStringContainsString("x-data=\"shop('collections', 'winter-sale')\"", $html);
        $this->assertStringContainsString('kecom-products-empty', $html);
    }

    public function test_header_leaves_out_empty_fields(): void
    {
        $brand = $this->make_brand('arden');
        $this->create_product(['title' => 'Teak Lamp', 'brand_id' => $brand->id]);
        static::factory()->post->create(['post_excerpt' => 'Unrelated blog text']);

        $html = $this->visit_html('/brands/arden');

        $this->assertStringContainsString('Teak Lamp', $html);
        $this->assertStringNotContainsString('kecom-listing-image', $html);
        $this->assertStringNotContainsString('kecom-products-page-meta-description', $html);
        $this->assertStringNotContainsString('kecom-listing-children', $html);
        $this->assertStringNotContainsString('Unrelated blog text', $html);
    }

    public function test_category_page_shows_lower_products_child_links_and_parents(): void
    {
        $clothing = $this->make_category('clothing');
        $denim = $this->make_category('denim', ['parent' => $clothing]);
        $this->make_category('hidden', ['parent' => $clothing, 'is_active' => 0]);
        $this->create_product(['title' => 'Straight Jeans', 'slug' => 'straight-jeans', 'categories' => [$denim->id]]);
        $this->create_product(['title' => 'Secret Draft', 'categories' => [$denim->id], 'status' => ProductStatus::DRAFT]);

        $html = $this->visit_html('/categories/clothing');
        $this->assertStringContainsString('href="' . home_url('/categories/clothing/products/straight-jeans') . '"', $html);
        $this->assertStringNotContainsString('href="' . home_url('/shop/straight-jeans') . '"', $html);
        $this->assertStringContainsString('class="kecom-listing-child" href="' . home_url('/categories/denim') . '">Denim</a>', $html);
        $this->assertSame(1, substr_count($html, 'class="kecom-listing-child"'));
        $this->assertStringNotContainsString('Secret Draft', $html);

        $html = $this->visit_html('/categories/denim');
        $breadcrumb = trim(preg_replace('/\s+/', ' ', wp_strip_all_tags(strstr(strstr($html, '<ol class="kecom-breadcrumb-list">'), '</ol>', true))));
        $this->assertSame('Home Clothing Denim', $breadcrumb);
        $this->assertStringContainsString('kecom-breadcrumb-link" href="' . home_url('/categories/clothing') . '"', $html);
        $this->assertStringNotContainsString('kecom-listing-children', $html);
    }

    public function test_search_and_pages_stay_inside_the_listing(): void
    {
        add_filter(DevHookNames::SHOP_PER_PAGE, fn() => 1);
        $brand = $this->make_brand('arden');
        $this->create_product(['title' => 'Arden Jacket', 'brand_id' => $brand->id]);
        $this->create_product(['title' => 'Arden Lamp', 'brand_id' => $brand->id]);
        $this->create_product(['title' => 'Other Jacket']);

        $html = $this->visit_html('/brands/arden?current_page=2');
        $this->assertSame(1, substr_count($html, 'class="kecom-product-card"'));
        $this->assertStringContainsString('/brands/arden?current_page=1', $html);
        $this->assertStringNotContainsString('Other Jacket', $html);

        $html = $this->visit_html('/brands/arden?search=jacket');
        $this->assertStringContainsString('Arden Jacket', $html);
        $this->assertStringNotContainsString('Arden Lamp', $html);
        $this->assertStringNotContainsString('Other Jacket', $html);

        $html = $this->visit_html('/brands/arden?search=nothing');
        $this->assertStringContainsString('href="' . home_url('/brands/arden') . '" class="kecom-btn kecom-btn-primary"', $html);
    }

    public function test_request_parameters_cannot_change_the_listing(): void
    {
        $brand = $this->make_brand('arden');
        $other = $this->make_brand('other');
        $this->create_product(['title' => 'Arden Lamp', 'brand_id' => $brand->id]);
        $this->create_product(['title' => 'Other Lamp', 'brand_id' => $other->id]);

        $html = $this->visit_html('/brands/arden?brand_id=' . $other->id . '&listing_slug=other&listing_type=categories');

        $this->assertStringContainsString('Arden Lamp', $html);
        $this->assertStringNotContainsString('Other Lamp', $html);
    }

    public function test_site_code_can_replace_the_page(): void
    {
        $this->make_brand('arden');
        add_filter(DevHookNames::TEMPLATE_OVERRIDE, fn($template, $name) => $name === 'listing.brands' ? __FILE__ : $template, 10, 2);

        $this->assertSame(__FILE__, $this->visit('/brands/arden'));
    }

    public function test_api_lists_the_products_of_a_listing(): void
    {
        $brand = $this->make_brand('arden');
        $this->create_product(['title' => 'Arden Lamp', 'slug' => 'arden-lamp', 'brand_id' => $brand->id]);
        $this->create_product(['title' => 'Other Lamp', 'slug' => 'other-lamp']);

        $data = $this->list_products(['listing' => 'brands', 'listing_slug' => 'arden']);
        $this->assertSame(['Arden Lamp'], array_column($data['items'], 'title'));
        $this->assertSame(home_url('/brands/arden/products/arden-lamp'), $data['items'][0]['product_url']);

        $data = $this->list_products(['listing' => 'brands', 'listing_slug' => 'arden', 'format' => 'html']);
        $this->assertStringContainsString(home_url('/brands/arden/products/arden-lamp'), $data['items']);

        $data = $this->list_products(['listing' => 'brands', 'listing_slug' => 'arden', 'format' => 'html', 'search' => 'nothing']);
        $this->assertStringContainsString('href="' . home_url('/brands/arden') . '"', $data['items']);
    }

    public function test_api_without_a_listing_is_the_same_as_before(): void
    {
        $this->create_product(['title' => 'Lamp', 'slug' => 'lamp']);

        $data = $this->list_products(['search' => 'lamp', 'brand_id' => 99]);

        $this->assertSame(home_url('/shop/lamp'), $data['items'][0]['product_url']);
        $this->assertSame(['items', 'pagination', 'filters'], array_keys($data));
        $this->assertSame([], array_diff(array_keys((array) $data['filters']), ['search', 'current_page', 'sort_by']));
    }

    public function test_api_refuses_an_unknown_listing(): void
    {
        $this->make_brand('closed', ['is_active' => 0]);

        $this->assertSame(422, $this->request('GET', 'shop/products', ['listing' => 'tags'])->get_status());
        $this->assertSame(404, $this->request('GET', 'shop/products', ['listing' => 'brands', 'listing_slug' => 'closed'])->get_status());
        $this->assertSame(404, $this->request('GET', 'shop/products', ['listing' => 'brands'])->get_status());
    }

    public function test_head_uses_name_description_image_and_clean_address(): void
    {
        $brand = $this->make_brand('arden', ['description' => 'Lamps <b>by hand</b>', 'logo' => $this->create_attachment()]);
        $this->create_product(['brand_id' => $brand->id]);
        $this->visit('/brands/arden?sort_by=low_to_high&utm_source=mail');
        $head = $this->head();
        $url = home_url('/brands/arden');

        $this->assertSame('Arden - ' . get_bloginfo('name'), $this->title());
        $this->assertStringContainsString('<meta name="description" content="Lamps by hand">', $head);
        $this->assertSame(1, substr_count($head, 'rel="canonical"'));
        $this->assertStringContainsString('<link rel="canonical" href="' . $url . '">', $head);
        $this->assertStringContainsString('<meta property="og:type" content="website">', $head);
        $this->assertStringContainsString('<meta property="og:url" content="' . $url . '">', $head);
        $this->assertStringContainsString('<meta property="og:title" content="Arden">', $head);
        $this->assertMatchesRegularExpression('#<meta property="og:image" content="[^"]+logo\.jpg">#', $head);
        $this->assertStringNotContainsString('product:price', $head);
        $this->assertStringNotContainsString('ld+json', $head);
        $this->assertSame([], $this->robots());
    }

    public function test_head_uses_the_collection_seo_fields_and_leaves_out_empty_tags(): void
    {
        $this->make_collection('winter-sale', ['description' => 'Page text', 'seo_title' => 'Buy winter wear', 'seo_description' => 'Search text']);
        $this->visit('/collections/winter-sale');
        $this->assertSame('Buy winter wear', $this->title());
        $this->assertStringContainsString('<meta name="description" content="Search text">', $this->head());

        $this->make_category('plain');
        $this->visit('/categories/plain');
        $this->assertStringNotContainsString('name="description"', $this->head());
        $this->assertStringNotContainsString('og:image', $this->head());
    }

    public function test_canonical_keeps_the_page_number(): void
    {
        add_filter(DevHookNames::SHOP_PER_PAGE, fn() => 1);
        $brand = $this->make_brand('arden');
        $this->create_product(['title' => 'One', 'brand_id' => $brand->id]);
        $this->create_product(['title' => 'Two', 'brand_id' => $brand->id]);

        $this->visit('/brands/arden?current_page=2&utm_source=mail');

        $this->assertStringContainsString('<link rel="canonical" href="' . home_url('/brands/arden') . '?current_page=2">', $this->head());
    }

    public function test_only_an_empty_listing_gets_noindex(): void
    {
        $brand = $this->make_brand('arden');
        $this->visit('/brands/arden');
        $this->assertSame(['noindex' => true], $this->robots());

        $this->create_product(['title' => 'Lamp', 'brand_id' => $brand->id]);
        $this->visit('/brands/arden?search=nothing');
        $this->assertSame([], $this->robots());
    }

    public function test_the_seo_switch_keeps_only_the_document_title(): void
    {
        $this->make_brand('arden');
        add_filter(DevHookNames::SEO_HEAD_ENABLED, '__return_false');
        $this->visit('/brands/arden');

        $this->assertSame('', $this->head());
        $this->assertSame([], $this->robots());
        $this->assertSame('Arden - ' . get_bloginfo('name'), $this->title());
    }
}
