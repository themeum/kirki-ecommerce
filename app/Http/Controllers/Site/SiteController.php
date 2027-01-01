<?php

/**
 * Site Controller
 *
 * @package Kirki\Ecommerce\App\Http\Controllers\Site
 * @author Themeum <support@themeum.com>
 * @link https://themeum.com
 * @since 1.0.0
 */

namespace Kirki\Ecommerce\App\Http\Controllers\Site;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\ConsentLocations;
use Kirki\Ecommerce\App\Constants\ListingTypes;
use Kirki\Ecommerce\App\Constants\Order\PaymentStatus;
use Kirki\Ecommerce\App\Constants\Product\ProductStatus;
use Kirki\Ecommerce\App\Http\Requests\Site\ShopPageFilterRequest;
use Kirki\Ecommerce\App\Models\Brand;
use Kirki\Ecommerce\App\Models\Category;
use Kirki\Ecommerce\App\Models\Product;
use Kirki\Ecommerce\App\Facades\Money;
use Kirki\Ecommerce\App\Payment\Facades\Payment;
use Kirki\Ecommerce\App\Services\CurrencyService;
use Kirki\Ecommerce\App\Resources\Site\Order\OrderResource as SiteOrderResource;
use Kirki\Ecommerce\App\Services\ProductService;
use Kirki\Ecommerce\App\Resources\Product\ProductResource;
use Kirki\Ecommerce\App\Resources\Site\Cart\CartResource as SiteCartResource;
use Kirki\Ecommerce\App\Resources\Site\Order\OrderActivityResource;
use Kirki\Ecommerce\App\Resources\Site\Shop\ShopProductResource;
use Kirki\Ecommerce\App\Services\AddressService;
use Kirki\Ecommerce\Framework\Collections\Collection;
use Kirki\Ecommerce\Framework\Database\Query\Paginator;
use Kirki\Ecommerce\App\Services\CartService;
use Kirki\Ecommerce\App\Services\LegalConsentService;
use Kirki\Ecommerce\App\Services\ListingService;
use Kirki\Ecommerce\App\Services\OrderActivityService;
use Kirki\Ecommerce\App\Services\OrderService;
use Kirki\Ecommerce\App\Services\ReviewService;
use Kirki\Ecommerce\App\Supports\Template;
use Kirki\Ecommerce\App\Supports\Url;
use Kirki\Ecommerce\App\Supports\Utils;
use Kirki\Ecommerce\Framework\Http\Request;
use Kirki\Ecommerce\Framework\Http\Superglobals;
use Kirki\Ecommerce\Framework\Route;
use Kirki\Ecommerce\Framework\View\View;

use function Kirki\Ecommerce\App\customer;
use function Kirki\Ecommerce\Framework\app;
use function Kirki\Ecommerce\Framework\user;
use function Kirki\Ecommerce\Framework\view;

/**
 * Serves the storefront pages: shop, category, brand and collection pages, single product, cart, checkout, account, and order tracking.
 *
 * @since 1.0.0
 */
class SiteController
{
    /** @var ProductService */
    protected $product_service;

    /**
     * Store the product service.
     *
     * @since 1.0.0
     *
     * @param ProductService $product_service Product service.
     */
    public function __construct(ProductService $product_service)
    {
        $this->product_service = $product_service;
    }

    /**
     * Render the shop page with the filtered, paginated product list, categories and brands.
     *
     * @since 1.0.0
     *
     * @param ShopPageFilterRequest $request Validated shop filter request.
     * @return \Kirki\Ecommerce\Framework\View\View|string Shop view.
     */
    public function shop_page(ShopPageFilterRequest $request)
    {
        $override = Template::override('shop', $request);

        if ($override) {
            return $override;
        }

        $sanitized_input = $request->sanitized();
        $shop_page_data = $this->product_service->shop_page_data($sanitized_input);

        $products = $this->paginate_cards(
            $shop_page_data['products'],
            ShopProductResource::collection($shop_page_data['products']->items()->all())
        );

        $data = [
            'filters'    => $shop_page_data['filters'],
            'products'   => $products,
            'categories' => Category::all(),
            'brands'     => Brand::all(),
        ];

        return view('site.shop', $data)->layout(false);
    }

    /**
     * Render the page of a category, brand or collection with its filtered, paginated products.
     *
     * @since 1.2.0
     *
     * @param ShopPageFilterRequest $request         Validated shop filter request.
     * @param ListingService        $listing_service Listing service.
     * @return View|string Listing view, or the not-found view.
     */
    public function listing_page(ShopPageFilterRequest $request, ListingService $listing_service)
    {
        $type = $request->string('listing_type', '');
        $override = Template::override("listing.{$type}", $request);

        if ($override) {
            return $override;
        }

        $item = $listing_service->find_active($type, $request->string('listing_slug', ''));

        if ($item === null) {
            return view('site.shop.not-found')->layout(false);
        }

        $filters = $request->sanitized();
        $listing_filter = $listing_service->get_product_filter($type, $item);
        $paginator = $this->product_service->shop_page_data(array_merge($filters, $listing_filter))['products'];
        $cards = ShopProductResource::collection($paginator->items()->all());
        $is_category = $type === ListingTypes::CATEGORIES;
        $is_empty = $paginator->total() === 0;

        // A search that finds nothing does not make the listing empty.
        if ($is_empty && !empty($filters['search'])) {
            $is_empty = $this->product_service->shop_page_data($listing_filter)['products']->total() === 0;
        }

        return view('site.shop.listing', [
            'listing' => $listing_service->to_array($type, $item),
            'is_empty' => $is_empty,
            'filters' => $filters,
            'products' => $this->paginate_cards($paginator, $listing_service->add_listing_to_cards($cards, $type, $item->slug)),
            'parents' => $is_category ? $listing_service->get_parent_links($item) : [],
            'children' => $is_category ? $listing_service->get_child_links($item) : [],
        ])->layout(false);
    }

    /**
     * Render the single product page at an address inside a category, brand or collection.
     *
     * Redirects to the permanent product address and exits when the product is not in that listing.
     *
     * @since 1.2.0
     *
     * @param Request        $request         Current request.
     * @param ListingService $listing_service Listing service.
     * @return View|string Single product view, or the not-found view.
     */
    public function listing_product_page(Request $request, ListingService $listing_service)
    {
        $type = $request->string('listing_type', '');
        $slug = $request->string('slug', '');
        $item = $listing_service->find_active($type, $request->string('listing_slug', ''));
        $product = Product::with(['categories', 'collections'])
            ->where('slug', $slug)
            ->where('status', ProductStatus::PUBLISHED)
            ->first();

        if (!$product) {
            return view('site.shop.not-found')->layout(false);
        }

        if ($item === null || !$listing_service->has_product($type, $item, $product)) {
            $query = http_build_query(Superglobals::query());

            Url::redirect(Url::get_product_url($slug) . ($query !== '' ? '?' . $query : ''), [], 301);
        }

        // From here this is the product page: SEO, inline scripts, the admin bar and overrides check this name.
        Route::set_current_route('shop.single', ['slug' => $slug]);

        $view = $this->shop_single_page($request);

        return $view instanceof View ? $view->with(['listing' => $listing_service->to_array($type, $item)]) : $view;
    }

    /**
     * Render a single product page, looked up by the slug route parameter.
     *
     * Only published products are shown, unless the request carries a valid preview nonce.
     * Renders the not-found view when no product matches.
     *
     * @since 1.0.0
     *
     * @param Request $request Current request.
     * @return \Kirki\Ecommerce\Framework\View\View|string Single product view, or the not-found view.
     */
    public function shop_single_page(Request $request)
    {
        $override = Template::override('shop.single', $request);

        if ($override) {
            return $override;
        }

        $slug = $request->string('slug', '');

        $query = Product::with([
            'brand',
            'currency',
            'categories',
            'tags',
            'collections',
            'attributes',
            'attribute_values',
            'variants.attribute_values',
            'media'
        ])->where('slug', $slug);

        $has_valid_preview_nonce = $request->bool('preview', false)
            && (
                $request->has('preview_nonce')
                && $this->product_service->verify_product_preview_nonce($slug, $request->string('preview_nonce', ''))
            );

        if (!$has_valid_preview_nonce) {
            $query->where('status', ProductStatus::PUBLISHED);
        }

        $product = $query->first();
        if (! $product) {
            return view('site.shop.not-found')->layout(false);
        }

        $resource = ProductResource::make($product);
        $resource['reviews_section'] = app(ReviewService::class)->storefront_section($product, (int) user()->get_id());

        return view('site.shop.single', $resource)->layout(false);
    }

    /**
     * Render the cart page for the current cart, without calculating tax.
     *
     * @since 1.0.0
     *
     * @param Request     $request      Current request.
     * @param CartService $cart_service Cart service.
     * @return \Kirki\Ecommerce\Framework\View\View|string Cart view.
     */
    public function cart_page(Request $request, CartService $cart_service)
    {
        $override = Template::override('cart', $request);

        if ($override) {
            return $override;
        }

        $cart = $cart_service->get_current_cart();
        $calculate_tax = false;
        $cart_resource = SiteCartResource::make($cart, $calculate_tax);

        return view('site.cart', ['cart' => $cart_resource])->layout(false);
    }

    /**
     * Render the checkout page, or the order success or failed page when the order query argument says so.
     *
     * Redirects to the home page and exits when the finished order cannot be found, and to the
     * cart page and exits when the cart is empty.
     *
     * @since 1.0.0
     *
     * @param Request        $request         Current request.
     * @param CartService    $cart_service    Cart service.
     * @param OrderService   $order_service   Order service.
     * @param AddressService $address_service Address service.
     * @return \Kirki\Ecommerce\Framework\View\View|string Checkout, order success or order failed view.
     */
    public function checkout_page(
        Request $request,
        CartService $cart_service,
        OrderService $order_service,
        AddressService $address_service
    ) {
        $override = Template::override('checkout', $request);

        if ($override) {
            return $override;
        }

        $status = $request->get('order');
        $uuid = $request->get('uuid');

        if (in_array($status, ['success', 'failed'], true) && $uuid) {
            $order = $order_service->find_order_by_uuid($uuid);

            if (is_null($order)) {
                Url::redirect(home_url());
            }

            $is_offline_payment = $order->payment_metadata['payment_provider']['is_offline'] ?? false;

            if ($is_offline_payment && $status === 'failed') {
                Url::redirect(home_url());
            }

            return view("site.order-{$status}", [
                'order' => SiteOrderResource::make($order),
            ])->layout(false);
        }

        $cart = $cart_service->get_current_cart();

        if (! $cart || empty($cart->items) || $cart->items->is_empty()) {
            Url::redirect(Url::get_cart_url());
        }

        $customer = customer();
        $customer_id      = $customer ? $customer->get_customer_id() : null;
        $addresses        = $customer_id ? $address_service->all_for_customer($customer_id) : [];
        $display_currency = Money::resolve_display_currency();
        $payment_gateways = Payment::get_checkout_providers($display_currency);
        $payment_notice   = Payment::get_currency_unavailable_notice($display_currency, app(CurrencyService::class)->get_active_currency_codes());
        $cart = SiteCartResource::make($cart);

        if (!empty($cart['invalid_item'])) {
            Url::redirect(Url::get_cart_url());
        }

        $data = [
            'customer'         => $customer,
            'addresses'        => $addresses,
            'payment_gateways' => $payment_gateways,
            'payment_notice'   => $payment_notice,
            'countries'        => Utils::get_countries(),
            'cart'             => $cart,
            'consents'         => app(LegalConsentService::class)->get_renderable(ConsentLocations::CHECKOUT),
        ];

        return view('site.checkout', $data)->layout(false);
    }

    /**
     * Render the account page.
     *
     * @since 1.0.0
     *
     * @param Request $request Current request.
     * @return \Kirki\Ecommerce\Framework\View\View Account view.
     */
    public function account_page(Request $request)
    {
        return view('site.account')->layout(false);
    }

    /**
     * Render the order tracking page for the order UUID in the request, with its activity timeline.
     *
     * Renders the page with an error message when the UUID is missing or matches no order.
     *
     * @since 1.0.0
     *
     * @param Request              $request               Current request.
     * @param OrderService         $order_service         Order service.
     * @param OrderActivityService $order_activity_service Order activity service.
     * @return \Kirki\Ecommerce\Framework\View\View|string Order tracking view.
     */
    public function order_tracking_page(Request $request, OrderService $order_service, OrderActivityService $order_activity_service)
    {
        $override = Template::override('order_tracking', $request);

        if ($override) {
            return $override;
        }

        $order_uuid = $request->string('uuid', '');

        if (empty($order_uuid)) {
            return view('site.order-tracking', ['errors' => [__('Invalid order ID or order not found', 'kirki-ecommerce')]])->layout(false);
        }

        $order = $order_service->find_order_by_uuid($order_uuid);
        if (! $order) {
            return view('site.order-tracking', ['errors' => [__('Invalid order ID or order not found', 'kirki-ecommerce')]])->layout(false);
        }

        $order_resource = SiteOrderResource::make($order);

        $activities = $order_activity_service->get_order_activity($order->id);

        $activities_resource = OrderActivityResource::collection($activities);

        return view('site.order-tracking', ['order' => $order_resource, 'activities' => $activities_resource])->layout(false);
    }

    /**
     * Build a paginator of product cards from a paginator of products.
     *
     * @since 1.2.0
     *
     * @param Paginator                        $paginator Paginator of products.
     * @param array<int, array<string, mixed>> $cards     ShopProductResource arrays of the same page.
     * @return Paginator
     */
    protected function paginate_cards(Paginator $paginator, array $cards)
    {
        return new Paginator(
            new Collection($cards),
            $paginator->total(),
            $paginator->get_per_page(),
            $paginator->get_current_page()
        );
    }
}
