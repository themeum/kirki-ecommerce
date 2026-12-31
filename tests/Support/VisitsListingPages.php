<?php

namespace Kirki\Ecommerce\Tests\Support;

use Kirki\Ecommerce\App\Models\Brand;
use Kirki\Ecommerce\App\Models\Category;
use Kirki\Ecommerce\App\Models\Collection;
use Kirki\Ecommerce\App\Models\Product;
use Kirki\Ecommerce\App\Models\Variant;
use Kirki\Ecommerce\Framework\Route;
use Kirki\Ecommerce\Framework\Routing\CurrentRoute;
use Kirki\Ecommerce\Framework\View\ViewContext;

use function Kirki\Ecommerce\Framework\app;

/**
 * Creates categories, brands and collections, and opens storefront addresses through the WordPress request flow.
 */
trait VisitsListingPages
{
    use CreatesTestProducts;

    /**
     * Start from an empty catalog with pretty permalinks.
     *
     * Creating a product commits the test's transaction, so the rows of an earlier test can still be there.
     *
     * @return void
     */
    protected function prepare_storefront(): void
    {
        foreach ([Variant::class, Product::class, Category::class, Brand::class, Collection::class] as $model) {
            $model::query()->delete();
        }

        $this->set_permalink_structure('/%postname%/');
    }

    protected function make_category(string $slug, array $attributes = []): Category
    {
        $parent = $attributes['parent'] ?? null;
        unset($attributes['parent']);

        return Category::create(array_merge([
            'name' => ucfirst($slug),
            'slug' => $slug,
            'parent_id' => $parent ? $parent->id : null,
            'level' => $parent ? $parent->level + 1 : 1,
            'ordering' => 0,
            'is_active' => 1,
            'is_deletable' => 1,
            'created_by' => get_current_user_id(),
            'updated_by' => get_current_user_id(),
        ], $attributes));
    }

    protected function make_brand(string $slug, array $attributes = []): Brand
    {
        return Brand::create(array_merge([
            'name' => ucfirst($slug),
            'slug' => $slug,
            'is_active' => 1,
            'created_by' => get_current_user_id(),
            'updated_by' => get_current_user_id(),
        ], $attributes));
    }

    protected function make_collection(string $slug, array $attributes = []): Collection
    {
        return Collection::create(array_merge([
            'title' => ucfirst($slug),
            'slug' => $slug,
            'is_active' => 1,
            'ordering' => 0,
            'created_by' => get_current_user_id(),
            'updated_by' => get_current_user_id(),
        ], $attributes));
    }

    /**
     * Send an address through the WordPress request flow and get the name of the route that took it.
     *
     * @param string $path Path with an optional query string.
     * @return string|null Null when WordPress handles the request itself.
     */
    protected function matched_route(string $path): ?string
    {
        remove_filter('redirect_canonical', '__return_false');
        $this->go_to(home_url($path));

        $id = $GLOBALS['wp']->query_vars['kirki_ecommerce_route'] ?? null;

        foreach (['shop.single', 'listing.categories', 'listing.brands', 'listing.collections', 'listing.categories.product', 'listing.brands.product', 'listing.collections.product'] as $name) {
            if ($id !== null && $id === $this->route_id($name)) {
                return $name;
            }
        }

        return $id;
    }

    /**
     * Open an address and get the template file that WordPress loads for it.
     *
     * @param string $path Path with an optional query string.
     * @return string
     */
    protected function visit(string $path): string
    {
        CurrentRoute::reset();
        app(ViewContext::class)->clear();
        $this->go_to(home_url($path));

        $template = (string) apply_filters('template_include', 'theme-template');
        $context = app(ViewContext::class);

        // View data is only readable from the page template, so let the test file read it too.
        if ($context->get_active() !== null) {
            $context->push(array_merge($context->get_active(), ['resolved_path' => (new \ReflectionClass($this))->getFileName()]));
        }

        return $template;
    }

    /**
     * Open an address and get the HTML of the page.
     *
     * @param string $path Path with an optional query string.
     * @return string
     */
    protected function visit_html(string $path): string
    {
        $template = $this->visit($path);
        $this->assertFileExists($template, $path . ' was not answered by the plugin.');

        ob_start();
        include $template;

        return (string) ob_get_clean();
    }

    protected function route_id(string $name): string
    {
        $router = (new \ReflectionClass(Route::class))->getStaticPropertyValue('site_router');
        $routes = new \ReflectionProperty($router, 'routes');
        $routes->setAccessible(true);

        return (string) array_search(Route::find_named_route($name), $routes->getValue($router), true);
    }
}
