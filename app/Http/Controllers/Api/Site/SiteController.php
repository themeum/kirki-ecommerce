<?php

/**
 * Site Controller for API Endpoints
 *
 * @package Kirki\Ecommerce\App\Http\Controllers\Api\Site
 * @author Themeum <support@themeum.com>
 * @link https://themeum.com
 * @since 1.0.0
 */

namespace Kirki\Ecommerce\App\Http\Controllers\Api\Site;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Http\Requests\Site\ShopProductsRequest;
use Kirki\Ecommerce\App\Resources\Site\Shop\ShopProductResource;
use Kirki\Ecommerce\App\Services\ListingService;
use Kirki\Ecommerce\App\Services\ProductService;
use Kirki\Ecommerce\App\Supports\Template;
use Kirki\Ecommerce\App\Supports\Url;
use Kirki\Ecommerce\Framework\Exceptions\NotFoundException;
use Kirki\Ecommerce\Framework\Http\Response;

use function Kirki\Ecommerce\Framework\include_view;
use function Kirki\Ecommerce\Framework\response;
use function Kirki\Ecommerce\Framework\throw_if;

/**
 * REST controller serving storefront data for the shop page.
 *
 * @since 1.0.0
 */
class SiteController
{
    /**
     * List shop products, with their filters and pagination, as JSON or rendered HTML.
     *
     * With `format=html` the product list and pagination are rendered through the shop views instead of returned as data.
     * With `listing` and `listing_slug` only the products of that category, brand or collection are listed.
     *
     * @since 1.0.0
     *
     * @param ShopProductsRequest $request
     * @param ProductService      $product_service
     * @param ListingService      $listing_service
     * @return \Kirki\Ecommerce\Framework\Http\JsonResponse Items, pagination and available filters.
     * @throws NotFoundException When no active category, brand or collection has the listing slug.
     */
    public function products(ShopProductsRequest $request, ProductService $product_service, ListingService $listing_service)
    {
        $format = $request->string('format', 'json');
        $filters = $request->sanitized();
        $listing_type = $request->string('listing', '');
        $listing_slug = $request->string('listing_slug', '');
        $listing_filter = [];

        if ($listing_type !== '') {
            $listing = $listing_service->find_active($listing_type, $listing_slug);

            throw_if($listing === null, __('Product list not found.', 'kirki-ecommerce'), NotFoundException::class, Response::NOT_FOUND);

            $listing_filter = $listing_service->get_product_filter($listing_type, $listing);
        }

        $data       = $product_service->shop_page_data(array_merge($filters, $listing_filter));
        $paginator  = $data['products'];
        $products   = ShopProductResource::collection($paginator->items()->all());

        if ($listing_type !== '') {
            $products = $listing_service->add_listing_to_cards($products, $listing_type, $listing_slug);
        }

        if ($format === 'html') {
            ob_start();
            include_view('site.shop.parts.list', [
                'products' => $products,
                'clear_filters_url' => $listing_type !== '' ? Url::get_listing_url($listing_type, $listing_slug) : null,
            ]);
            $products_html = ob_get_clean();

            ob_start();
            Template::render_pagination($paginator);
            $pagination_html = ob_get_clean();

            $data = [
                'items'   => $products_html,
                'pagination' => $pagination_html,
                'filters'    => $filters,
            ];
        } else {
            $pagination = $paginator->to_array();
            unset($pagination['results']);

            $data = [
                'items'   => $products,
                'pagination' => $pagination,
                'filters'    => $filters,
            ];
        }

        return response()->json([
            'data' => $data,
            'message' => __('Product retrieved successfully.', 'kirki-ecommerce'),
        ]);
    }
}
