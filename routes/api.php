<?php

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Http\Controllers\Api\AnalyticsController;
use Kirki\Ecommerce\App\Http\Controllers\Api\AppConfigController;
use Kirki\Ecommerce\App\Http\Controllers\Api\AttributeController;
use Kirki\Ecommerce\App\Http\Controllers\Api\AttributeValueController;
use Kirki\Ecommerce\App\Http\Controllers\Api\BrandController;
use Kirki\Ecommerce\App\Http\Controllers\Api\OrderCalculationController;
use Kirki\Ecommerce\App\Http\Controllers\Api\CategoryController;
use Kirki\Ecommerce\App\Http\Controllers\Api\OfflinePaymentController;
use Kirki\Ecommerce\App\Http\Controllers\Api\OnboardingController;
use Kirki\Ecommerce\App\Http\Controllers\Api\SetupChecklistController;
use Kirki\Ecommerce\App\Http\Controllers\Api\DashboardController;
use Kirki\Ecommerce\App\Http\Controllers\Api\FirstSaleController;
use Kirki\Ecommerce\App\Http\Controllers\Api\OnlinePaymentController;
use Kirki\Ecommerce\App\Http\Controllers\Api\PaymentMethodController;
use Kirki\Ecommerce\App\Http\Controllers\Api\VariantController;
use Kirki\Ecommerce\App\Http\Controllers\Api\ProductController;
use Kirki\Ecommerce\App\Http\Controllers\Api\TagController;
use Kirki\Ecommerce\App\Http\Controllers\Api\CollectionController;
use Kirki\Ecommerce\App\Http\Controllers\Api\CouponController;
use Kirki\Ecommerce\App\Http\Controllers\Api\CurrencyController;
use Kirki\Ecommerce\App\Http\Controllers\Api\CurrencyExchangeController;
use Kirki\Ecommerce\App\Http\Controllers\Api\CustomerController;
use Kirki\Ecommerce\App\Http\Controllers\Api\CountryController;
use Kirki\Ecommerce\App\Http\Controllers\Api\TaxProfileController;
use Kirki\Ecommerce\App\Http\Controllers\Api\ShippingBoxController;
use Kirki\Ecommerce\App\Http\Controllers\Api\ShippingMethodController;
use Kirki\Ecommerce\App\Http\Controllers\Api\EmailTemplateController;
use Kirki\Ecommerce\App\Http\Controllers\Api\SettingsController;
use Kirki\Ecommerce\App\Http\Controllers\Api\ShippingProfileController;
use Kirki\Ecommerce\App\Http\Controllers\Api\CartController;
use Kirki\Ecommerce\App\Http\Controllers\Api\OrderController;
use Kirki\Ecommerce\App\Http\Controllers\Api\OrderActivityController;
use Kirki\Ecommerce\App\Http\Controllers\Api\ReviewController;
use Kirki\Ecommerce\App\Http\Controllers\Api\PageController;
use Kirki\Ecommerce\App\Http\Controllers\Api\Site\AccountController;
use Kirki\Ecommerce\App\Http\Controllers\Api\Site\AddressController;
use Kirki\Ecommerce\App\Http\Controllers\Api\Site\CheckoutController;
use Kirki\Ecommerce\App\Http\Controllers\Site\OrderActivityController as SiteOrderActivityController;
use Kirki\Ecommerce\App\Http\Controllers\Api\Site\ReviewController as SiteReviewController;
use Kirki\Ecommerce\App\Http\Controllers\Api\Site\SiteController;
use Kirki\Ecommerce\App\Http\Controllers\Api\Site\WishlistController;
use Kirki\Ecommerce\App\Payment\WebhookController;
use Kirki\Ecommerce\Framework\Route;
use Kirki\Ecommerce\Framework\Middlewares\AdminMiddleware;
use Kirki\Ecommerce\Framework\Middlewares\AuthMiddleware;

Route::set_namespace('kirki/ecommerce/v1');

Route::post('/payment/webhook/{provider_id}', [WebhookController::class, 'handle']);
Route::get('/payment/webhook/{provider_id}', [WebhookController::class, 'handle_return']);

Route::group(['middleware' => [AuthMiddleware::class, AdminMiddleware::class]], function () {
    // Onboarding
    Route::get('/onboarding/defaults', [OnboardingController::class, 'defaults']);
    Route::post('/onboarding', [OnboardingController::class, 'store']);
    Route::post('/onboarding/sample-data', [OnboardingController::class, 'import_sample_data']);

    // Setup Checklist
    Route::get('/setup-checklist', [SetupChecklistController::class, 'index']);
    Route::post('/setup-checklist/{step}/complete', [SetupChecklistController::class, 'complete']);

    // Dashboard
    Route::get('/dashboard/overview', [DashboardController::class, 'overview']);
    Route::get('/dashboard/attention', [DashboardController::class, 'attention']);

    // Home first sale
    Route::get('/home/first-sale', [FirstSaleController::class, 'show']);
    Route::post('/home/first-sale/celebrated', [FirstSaleController::class, 'celebrated']);
    Route::post('/home/first-sale/dismiss', [FirstSaleController::class, 'dismiss']);
    Route::post('/home/first-sale/fulfill', [FirstSaleController::class, 'fulfill']);

    // Analytics
    Route::get('/analytics/metrics/{key}', [AnalyticsController::class, 'metric']);
    Route::get('/analytics/regions', [AnalyticsController::class, 'regions']);

    // App Config
    Route::get('/app-config', [AppConfigController::class, 'get']);

    // Tags
    Route::get('/tags', [TagController::class, 'get']);
    Route::get('/tags/{id}', [TagController::class, 'show']);
    Route::post('/tags', [TagController::class, 'create']);
    Route::put('/tags/{id}', [TagController::class, 'update']);
    Route::delete('/tags/{id}', [TagController::class, 'delete']);
    Route::post('/tags/bulk', [TagController::class, 'bulk_actions']);

    // Brands
    Route::get('/brands', [BrandController::class, 'get']);
    Route::get('/brands/{id}', [BrandController::class, 'show']);
    Route::post('/brands', [BrandController::class, 'create']);
    Route::put('/brands/{id}', [BrandController::class, 'update']);
    Route::delete('/brands/{id}', [BrandController::class, 'delete']);
    Route::post('/brands/bulk', [BrandController::class, 'bulk_actions']);

    // Reviews
    Route::get('/reviews', [ReviewController::class, 'get']);
    Route::get('/reviews/summary', [ReviewController::class, 'summary']);
    Route::post('/reviews/bulk', [ReviewController::class, 'bulk']);
    Route::post('/reviews/{id}/replies', [ReviewController::class, 'add_reply'])->where('id', '[\d]+');
    Route::put('/reviews/{id}/replies/{reply_id}', [ReviewController::class, 'update_reply'])->where(['id' => '[\d]+', 'reply_id' => '[\d]+']);
    Route::delete('/reviews/{id}/replies/{reply_id}', [ReviewController::class, 'delete_reply'])->where(['id' => '[\d]+', 'reply_id' => '[\d]+']);

    // Categories
    Route::get('/categories', [CategoryController::class, 'get']);
    Route::get('/categories/{id}', [CategoryController::class, 'show']);
    Route::post('/categories', [CategoryController::class, 'create']);
    Route::put('/categories/{id}', [CategoryController::class, 'update']);
    Route::delete('/categories/{id}', [CategoryController::class, 'delete']);
    Route::post('/categories/bulk', [CategoryController::class, 'bulk_actions']);

    // Collections
    Route::get('/collections', [CollectionController::class, 'get']);
    Route::get('/collections/{id}', [CollectionController::class, 'show']);
    Route::post('/collections', [CollectionController::class, 'create']);
    Route::put('/collections/{id}', [CollectionController::class, 'update']);
    Route::delete('/collections/{id}', [CollectionController::class, 'delete']);
    Route::post('/collections/bulk', [CollectionController::class, 'bulk_actions']);

    // Attributes
    Route::get('/attributes', [AttributeController::class, 'get']);
    Route::get('/attributes/{id}', [AttributeController::class, 'show']);
    Route::post('/attributes', [AttributeController::class, 'create']);
    Route::put('/attributes/{id}', [AttributeController::class, 'update']);
    Route::delete('/attributes/{id}', [AttributeController::class, 'delete']);
    Route::post('/attributes/bulk', [AttributeController::class, 'bulk_actions']);

    // Attribute Values
    Route::get('/attributes/{attribute_id}/values', [AttributeValueController::class, 'get']);
    Route::get('/attributes/{attribute_id}/values/{id}', [AttributeValueController::class, 'show']);
    Route::post('/attributes/{attribute_id}/values', [AttributeValueController::class, 'create']);
    Route::put('/attributes/{attribute_id}/values/{id}', [AttributeValueController::class, 'update']);
    Route::delete('/attributes/{attribute_id}/values/{id}', [AttributeValueController::class, 'delete']);
    Route::post('/attributes/{attribute_id}/values/bulk', [AttributeValueController::class, 'bulk_actions']);
    Route::post('/attributes/{attribute_id}/values/batch', [AttributeValueController::class, 'batch']);

    // Customers
    Route::get('/customers/locations', [CustomerController::class, 'locations']);
    Route::get('/customers/check-email', [CustomerController::class, 'check_email']);
    Route::get('/customers', [CustomerController::class, 'get']);
    Route::get('/customers/{id}', [CustomerController::class, 'show']);
    Route::post('/customers', [CustomerController::class, 'create']);
    Route::put('/customers/{id}', [CustomerController::class, 'update']);
    Route::delete('/customers/{id}', [CustomerController::class, 'delete']);
    Route::post('/customers/bulk', [CustomerController::class, 'bulk_actions']);

    // Currencies
    Route::get('/currencies', [CurrencyController::class, 'get']);
    Route::get('/currencies/list', [CurrencyController::class, 'list']);
    Route::get('/currencies/{id}', [CurrencyController::class, 'show']);
    Route::post('/currencies', [CurrencyController::class, 'create']);
    Route::put('/currencies', [CurrencyController::class, 'update']);
    Route::delete('/currencies/{id}', [CurrencyController::class, 'delete']);
    Route::post('/currencies/bulk', [CurrencyController::class, 'bulk_actions']);

    // Currency Exchange
    Route::get('/currency-exchange/providers', [CurrencyExchangeController::class, 'get_providers']);
    Route::post('/currency-exchange/sync', [CurrencyExchangeController::class, 'sync']);


    // Coupons
    Route::get('/coupons', [CouponController::class, 'get']);
    Route::get('/coupons/{id}', [CouponController::class, 'show'])->where('id', '[\d]+');
    Route::post('/coupons', [CouponController::class, 'create']);
    Route::put('/coupons/{id}', [CouponController::class, 'update'])->where('id', '[\d]+');
    Route::delete('/coupons/{id}', [CouponController::class, 'delete'])->where('id', '[\d]+');
    Route::post('/coupons/bulk', [CouponController::class, 'bulk_actions']);
    Route::get('/coupons/generate-new-code', [CouponController::class, 'generate_new_code']);
    Route::get('/coupons/validate', [CouponController::class, 'validate_code']);
    Route::patch('/coupons/{id}/action', [CouponController::class, 'action'])->where('id', '[\d]+');

    // Products
    Route::get('/product-variants', [ProductController::class, 'get_products_with_variants']);
    Route::get('/products', [ProductController::class, 'get']);
    Route::get('/products/{id}', [ProductController::class, 'show']);
    Route::post('/products', [ProductController::class, 'create']);
    Route::put('/products/{id}', [ProductController::class, 'update']);
    Route::delete('/products/{id}', [ProductController::class, 'delete']);
    Route::post('/products/bulk', [ProductController::class, 'bulk_actions']);
    Route::post('/products/{id}/duplicate', [ProductController::class, 'duplicate'])->where('id', '[\d]+');

    Route::post('/variants/generate-sku', [VariantController::class, 'generate_sku']);
    Route::post('/variants/generate-skus', [VariantController::class, 'generate_skus']);
    Route::get('/variants/bulk/{ids}', [VariantController::class, 'get_by_ids']);
    Route::put('/variants/bulk', [VariantController::class, 'bulk_update']);
    Route::get('/variants', [VariantController::class, 'get']);
    Route::get('/variants/{id}', [VariantController::class, 'show'])->where('id', '[\d]+');
    Route::put('/variants/{id}', [VariantController::class, 'update'])->where('id', '[\d]+');

    // Countries
    Route::get('/countries', [CountryController::class, 'get']);
    Route::get('/countries/{code}', [CountryController::class, 'show']);

    // Tax Profiles
    Route::get('/tax-profiles', [TaxProfileController::class, 'get']);
    Route::get('/tax-profiles/{id}', [TaxProfileController::class, 'show']);
    Route::post('/tax-profiles', [TaxProfileController::class, 'create']);
    Route::put('/tax-profiles/{id}', [TaxProfileController::class, 'update']);
    Route::delete('/tax-profiles/{id}', [TaxProfileController::class, 'delete']);
    Route::post('/tax-profiles/bulk', [TaxProfileController::class, 'bulk_actions']);

    // Shipping Boxes
    Route::get('/shipping-methods', [ShippingMethodController::class, 'get']);
    Route::get('/shipping-boxes', [ShippingBoxController::class, 'get']);
    Route::get('/shipping-boxes/{id}', [ShippingBoxController::class, 'show']);
    Route::post('/shipping-boxes', [ShippingBoxController::class, 'create']);
    Route::put('/shipping-boxes/{id}', [ShippingBoxController::class, 'update']);
    Route::delete('/shipping-boxes/{id}', [ShippingBoxController::class, 'delete']);
    Route::post('/shipping-boxes/bulk', [ShippingBoxController::class, 'bulk_actions']);

    // Settings
    Route::get('/settings/email/{type}/{group}/{key}/preview', [EmailTemplateController::class, 'preview']);
    Route::post('/settings/email/{type}/{group}/{key}/preview/test-mail', [EmailTemplateController::class, 'send_test_mail']);
    Route::post('/settings/email/{type}/{group}/{key}/restore', [EmailTemplateController::class, 'restore']);
    Route::get('/settings/{key}', [SettingsController::class, 'get']);
    Route::put('/settings', [SettingsController::class, 'update']);

    // Shipping Profiles
    Route::get('/shipping-profiles', [ShippingProfileController::class, 'get']);
    Route::get('/shipping-profiles/{id}', [ShippingProfileController::class, 'show']);
    Route::post('/shipping-profiles', [ShippingProfileController::class, 'create']);
    Route::put('/shipping-profiles/{id}', [ShippingProfileController::class, 'update']);
    Route::delete('/shipping-profiles/{id}', [ShippingProfileController::class, 'delete']);
    Route::post('/shipping-profiles/bulk', [ShippingProfileController::class, 'bulk_actions']);

    // Orders
    Route::get('/orders', [OrderController::class, 'get']);
    Route::get('/orders/{id}', [OrderController::class, 'show']);
    Route::get('/orders/{id}/edit', [OrderController::class, 'edit']);
    Route::get('/orders/{id}/shipping-carriers', [OrderController::class, 'shipping_carriers']);
    Route::get('/shipping-carriers/last-used', [OrderController::class, 'last_used_shipping_carrier']);
    Route::post('/orders', [OrderController::class, 'store']);
    Route::get('/orders/{order_id}/refundable', [OrderController::class, 'refundable']);
    Route::post('/orders/{order_id}/refunds', [OrderController::class, 'create_refund']);
    Route::put('/orders/{order_id}/refunds/{id}', [OrderController::class, 'update_refund']);
    Route::delete('/orders/{order_id}/refunds/{id}', [OrderController::class, 'delete_refund']);
    Route::patch('/orders/{order_id}/refunds/{id}/action', [OrderController::class, 'refund_action']);
    Route::get('/orders/{order_id}/activities', [OrderActivityController::class, 'get']);
    Route::post('/orders/{order_id}/activities', [OrderActivityController::class, 'store']);
    Route::delete('/orders/{order_id}/activities/{id}', [OrderActivityController::class, 'delete']);
    Route::patch('/orders/{id}/action', [OrderController::class, 'action'])->where('id', '[\d]+');
    Route::patch('/orders/{id}', [OrderController::class, 'partial'])->where('id', '[\d]+');
    Route::put('/orders/{id}', [OrderController::class, 'update']);
    Route::delete('/orders/{id}', [OrderController::class, 'delete']);
    Route::post('/orders/bulk', [OrderController::class, 'bulk_actions']);
    Route::post('/calculate/order', [OrderCalculationController::class, 'get']);

    // Pages
    Route::get('/pages', [PageController::class, 'get']);
    Route::post('/pages/fix', [PageController::class, 'run_fix']);

    // Payment Methods
    Route::get('/payment-methods', [PaymentMethodController::class, 'get']);
    Route::put('/payment-methods/order', [PaymentMethodController::class, 'reorder']);

    // Online Payments
    Route::get('/online-payments/installable', [OnlinePaymentController::class, 'all']);
    Route::post('/online-payments/install', [OnlinePaymentController::class, 'install']);
    Route::post('/online-payments/update', [OnlinePaymentController::class, 'update_plugin']);
    Route::get('/online-payments', [OnlinePaymentController::class, 'get']);
    Route::get('/online-payments/{id}', [OnlinePaymentController::class, 'show']);
    Route::put('/online-payments/{id}', [OnlinePaymentController::class, 'update']);
    Route::patch('/online-payments/{id}', [OnlinePaymentController::class, 'set_enabled']);
    Route::delete('/online-payments/{id}', [OnlinePaymentController::class, 'uninstall']);

    // Offline Payments
    Route::get('/offline-payments', [OfflinePaymentController::class, 'get']);
    Route::get('/offline-payments/{id}', [OfflinePaymentController::class, 'show']);
    Route::post('/offline-payments', [OfflinePaymentController::class, 'create']);
    Route::put('/offline-payments/{id}', [OfflinePaymentController::class, 'update']);
    Route::patch('/offline-payments/{id}', [OfflinePaymentController::class, 'set_enabled']);
    Route::delete('/offline-payments/{id}', [OfflinePaymentController::class, 'delete']);
});

// Site api endpoints.
Route::get('/shop/products', [SiteController::class, 'products']);

// Product review api endpoint, public.
Route::get('/products/{id}/reviews', [SiteReviewController::class, 'index'])->where('id', '[\d]+');

// Cart api endpoints for guest card.
Route::get('/cart', [CartController::class, 'get']);
Route::post('/cart/items', [CartController::class, 'add_item']);
Route::put('/cart/items/{id}', [CartController::class, 'update_item']);
Route::delete('/cart/items/{id}', [CartController::class, 'remove_item']);
Route::delete('/cart', [CartController::class, 'empty_cart']);
Route::put('/cart', [CartController::class, 'update']);
Route::post('/checkout', [CheckoutController::class, 'store'])
    ->throttle(10, 1);
Route::post('/cart/coupon', [CartController::class, 'apply_coupon'])
    ->throttle(10, 1);
Route::delete('/cart/coupon', [CartController::class, 'remove_coupon']);

// Account api endpoints (self-service, logged-in customer only).
Route::group([
    'prefix' => 'account',
    'middleware' => AuthMiddleware::class,
], function () {
    Route::get('/orders', [AccountController::class, 'customer_orders']);
    Route::get('/orders/{id}/activities', [SiteOrderActivityController::class, 'get']);
    Route::put('/profile', [AccountController::class, 'update_profile']);
    Route::put('/password-change', [AccountController::class, 'change_password']);

    Route::get('/addresses', [AddressController::class, 'index']);
    Route::get('/addresses/{id}', [AddressController::class, 'show']);
    Route::post('/addresses', [AddressController::class, 'store']);
    Route::put('/addresses/{id}', [AddressController::class, 'update']);
    Route::delete('/addresses/{id}', [AddressController::class, 'destroy']);
    Route::patch('/addresses/{id}/set-default', [AddressController::class, 'set_default']);

    Route::get('/wishlist', [WishlistController::class, 'get']);
    Route::post('/wishlist', [WishlistController::class, 'add_item']);
    Route::delete('/wishlist/{id}', [WishlistController::class, 'remove_item'])->where('id', '[\d]+');
    Route::delete('/wishlist/empty', [WishlistController::class, 'empty_wishlist']);

    Route::post('/reviews', [SiteReviewController::class, 'store'])->throttle(5, 1);
    Route::get('/reviewable-items', [SiteReviewController::class, 'reviewable_items']);
    Route::put('/reviews/{id}', [SiteReviewController::class, 'update'])->where('id', '[\d]+');
    Route::delete('/reviews/{id}', [SiteReviewController::class, 'delete'])->where('id', '[\d]+');
    Route::post('/reviews/{id}/replies', [SiteReviewController::class, 'add_reply'])->where('id', '[\d]+')->throttle(5, 1);
    Route::put('/reviews/{id}/replies/{reply_id}', [SiteReviewController::class, 'update_reply'])->where(['id' => '[\d]+', 'reply_id' => '[\d]+']);
    Route::delete('/reviews/{id}/replies/{reply_id}', [SiteReviewController::class, 'delete_reply'])->where(['id' => '[\d]+', 'reply_id' => '[\d]+']);

    // Resend verification email.
    Route::post('/resend-verification-email', [AccountController::class, 'resend_verification_email'])
        ->throttle(1, 2);
});
