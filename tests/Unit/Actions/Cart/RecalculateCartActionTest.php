<?php

namespace Kirki\Ecommerce\Tests\Unit\Actions\Cart;

use Kirki\Ecommerce\App\Actions\Cart\RecalculateCartAction;
use Kirki\Ecommerce\App\Constants\Coupon\DiscountType;
use Kirki\Ecommerce\App\Constants\Order\OrderTaxDestination;
use Kirki\Ecommerce\App\DTO\Calculation\CalculationContextDTO;
use Kirki\Ecommerce\App\DTO\Calculation\CalculationItemDTO;
use Kirki\Ecommerce\App\DTO\Calculation\StoredOrderTermsDTO;
use Kirki\Ecommerce\App\DTO\Discount\DiscountCalculationResultDTO;
use Kirki\Ecommerce\App\Models\Coupon;
use Kirki\Ecommerce\App\Models\OrderCoupon;
use Kirki\Ecommerce\App\Services\CartService;
use Kirki\Ecommerce\App\Services\CouponService;
use Kirki\Ecommerce\App\Services\DiscountService;
use Kirki\Ecommerce\App\Services\OrderService;
use Kirki\Ecommerce\App\Services\ShippingService;
use Kirki\Ecommerce\Tests\Support\BindsTaxDependencies;
use Kirki\Ecommerce\Tests\Unit\TestCase;

use function Kirki\Ecommerce\Framework\collection;

class RecalculateCartActionTest extends TestCase
{
    use BindsTaxDependencies;

    /**
     * A single exclusive-tax item, no discount, no shipping: tax is added
     * on top of the subtotal.
     *
     * @return void
     */
    public function test_exclusive_tax_adds_tax_on_top_of_the_subtotal(): void
    {
        $this->bind_default_region(15, 0, false);

        $context = $this->make_context([$this->make_item(1, 10000)], [
            'shipping_address' => ['country' => 'BD'],
        ]);

        $result = $this->make_action()->execute($context);
        $item = $result->items[1];

        $this->assertSame(10000, $item->base_subtotal);
        $this->assertSame(1500, $item->base_tax_amount);
        $this->assertSame(0, $item->base_discount_amount);
        $this->assertSame(11500, $item->base_total);
        $this->assertSame(1, $item->tax_lines[0]->item_id);

        // Tax-exclusive pricing: nothing to extract, so these are untouched pass-throughs of the catalog price.
        $this->assertSame(10000, $item->base_unit_price);
        $this->assertSame(10000, $item->base_regular_unit_price);
        $this->assertSame(10000, $item->base_product_total);
        // Not on sale: the regular-price total's own tax matches the current-price tax exactly.
        $this->assertSame(1500, $item->base_regular_tax_amount);
        $this->assertSame($item->base_tax_amount, $item->base_regular_tax_amount);

        $this->assertSame(10000, $result->base_subtotal);
        $this->assertSame(1500, $result->base_tax_total);
        $this->assertSame(11500, $result->base_total);
    }

    /**
     * A single inclusive-tax item: the tax is extracted from the total, and
     * also from the subtotal, unit price and regular unit price - all of
     * which are always net of tax. Only the total stays gross (the amount
     * actually charged). With no discount, the base is the item's own
     * catalog price, so extraction is exact: subtotal + tax reconstructs
     * the original gross catalog price.
     *
     * @return void
     */
    public function test_inclusive_tax_extracts_tax_without_adding_it(): void
    {
        $this->bind_default_region(20, 0, true);

        $context = $this->make_context([$this->make_item(1, 12000)], [
            'shipping_address' => ['country' => 'BD'],
        ]);

        $result = $this->make_action()->execute($context);
        $item = $result->items[1];

        $this->assertSame(2000, $item->base_tax_amount);
        $this->assertSame(12000, $item->base_total);

        $this->assertSame(10000, $item->base_subtotal);
        $this->assertSame(12000, $item->base_subtotal + $item->base_tax_amount);

        $this->assertSame(10000, $item->base_unit_price);
        $this->assertSame(10000, $item->base_regular_unit_price);
        $this->assertSame(10000, $item->base_product_total);
        // Not on sale: the regular-price total's own tax matches the current-price tax exactly.
        $this->assertSame(2000, $item->base_regular_tax_amount);
        $this->assertSame($item->base_tax_amount, $item->base_regular_tax_amount);

        $this->assertSame(10000, $result->base_subtotal);
        $this->assertSame(12000, $result->base_total);
        $this->assertSame(2000, $result->base_tax_total);
    }

    /**
     * An item bought on sale keeps its regular unit price above its charged
     * unit price after both are extracted of the same embedded tax - the
     * on-sale ordering strikethrough pricing depends on survives.
     *
     * @return void
     */
    public function test_sale_item_regular_and_unit_price_both_exclude_tax(): void
    {
        $this->bind_default_region(20, 0, true);

        $context = $this->make_context([$this->make_item(1, 8000, 1, ['base_product_total' => 10000])], [
            'shipping_address' => ['country' => 'BD'],
        ]);

        $result = $this->make_action()->execute($context);
        $item = $result->items[1];

        $this->assertLessThan($item->base_regular_unit_price, $item->base_unit_price);
        $this->assertSame(6667, $item->base_unit_price);
        $this->assertSame(8334, $item->base_regular_unit_price);
        $this->assertSame(8334, $item->base_product_total);
        // On sale: the regular-price total's own tax is computed against
        // the regular (higher) base, so it differs from the current-price tax.
        $this->assertSame(1667, $item->base_regular_tax_amount);
        $this->assertNotSame($item->base_tax_amount, $item->base_regular_tax_amount);
    }

    /**
     * A fully-discounted item under tax-inclusive pricing has a zero
     * taxable base, but the tax is still excluded from its subtotal and
     * unit prices: the tax before any discount is the base, not the
     * (zero) tax after it.
     *
     * @return void
     */
    public function test_fully_discounted_item_under_inclusive_tax_still_excludes_tax(): void
    {
        $this->bind_default_region(10, 0, true);

        $context = $this->make_context([$this->make_item(1, 11000)], [
            'shipping_address' => ['country' => 'BD'],
        ]);

        $discount_service = $this->createMock(DiscountService::class);
        $discount_service->method('calculate')->willReturn($this->make_discount_result(0, [1 => 11000]));

        $result = $this->make_action(['discount_service' => $discount_service])->execute($context);
        $item = $result->items[1];

        $this->assertSame(11000, $item->base_discount_amount);
        $this->assertSame(0, $item->base_tax_amount);
        $this->assertSame(0, $item->base_total);
        $this->assertSame(10000, $item->base_subtotal);
        $this->assertSame(10000, $item->base_unit_price);
        $this->assertSame(10000, $item->base_regular_unit_price);
        $this->assertSame(1000, $item->base_regular_tax_amount);
        $this->assertSame(1000, $item->base_discount_tax_amount);
    }

    /**
     * An order-wide coupon under tax-inclusive pricing lowers the tax, but
     * not the item's catalog figures: those stay as the catalog had them.
     *
     * @return void
     */
    public function test_order_coupon_under_inclusive_tax_keeps_catalog_figures(): void
    {
        $this->bind_default_region(10, 0, true);

        $context = $this->make_context([$this->make_item(1, 11000)], [
            'shipping_address' => ['country' => 'BD'],
        ]);

        $result = $this->make_action(['discount_service' => $this->make_discount_service($this->make_discount_result(0, [1 => 5500]))])->execute($context);
        $item = $result->items[1];

        $this->assertSame(500, $item->base_tax_amount);
        $this->assertSame(5500, $item->base_total);
        $this->assertSame(10000, $item->base_subtotal);
        $this->assertSame(500, $item->base_discount_tax_amount);
        $this->assertSame(11000, $item->base_catalog_regular_price);
        $this->assertSame(11000, $item->base_catalog_sale_price);
        $this->assertSame(11000, $item->base_catalog_product_coupon_discounted_subtotal);
    }

    /**
     * Only product-scoped coupons reduce the catalog product-coupon-discounted
     * subtotal; the order-wide coupon's share still lowers the tax.
     *
     * @return void
     */
    public function test_product_and_order_coupons_split_under_inclusive_tax(): void
    {
        $this->bind_default_region(10, 0, true);

        $context = $this->make_context([$this->make_item(1, 5500, 2)], [
            'shipping_address' => ['country' => 'BD'],
        ]);

        // 1100 from a product coupon, 990 from an order-wide coupon.
        $discount_result = $this->make_discount_result(0, [1 => 2090]);
        $discount_result->product_item_discounts = [1 => 1100];

        $result = $this->make_action(['discount_service' => $this->make_discount_service($discount_result)])->execute($context);
        $item = $result->items[1];

        $this->assertSame(9900, $item->base_catalog_product_coupon_discounted_subtotal);
        $this->assertSame(810, $item->base_tax_amount);
        $this->assertSame(190, $item->base_discount_tax_amount);
        $this->assertSame(8910, $item->base_total);
    }

    /**
     * A sale item records both catalog unit prices exactly as the variant had them.
     *
     * @return void
     */
    public function test_sale_item_records_catalog_regular_and_sale_prices(): void
    {
        $this->bind_default_region(10, 0, true);

        $context = $this->make_context([$this->make_item(1, 9900, 2, ['base_product_total' => 12100])], [
            'shipping_address' => ['country' => 'BD'],
        ]);

        $result = $this->make_action()->execute($context);
        $item = $result->items[1];

        $this->assertSame(12100, $item->base_catalog_regular_price);
        $this->assertSame(9900, $item->base_catalog_sale_price);
        $this->assertSame(19800, $item->base_catalog_product_coupon_discounted_subtotal);
        $this->assertSame(0, $item->base_discount_tax_amount);
    }

    /**
     * Under tax-exclusive pricing the catalog figures are already net, and
     * the discount tax is the tax the discount removed from on top.
     *
     * @return void
     */
    public function test_catalog_figures_under_exclusive_tax(): void
    {
        $this->bind_default_region(15, 0, false);

        $context = $this->make_context([$this->make_item(1, 10000)], [
            'shipping_address' => ['country' => 'BD'],
        ]);

        $result = $this->make_action(['discount_service' => $this->make_discount_service($this->make_discount_result(0, [1 => 2000]))])->execute($context);
        $item = $result->items[1];

        $this->assertSame(10000, $item->base_subtotal);
        $this->assertSame(10000, $item->base_catalog_sale_price);
        $this->assertSame(10000, $item->base_catalog_product_coupon_discounted_subtotal);
        $this->assertSame(1200, $item->base_tax_amount);
        $this->assertSame(300, $item->base_discount_tax_amount);
    }

    /**
     * A zero-rate destination (no configured tax region) produces zero tax
     * on the regular-price total too, not just the current price - the rate
     * used is 0, so `calculate_regular_tax_amount()`'s multiplication is a
     * genuine zero, not a divide-by-zero or skipped computation.
     *
     * @return void
     */
    public function test_regular_tax_amount_is_zero_for_an_unconfigured_country(): void
    {
        $this->bind_full_tax_settings([
            ['code' => 'BD', 'is_enabled' => true, 'is_central_tax_enabled' => true, 'central_product_tax' => 15, 'central_shipping_tax' => 5, 'rules' => [], 'states' => []],
        ]);

        $context = $this->make_context([$this->make_item(1, 8000, 1, ['base_product_total' => 10000])], [
            'shipping_address' => ['country' => 'US'],
        ]);

        $result = $this->make_action()->execute($context);
        $item = $result->items[1];

        $this->assertSame(0, $item->base_tax_amount);
        $this->assertSame(0, $item->base_regular_tax_amount);
    }

    /**
     * The regular-price total's own tax scales with quantity the same way
     * the total itself does - it's computed against the already
     * quantity-multiplied `base_product_total`, not the per-unit price.
     *
     * @return void
     */
    public function test_regular_tax_amount_scales_with_quantity(): void
    {
        $this->bind_default_region(20, 0, true);

        $context = $this->make_context([$this->make_item(1, 8000, 3, ['base_product_total' => 10000])], [
            'shipping_address' => ['country' => 'BD'],
        ]);

        $result = $this->make_action()->execute($context);
        $item = $result->items[1];

        $this->assertSame(24999, $item->base_product_total);
        $this->assertSame(5000, $item->base_regular_tax_amount);
    }

    /**
     * The regular-price total's own tax is computed independently of any
     * item-level coupon discount - a coupon reduces the current-price
     * taxable base, but the regular price (and its tax) is untouched by it.
     *
     * @return void
     */
    public function test_regular_tax_amount_is_unaffected_by_an_item_coupon_discount(): void
    {
        $this->bind_default_region(20, 0, true);

        $context = $this->make_context([$this->make_item(1, 8000, 1, ['base_product_total' => 10000])], [
            'shipping_address' => ['country' => 'BD'],
        ]);

        $discount_service = $this->createMock(DiscountService::class);
        $discount_service->method('calculate')->willReturn($this->make_discount_result(0, [1 => 3000]));

        $result = $this->make_action(['discount_service' => $discount_service])->execute($context);
        $item = $result->items[1];

        $this->assertSame(1667, $item->base_regular_tax_amount);
    }

    /**
     * The amount-consistency invariant that must hold in exclusive mode:
     * total = subtotal - discount + tax (tax genuinely added on top).
     *
     * @return void
     */
    public function test_total_reconciles_with_subtotal_discount_and_tax_in_exclusive_mode(): void
    {
        $item = $this->calculate_reconciliation_item(false);

        $this->assertSame($item->base_subtotal - $item->base_discount_amount + $item->base_tax_amount, $item->base_total);
    }

    /**
     * In inclusive mode, `total = taxable_amount = net_total - discount` is
     * unaffected by the subtotal-tax-exclusivity fix - only the subtotal's
     * own decomposition changes. The subtotal no longer equals
     * `total + discount`: it now excludes its own embedded tax (computed
     * pre-discount, at the same rate the discounted taxable amount was
     * taxed at), so it's smaller than the raw catalog unit price.
     *
     * @return void
     */
    public function test_total_reconciles_with_subtotal_and_discount_in_inclusive_mode(): void
    {
        $item = $this->calculate_reconciliation_item(true);

        $this->assertSame(9000, $item->base_total);
        $this->assertSame(1000, $item->base_discount_amount);
        $this->assertSame(1174, $item->base_tax_amount);
        $this->assertLessThan(10000, $item->base_subtotal);
        $this->assertSame(8696, $item->base_subtotal);
    }

    protected function calculate_reconciliation_item(bool $is_tax_inclusive_price): CalculationItemDTO
    {
        $this->bind_default_region(15, 0, $is_tax_inclusive_price);

        $context = $this->make_context([$this->make_item(1, 10000)], [
            'shipping_address' => ['country' => 'BD'],
        ]);

        $discount_service = $this->createMock(DiscountService::class);
        $discount_service->method('calculate')->willReturn(
            $this->make_discount_result(0, [1 => 1000])
        );

        $result = $this->make_action(['discount_service' => $discount_service])->execute($context);

        return $result->items[1];
    }

    /**
     * should_calculate_tax = false skips tax entirely, without touching the
     * tax strategy at all.
     *
     * @return void
     */
    public function test_should_calculate_tax_false_skips_tax_entirely(): void
    {
        $this->bind_default_region(15, 5, false);

        $context = $this->make_context([$this->make_item(1, 10000)], [
            'shipping_address' => ['country' => 'BD'],
            'should_calculate_tax' => false,
        ]);

        $shipping_service = $this->make_taxable_shipping_service(2000);

        $result = $this->make_action(['shipping_service' => $shipping_service])->execute($context);

        $this->assertSame(0, $result->items[1]->base_tax_amount);
        $this->assertSame([], $result->items[1]->tax_lines);
        $this->assertSame(0, $result->base_shipping_tax);
        $this->assertSame([], $result->shipping_tax_lines);
        $this->assertSame(0, $result->base_tax_total);
    }

    /**
     * An address whose country has no configured tax region degrades to
     * zero tax rather than throwing - checkout must not break for an
     * unconfigured destination.
     *
     * @return void
     */
    public function test_unconfigured_country_produces_zero_tax_without_error(): void
    {
        $this->bind_full_tax_settings([
            ['code' => 'BD', 'is_enabled' => true, 'is_central_tax_enabled' => true, 'central_product_tax' => 15, 'central_shipping_tax' => 5, 'rules' => [], 'states' => []],
        ]);

        $context = $this->make_context([$this->make_item(1, 10000)], [
            'shipping_address' => ['country' => 'US'],
        ]);

        $result = $this->make_action()->execute($context);

        $this->assertSame(0, $result->items[1]->base_tax_amount);
        $this->assertSame(10000, $result->items[1]->base_total);
        $this->assertSame(0, $result->base_tax_total);
    }

    /**
     * No shipping address or no shipping method selected: shipping subtotal
     * is zero and the shipping service is never consulted.
     *
     * @return void
     */
    public function test_missing_shipping_address_or_method_skips_shipping_entirely(): void
    {
        $this->bind_default_region(15, 5, false);

        // No shipping_address at all: the tax strategy is resolved from
        // this same address, so item tax is unresolvable too - not just
        // shipping. This matches real checkout UX (no tax shown until a
        // destination is known), not a bug.
        $context = $this->make_context([$this->make_item(1, 10000)]);

        $shipping_service = $this->createMock(ShippingService::class);
        $shipping_service->expects($this->never())->method('calculate');
        $shipping_service->expects($this->never())->method('get_selected_shipping_method');

        $result = $this->make_action(['shipping_service' => $shipping_service])->execute($context);

        $this->assertSame(0, $result->base_shipping_subtotal);
        $this->assertSame(0, $result->base_shipping_tax);
        $this->assertSame(0, $result->base_tax_total);
        $this->assertSame(10000, $result->base_total);
    }

    /**
     * A taxable shipping method: shipping tax is computed on the shipping
     * subtotal and folded into the order totals.
     *
     * @return void
     */
    public function test_shipping_tax_applied_when_shipping_method_is_taxable(): void
    {
        $this->bind_default_region(15, 5, false);

        $context = $this->make_context([$this->make_item(1, 10000)], [
            'shipping_address' => ['country' => 'BD'],
            'shipping_method_id' => 7,
        ]);

        $shipping_service = $this->make_taxable_shipping_service(2000);

        $result = $this->make_action(['shipping_service' => $shipping_service])->execute($context);

        $this->assertSame(2000, $result->base_shipping_subtotal);
        $this->assertSame(100, $result->base_shipping_tax);
        $this->assertSame(2100, $result->base_shipping_total);
        $this->assertNull($result->shipping_tax_lines[0]->item_id);
        $this->assertSame(1600, $result->base_tax_total);
    }

    /**
     * Tax-inclusive product pricing does not make shipping tax-inclusive
     * too: shipping is never sold at a tax-inclusive price, so its tax is
     * still added on top of the shipping subtotal, even while the item's
     * tax is extracted (not added) because the store's product pricing is
     * tax-inclusive.
     *
     * @return void
     */
    public function test_shipping_tax_is_added_on_top_even_under_tax_inclusive_product_pricing(): void
    {
        $this->bind_default_region(20, 10, true);

        $context = $this->make_context([$this->make_item(1, 12000)], [
            'shipping_address' => ['country' => 'BD'],
            'shipping_method_id' => 7,
        ]);

        $shipping_service = $this->make_taxable_shipping_service(2000);

        $result = $this->make_action(['shipping_service' => $shipping_service])->execute($context);

        $this->assertSame(12000, $result->items[1]->base_total);
        $this->assertSame(2000, $result->base_shipping_subtotal);
        $this->assertSame(200, $result->base_shipping_tax);
        $this->assertSame(2200, $result->base_shipping_total);
        $this->assertSame(2200, $result->base_tax_total);
        $this->assertSame(14200, $result->base_total);
    }

    /**
     * A non-taxable shipping method produces no shipping tax at all.
     *
     * @return void
     */
    public function test_shipping_tax_not_applied_when_shipping_method_is_not_taxable(): void
    {
        $this->bind_default_region(15, 5, false);

        $context = $this->make_context([$this->make_item(1, 10000)], [
            'shipping_address' => ['country' => 'BD'],
            'shipping_method_id' => 7,
        ]);

        $shipping_service = $this->createMock(ShippingService::class);
        $shipping_service->method('calculate')->willReturn(2000);
        $shipping_service->method('get_selected_shipping_method')->willReturn(['is_taxable' => false, 'base_cost' => 2000]);

        $result = $this->make_action(['shipping_service' => $shipping_service])->execute($context);

        $this->assertSame(0, $result->base_shipping_tax);
        $this->assertSame([], $result->shipping_tax_lines);
        $this->assertSame(2000, $result->base_shipping_total);
    }

    /**
     * Totals aggregate correctly across more than one item.
     *
     * @return void
     */
    public function test_aggregates_totals_across_multiple_items(): void
    {
        $this->bind_default_region(10, 0, false);

        $context = $this->make_context([
            $this->make_item(1, 10000, 2),
            $this->make_item(2, 5000, 1),
        ], [
            'shipping_address' => ['country' => 'BD'],
        ]);

        $result = $this->make_action()->execute($context);

        $this->assertSame(25000, $result->base_subtotal);
        $this->assertSame(2500, $result->base_tax_total);
        $this->assertSame(27500, $result->base_total);
        $this->assertSame(3, $result->items_count);
    }

    /**
     * An item discount reduces the base tax is computed on, not just the
     * final total.
     *
     * @return void
     */
    public function test_item_discount_reduces_the_taxable_base(): void
    {
        $this->bind_default_region(10, 0, false);

        $context = $this->make_context([$this->make_item(1, 10000)], [
            'shipping_address' => ['country' => 'BD'],
        ]);

        $discount_service = $this->createMock(DiscountService::class);
        $discount_service->method('calculate')->willReturn($this->make_discount_result(0, [1 => 4000]));

        $result = $this->make_action(['discount_service' => $discount_service])->execute($context);
        $item = $result->items[1];

        $this->assertSame(4000, $item->base_discount_amount);
        // Tax at 10% of the discounted 6000 base, not the raw 10000 subtotal.
        $this->assertSame(600, $item->base_tax_amount);
        $this->assertSame(6600, $item->base_total);
    }

    /**
     * A discount larger than the item's own subtotal is capped there - the
     * item's taxable base (and its tax) floors at zero, never negative.
     *
     * @return void
     */
    public function test_item_discount_is_capped_at_the_item_subtotal(): void
    {
        $this->bind_default_region(10, 0, false);

        $context = $this->make_context([$this->make_item(1, 10000)], [
            'shipping_address' => ['country' => 'BD'],
        ]);

        $discount_service = $this->createMock(DiscountService::class);
        $discount_service->method('calculate')->willReturn($this->make_discount_result(0, [1 => 50000]));

        $result = $this->make_action(['discount_service' => $discount_service])->execute($context);
        $item = $result->items[1];

        $this->assertSame(10000, $item->base_discount_amount);
        $this->assertSame(0, $item->base_tax_amount);
        $this->assertSame(0, $item->base_total);
    }

    /**
     * A shipping discount reduces the taxable base shipping tax is computed
     * on - a free-shipping coupon zeroes the shipping tax too.
     *
     * @return void
     */
    public function test_shipping_discount_reduces_the_shipping_taxable_base(): void
    {
        $this->bind_default_region(0, 10, false);

        $context = $this->make_context([$this->make_item(1, 10000)], [
            'shipping_address' => ['country' => 'BD'],
            'shipping_method_id' => 7,
        ]);

        $shipping_service = $this->make_taxable_shipping_service(2000);

        $discount_service = $this->createMock(DiscountService::class);
        $discount_service->method('calculate')->willReturn($this->make_discount_result(2000, []));

        $result = $this->make_action([
            'shipping_service' => $shipping_service,
            'discount_service' => $discount_service,
        ])->execute($context);

        $this->assertSame(2000, $result->base_shipping_discount);
        $this->assertSame(0, $result->base_shipping_tax);
        $this->assertSame(0, $result->base_shipping_total);
    }

    /**
     * End-to-end smoke test with a real DiscountService and a real (but
     * unsaved) FREE_SHIPPING coupon: the discount computed for real flows
     * into the shipping tax base, not just a mocked number.
     *
     * @return void
     */
    public function test_real_free_shipping_coupon_flows_into_shipping_tax(): void
    {
        $this->bind_default_region(0, 10, false);

        $context = $this->make_context([$this->make_item(1, 10000)], [
            'shipping_address' => ['country' => 'BD'],
            'shipping_method_id' => 7,
            'coupon_codes' => ['FREESHIP'],
        ]);

        $shipping_service = $this->make_taxable_shipping_service(2000);

        $coupon = new Coupon();
        $coupon->code = 'FREESHIP';
        $coupon->is_active = true;
        $coupon->discount_type = DiscountType::FREE_SHIPPING;

        $coupon_service = $this->createMock(CouponService::class);
        $coupon_service->method('find_by_codes')->willReturn(collection([$coupon]));
        $coupon_service->method('get_attachable_automatic_coupons')->willReturn(collection());

        $action = $this->make_action([
            'shipping_service' => $shipping_service,
            'discount_service' => new DiscountService($this->createMock(OrderService::class)),
            'coupon_service' => $coupon_service,
        ]);

        $result = $action->execute($context);

        $this->assertSame(2000, $result->base_shipping_discount);
        $this->assertSame(0, $result->base_shipping_tax);
        $this->assertSame(0, $result->base_shipping_total);
        $this->assertCount(1, $result->coupon_results);
    }

    /**
     * A discount larger than the whole cart's total floors the grand total
     * at zero rather than going negative.
     *
     * @return void
     */
    public function test_grand_total_floors_at_zero(): void
    {
        $this->bind_default_region(0, 0, false);

        $context = $this->make_context([$this->make_item(1, 10000)], [
            'shipping_address' => ['country' => 'BD'],
        ]);

        $discount_service = $this->createMock(DiscountService::class);
        $discount_service->method('calculate')->willReturn($this->make_discount_result(0, [1 => 10000]));

        $result = $this->make_action(['discount_service' => $discount_service])->execute($context);

        $this->assertSame(0, $result->base_total);
    }

    /**
     * EU shipping tax splits proportionally across items with mixed VAT
     * rates, end to end through the real action - not just at the strategy
     * level.
     *
     * @return void
     */
    public function test_eu_shipping_tax_splits_proportionally_end_to_end(): void
    {
        $this->bind_full_tax_settings([
            [
                'code' => 'EU',
                'is_enabled' => true,
                'type' => 'oss',
                'rules' => [$this->set_product_tax_rate_rule('digital', 5)],
                'countries' => [['code' => 'AT', 'name' => 'Austria', 'rate' => 20]],
            ],
        ]);

        $context = $this->make_context([
            $this->make_item(1, 10000, 1, ['tax_profile_id' => 'digital']),
            $this->make_item(2, 10000, 1, ['tax_profile_id' => 'physical']),
        ], [
            'shipping_address' => ['country' => 'AT'],
            'shipping_method_id' => 7,
        ]);

        $shipping_service = $this->make_taxable_shipping_service(10000);

        $result = $this->make_action(['shipping_service' => $shipping_service])->execute($context);

        $this->assertSame(500, $result->items[1]->base_tax_amount);
        $this->assertSame(2000, $result->items[2]->base_tax_amount);

        $this->assertCount(2, $result->shipping_tax_lines);
        $this->assertSame(1, $result->shipping_tax_lines[0]->item_id);
        $this->assertSame(250, $result->shipping_tax_lines[0]->base_amount);
        $this->assertSame(2, $result->shipping_tax_lines[1]->item_id);
        $this->assertSame(1000, $result->shipping_tax_lines[1]->base_amount);

        $this->assertSame(1250, $result->base_shipping_tax);
        $this->assertSame(3750, $result->base_tax_total);
        // items: (10000+500) + (10000+2000) = 22500; shipping: 10000+1250 = 11250
        $this->assertSame(33750, $result->base_total);
    }

    // A variant can opt out of item tax

    /**
     * An item whose variant does not charge tax gets no tax lines and zero tax.
     *
     * @return void
     */
    public function test_an_item_with_charge_taxes_off_gets_no_tax(): void
    {
        $this->bind_default_region(15, 0, false);

        $context = $this->make_context([$this->make_item(1, 10000, 1, ['charge_taxes' => false])], [
            'shipping_address' => ['country' => 'BD'],
        ]);

        $result = $this->make_action()->execute($context);

        $this->assertSame([], $result->items[1]->tax_lines);
        $this->assertSame(0, $result->items[1]->base_tax_amount);
        $this->assertSame(10000, $result->items[1]->base_total);
        $this->assertSame(0, $result->base_tax_total);
    }

    /**
     * An item whose variant charges tax is taxed as before.
     *
     * @return void
     */
    public function test_an_item_with_charge_taxes_on_is_taxed(): void
    {
        $this->bind_default_region(15, 0, false);

        $context = $this->make_context([$this->make_item(1, 10000, 1, ['charge_taxes' => true])], [
            'shipping_address' => ['country' => 'BD'],
        ]);

        $result = $this->make_action()->execute($context);

        $this->assertSame(1500, $result->items[1]->base_tax_amount);
        $this->assertSame(11500, $result->items[1]->base_total);
    }

    /**
     * In a cart with a taxed and an untaxed item, only the first is taxed.
     *
     * @return void
     */
    public function test_only_the_taxed_item_of_a_mixed_cart_carries_tax(): void
    {
        $this->bind_default_region(15, 0, false);

        $context = $this->make_context([
            $this->make_item(1, 10000),
            $this->make_item(2, 10000, 1, ['charge_taxes' => false]),
        ], [
            'shipping_address' => ['country' => 'BD'],
        ]);

        $result = $this->make_action()->execute($context);

        $this->assertSame(1500, $result->items[1]->base_tax_amount);
        $this->assertSame(0, $result->items[2]->base_tax_amount);
        $this->assertSame(1500, $result->base_tax_total);
        $this->assertSame(21500, $result->base_total);
    }

    /**
     * When the store does not calculate tax, no item is taxed, so charge taxes cannot turn tax on.
     *
     * @return void
     */
    public function test_charge_taxes_does_not_turn_tax_on_when_the_store_does_not_calculate_tax(): void
    {
        $this->bind_default_region(15, 0, false);

        $context = $this->make_context([
            $this->make_item(1, 10000, 1, ['charge_taxes' => true]),
            $this->make_item(2, 10000, 1, ['charge_taxes' => false]),
        ], [
            'shipping_address' => ['country' => 'BD'],
            'should_calculate_tax' => false,
        ]);

        $result = $this->make_action()->execute($context);

        $this->assertSame(0, $result->items[1]->base_tax_amount);
        $this->assertSame(0, $result->items[2]->base_tax_amount);
        $this->assertSame(0, $result->base_tax_total);
    }

    /**
     * Under tax-inclusive pricing an untaxed item keeps its catalog price: no tax is extracted from it.
     *
     * @return void
     */
    public function test_an_untaxed_item_keeps_its_catalog_price_under_inclusive_pricing(): void
    {
        $this->bind_default_region(20, 0, true);

        $context = $this->make_context([$this->make_item(1, 11000, 1, ['charge_taxes' => false])], [
            'shipping_address' => ['country' => 'BD'],
        ]);

        $result = $this->make_action()->execute($context);
        $item = $result->items[1];

        $this->assertSame(11000, $item->base_subtotal);
        $this->assertSame(0, $item->base_tax_amount);
        $this->assertSame(11000, $item->base_total);
        $this->assertSame(11000, $item->base_unit_price);
        $this->assertSame(11000, $item->base_regular_unit_price);
        $this->assertSame(11000, $item->base_product_total);
        $this->assertSame(11000, $item->base_catalog_regular_price);
        $this->assertSame(0, $item->base_regular_tax_amount);
        $this->assertSame(11000, $result->base_total);
    }

    /**
     * A taxed and an untaxed item under tax-inclusive pricing: tax is extracted from the first only.
     *
     * @return void
     */
    public function test_inclusive_pricing_extracts_tax_from_the_taxed_item_only(): void
    {
        $this->bind_default_region(20, 0, true);

        $context = $this->make_context([
            $this->make_item(1, 12000),
            $this->make_item(2, 12000, 1, ['charge_taxes' => false]),
        ], [
            'shipping_address' => ['country' => 'BD'],
        ]);

        $result = $this->make_action()->execute($context);

        $this->assertSame(10000, $result->items[1]->base_subtotal);
        $this->assertSame(2000, $result->items[1]->base_tax_amount);
        $this->assertSame(12000, $result->items[2]->base_subtotal);
        $this->assertSame(0, $result->items[2]->base_tax_amount);
        $this->assertSame(24000, $result->base_total);
        $this->assertSame(2000, $result->base_tax_total);
    }

    /**
     * With the Default strategy shipping tax has its own rate, so an untaxed item does not change it.
     *
     * @return void
     */
    public function test_default_strategy_shipping_tax_does_not_depend_on_charge_taxes(): void
    {
        $this->bind_default_region(15, 5, false);

        $context = $this->make_context([$this->make_item(1, 10000, 1, ['charge_taxes' => false])], [
            'shipping_address' => ['country' => 'BD'],
            'shipping_method_id' => 7,
        ]);

        $result = $this->make_action(['shipping_service' => $this->make_taxable_shipping_service(2000)])->execute($context);

        $this->assertSame(0, $result->items[1]->base_tax_amount);
        $this->assertSame(100, $result->base_shipping_tax);
        $this->assertSame(100, $result->base_tax_total);
    }

    /**
     * With the EU strategy shipping tax is shared across the taxed items only.
     *
     * @return void
     */
    public function test_eu_shipping_tax_is_shared_across_the_taxed_items_only(): void
    {
        $this->bind_eu_oss_region();

        $context = $this->make_context([
            $this->make_item(1, 10000, 1, ['tax_profile_id' => 'digital']),
            $this->make_item(2, 10000, 1, ['tax_profile_id' => 'physical', 'charge_taxes' => false]),
        ], [
            'shipping_address' => ['country' => 'AT'],
            'shipping_method_id' => 7,
        ]);

        $result = $this->make_action(['shipping_service' => $this->make_taxable_shipping_service(10000)])->execute($context);

        $this->assertSame(500, $result->items[1]->base_tax_amount);
        $this->assertSame(0, $result->items[2]->base_tax_amount);
        $this->assertCount(1, $result->shipping_tax_lines);
        $this->assertSame(1, $result->shipping_tax_lines[0]->item_id);
        $this->assertSame(500, $result->shipping_tax_lines[0]->base_amount);
        $this->assertSame(500, $result->base_shipping_tax);
    }

    /**
     * With the EU strategy and only untaxed items, shipping uses the plain member country rate, as for a shipping-only quote.
     *
     * @return void
     */
    public function test_eu_shipping_uses_the_plain_rate_when_every_item_is_untaxed(): void
    {
        $this->bind_eu_oss_region();

        $context = $this->make_context([
            $this->make_item(1, 10000, 1, ['tax_profile_id' => 'digital', 'charge_taxes' => false]),
        ], [
            'shipping_address' => ['country' => 'AT'],
            'shipping_method_id' => 7,
        ]);

        $result = $this->make_action(['shipping_service' => $this->make_taxable_shipping_service(10000)])->execute($context);

        $this->assertSame(0, $result->items[1]->base_tax_amount);
        $this->assertCount(1, $result->shipping_tax_lines);
        $this->assertNull($result->shipping_tax_lines[0]->item_id);
        $this->assertSame(2000, $result->base_shipping_tax);
    }

    /**
     * A line already on an order keeps the tax stored for it.
     *
     * @return void
     */
    public function test_a_stored_taxed_line_keeps_its_stored_tax(): void
    {
        $this->bind_default_region(20, 0, false);

        $context = $this->make_context([$this->make_item(1, 10000)], ['shipping_address' => ['country' => 'BD']]);
        $context->stored = $this->make_stored_terms(['item_tax_rates' => [1 => [$this->make_tax_rate('Tax', 10.0)]]]);

        $result = $this->make_action()->execute($context);

        $this->assertSame(1000, $result->items[1]->base_tax_amount);
    }

    /**
     * A line that was untaxed when the order was placed stays untaxed, although the store taxes at a rate now.
     *
     * @return void
     */
    public function test_a_stored_untaxed_line_stays_untaxed(): void
    {
        $this->bind_default_region(20, 0, false);

        $context = $this->make_context([$this->make_item(1, 10000)], ['shipping_address' => ['country' => 'BD']]);
        $context->stored = $this->make_stored_terms(['item_tax_rates' => [1 => []]]);

        $result = $this->make_action()->execute($context);

        $this->assertSame(0, $result->items[1]->base_tax_amount);
        $this->assertSame(10000, $result->items[1]->base_total);
    }

    /**
     * A new line with charge taxes off has no tax, and the stored line next to it is unchanged.
     *
     * @return void
     */
    public function test_a_new_untaxed_line_does_not_change_a_stored_taxed_line(): void
    {
        $this->bind_default_region(20, 0, false);

        $context = $this->make_context([
            $this->make_item(1, 10000),
            $this->make_item(2, 10000, 1, ['charge_taxes' => false]),
        ], ['shipping_address' => ['country' => 'BD']]);
        $context->stored = $this->make_stored_terms(['item_tax_rates' => [1 => [$this->make_tax_rate('Tax', 10.0)]]]);

        $result = $this->make_action()->execute($context);

        $this->assertSame(1000, $result->items[1]->base_tax_amount);
        $this->assertSame(0, $result->items[2]->base_tax_amount);
        $this->assertSame(1000, $result->base_tax_total);
    }

    /**
     * By default tax is calculated from the shipping address.
     *
     * @return void
     */
    public function test_tax_destination_defaults_to_the_shipping_address(): void
    {
        $this->bind_destination_regions();

        $result = $this->make_action()->execute($this->make_context([$this->make_item(1, 10000)], [
            'shipping_address' => ['country' => 'BD'],
            'billing_address' => ['country' => 'AU'],
        ]));

        $this->assertSame(OrderTaxDestination::SHIPPING, $result->tax_destination);
        $this->assertSame(1500, $result->base_tax_total);
    }

    /**
     * The tax destination setting picks the billing address.
     *
     * @return void
     */
    public function test_tax_destination_setting_picks_the_billing_address(): void
    {
        $this->bind_destination_regions(['tax_destination' => 'billing']);

        $result = $this->make_action()->execute($this->make_context([$this->make_item(1, 10000)], [
            'shipping_address' => ['country' => 'BD'],
            'billing_address' => ['country' => 'AU'],
        ]));

        $this->assertSame(OrderTaxDestination::BILLING, $result->tax_destination);
        $this->assertSame(1000, $result->base_tax_total);
    }

    /**
     * The tax destination setting picks the store address.
     *
     * @return void
     */
    public function test_tax_destination_setting_picks_the_store_address(): void
    {
        $this->bind_destination_regions(['tax_destination' => 'store']);

        $result = $this->make_action()->execute($this->make_context([$this->make_item(1, 10000)], [
            'shipping_address' => ['country' => 'BD'],
        ]));

        $this->assertSame(OrderTaxDestination::STORE, $result->tax_destination);
        $this->assertSame(1000, $result->base_tax_total);
    }

    /**
     * Without a shipping country the store address is used.
     *
     * @return void
     */
    public function test_missing_shipping_country_falls_back_to_the_store_address(): void
    {
        $this->bind_destination_regions();

        $result = $this->make_action()->execute($this->make_context([$this->make_item(1, 10000)]));

        $this->assertSame(OrderTaxDestination::STORE, $result->tax_destination);
        $this->assertSame(1000, $result->base_tax_total);
    }

    /**
     * An unknown tax destination setting is treated as shipping.
     *
     * @return void
     */
    public function test_unknown_tax_destination_setting_is_treated_as_shipping(): void
    {
        $this->bind_destination_regions(['tax_destination' => 'nowhere']);

        $result = $this->make_action()->execute($this->make_context([$this->make_item(1, 10000)], [
            'shipping_address' => ['country' => 'BD'],
        ]));

        $this->assertSame(OrderTaxDestination::SHIPPING, $result->tax_destination);
    }

    /**
     * With no country in the chosen or the store address, no tax is calculated and no destination is reported.
     *
     * @return void
     */
    public function test_no_usable_country_reports_no_destination(): void
    {
        $this->bind_destination_regions([], []);

        $result = $this->make_action()->execute($this->make_context([$this->make_item(1, 10000)]));

        $this->assertNull($result->tax_destination);
        $this->assertSame(0, $result->base_tax_total);
    }

    /**
     * Bind a BD region at 15% and an AU region at 10%, with the store in AU unless told otherwise.
     *
     * @param array<string, mixed> $tax_settings     Further tax group keys, e.g. `tax_destination`.
     * @param array<string, mixed> $store_address    The store address.
     * @return void
     */
    protected function bind_destination_regions(array $tax_settings = [], array $store_address = ['country' => 'AU']): void
    {
        $region = fn(string $code, int $rate) => [
            'code' => $code,
            'is_enabled' => true,
            'is_central_tax_enabled' => true,
            'central_product_tax' => $rate,
            'central_shipping_tax' => 0,
            'rules' => [],
            'states' => [],
        ];

        $this->bind_full_tax_settings([$region('BD', 15), $region('AU', 10)], false, 'USD', $tax_settings, ['store_address' => $store_address]);
    }

    /**
     * Bind a "BD" central tax region with the given rates, wired through
     * `bind_full_tax_settings()`.
     *
     * @param int|float $product_tax_rate
     * @param int|float $shipping_tax_rate
     * @param bool $is_tax_inclusive_price
     * @return void
     */
    protected function bind_default_region($product_tax_rate, $shipping_tax_rate, bool $is_tax_inclusive_price): void
    {
        $this->bind_full_tax_settings([
            [
                'code' => 'BD',
                'is_enabled' => true,
                'is_central_tax_enabled' => true,
                'central_product_tax' => $product_tax_rate,
                'central_shipping_tax' => $shipping_tax_rate,
                'rules' => [],
                'states' => [],
            ],
        ], $is_tax_inclusive_price);
    }

    /**
     * Bind an EU one-stop-shop region with Austria at 20% and a 5% rule for the "digital" tax profile.
     *
     * @return void
     */
    protected function bind_eu_oss_region(): void
    {
        $this->bind_full_tax_settings([
            [
                'code' => 'EU',
                'is_enabled' => true,
                'type' => 'oss',
                'rules' => [$this->set_product_tax_rate_rule('digital', 5)],
                'countries' => [['code' => 'AT', 'name' => 'Austria', 'rate' => 20]],
            ],
        ]);
    }

    // An edited order keeps the terms it was placed with

    /**
     * The tax rate stored on the order is charged, not today's rate.
     *
     * @return void
     */
    public function test_a_stored_tax_rate_is_charged_instead_of_the_current_rate(): void
    {
        $this->bind_default_region(20, 0, false);

        $context = $this->make_context([$this->make_item(1, 10000)], ['shipping_address' => ['country' => 'BD']]);
        $context->stored = $this->make_stored_terms(['item_tax_rates' => [1 => [$this->make_tax_rate('Tax', 10.0)]]]);

        $result = $this->make_action()->execute($context);

        $this->assertSame(1000, $result->items[1]->base_tax_amount);
        $this->assertSame(10.0, $result->items[1]->tax_lines[0]->rate);
        $this->assertSame(11000, $result->base_total);
    }

    /**
     * The order's tax mode is kept even when the store prices differently now.
     *
     * @return void
     */
    public function test_the_stored_tax_mode_wins_over_the_current_store_setting(): void
    {
        $this->bind_default_region(20, 0, true);

        $context = $this->make_context([$this->make_item(1, 10000)], ['shipping_address' => ['country' => 'BD']]);
        $context->stored = $this->make_stored_terms(['is_tax_inclusive' => false, 'item_tax_rates' => [1 => [$this->make_tax_rate('Tax', 10.0)]]]);

        $result = $this->make_action()->execute($context);

        $this->assertSame(1000, $result->items[1]->base_tax_amount);
        $this->assertSame(11000, $result->items[1]->base_total);
        $this->assertSame(10000, $result->items[1]->base_subtotal);
    }

    /**
     * An order that was placed with tax keeps its tax when the store stops charging tax.
     *
     * @return void
     */
    public function test_stored_tax_is_kept_when_the_store_no_longer_charges_tax(): void
    {
        $this->bind_full_tax_settings([], false);

        $context = $this->make_context([$this->make_item(1, 10000)], ['shipping_address' => ['country' => 'BD']]);
        $context->stored = $this->make_stored_terms(['item_tax_rates' => [1 => [$this->make_tax_rate('Tax', 10.0)]], 'tax_destination' => OrderTaxDestination::SHIPPING]);

        $result = $this->make_action()->execute($context);

        $this->assertSame(1000, $result->base_tax_total);
    }

    /**
     * The tax destination stored on the order wins over the current setting when tax is calculated again.
     *
     * @return void
     */
    public function test_the_stored_tax_destination_wins_over_the_current_setting(): void
    {
        $this->bind_destination_regions(['tax_destination' => 'billing']);

        $context = $this->make_context([$this->make_item(1, 10000)], [
            'shipping_address' => ['country' => 'BD'],
            'billing_address' => ['country' => 'AU'],
        ]);
        $context->stored = $this->make_stored_terms(['tax_destination' => OrderTaxDestination::SHIPPING]);

        $result = $this->make_action()->execute($context);

        $this->assertSame(OrderTaxDestination::SHIPPING, $result->tax_destination);
        $this->assertSame(1500, $result->base_tax_total);
    }

    /**
     * An edited order with no stored destination uses the current setting.
     *
     * @return void
     */
    public function test_the_current_setting_is_used_when_the_order_stored_no_tax_destination(): void
    {
        $this->bind_destination_regions(['tax_destination' => 'billing']);

        $context = $this->make_context([$this->make_item(1, 10000)], [
            'shipping_address' => ['country' => 'BD'],
            'billing_address' => ['country' => 'AU'],
        ]);
        $context->stored = $this->make_stored_terms(['tax_destination' => null]);

        $result = $this->make_action()->execute($context);

        $this->assertSame(OrderTaxDestination::BILLING, $result->tax_destination);
        $this->assertSame(1000, $result->base_tax_total);
    }

    /**
     * A line added in the edit has no stored rate, so the current rate applies to it.
     *
     * @return void
     */
    public function test_a_new_line_is_taxed_at_the_current_rate_next_to_a_stored_line(): void
    {
        $this->bind_default_region(20, 0, false);

        $context = $this->make_context([$this->make_item(1, 10000), $this->make_item(2, 10000)], ['shipping_address' => ['country' => 'BD']]);
        $context->stored = $this->make_stored_terms(['item_tax_rates' => [1 => [$this->make_tax_rate('Tax', 10.0)]]]);

        $result = $this->make_action()->execute($context);

        $this->assertSame(1000, $result->items[1]->base_tax_amount);
        $this->assertSame(2000, $result->items[2]->base_tax_amount);
    }

    /**
     * The shipping of an edited order is always quoted again.
     *
     * @return void
     */
    public function test_the_shipping_of_an_edited_order_is_quoted_again(): void
    {
        $this->bind_default_region(0, 0, false);
        $shipping_service = $this->createMock(ShippingService::class);
        $shipping_service->expects($this->once())->method('calculate')->willReturn(1800);
        $shipping_service->method('get_selected_shipping_method')->willReturn(['is_taxable' => false]);

        $context = $this->make_context([$this->make_item(1, 10000)], ['shipping_address' => ['country' => 'BD'], 'shipping_method_id' => 'method-0001']);
        $context->stored = $this->make_stored_terms();

        $result = $this->make_action(['shipping_service' => $shipping_service])->execute($context);

        $this->assertSame(1800, $result->base_shipping_subtotal);
    }

    /**
     * A coupon stored on the order is not looked up again, and is not asked of the coupon service.
     *
     * @return void
     */
    public function test_a_stored_coupon_is_not_looked_up_again(): void
    {
        $this->bind_default_region(0, 0, false);
        $coupon_service = $this->createMock(CouponService::class);
        $coupon_service->expects($this->once())->method('find_by_codes')->with(['NEWONE'])->willReturn(collection());
        $coupon_service->method('get_attachable_automatic_coupons')->willReturn(collection());

        $context = $this->make_context([$this->make_item(1, 10000)], ['coupon_codes' => ['STORED', 'NEWONE']]);
        $context->stored = $this->make_stored_terms(['coupons' => ['STORED' => new OrderCoupon()]]);

        $this->make_action(['coupon_service' => $coupon_service])->execute($context);
    }

    /**
     * A stored coupon sent in another letter case is not asked of the coupon service as a new coupon.
     *
     * @return void
     */
    public function test_a_stored_coupon_sent_in_another_letter_case_is_not_looked_up_again(): void
    {
        $this->bind_default_region(0, 0, false);
        $coupon_service = $this->createMock(CouponService::class);
        $coupon_service->expects($this->once())->method('find_by_codes')->with(['NEWONE'])->willReturn(collection());
        $coupon_service->method('get_attachable_automatic_coupons')->willReturn(collection());

        $context = $this->make_context([$this->make_item(1, 10000)], ['coupon_codes' => ['stored', 'NEWONE']]);
        $context->stored = $this->make_stored_terms(['coupons' => ['STORED' => new OrderCoupon()]]);

        $this->make_action(['coupon_service' => $coupon_service])->execute($context);
    }

    /**
     * A new order without a cart applies its automatic coupons first: they are validated without the
     * typed codes, come before them, and are never saved to a cart.
     *
     * @return void
     */
    public function test_a_new_order_gets_automatic_coupons_in_memory_except_the_excluded_ones(): void
    {
        $this->bind_default_region(0, 0, false);

        $automatic = new Coupon();
        $automatic->code = 'AUTO';

        $coupon_service = $this->createMock(CouponService::class);
        $coupon_service->method('find_by_codes')->willReturn(collection());
        $coupon_service->expects($this->once())->method('get_attachable_automatic_coupons')->with(['TYPED', 'REMOVED'])->willReturn(collection([$automatic]));

        $cart_service = $this->createMock(CartService::class);
        $cart_service->expects($this->never())->method('add_coupon');

        $discount_service = $this->default_discount_service();
        $discount_service->expects($this->once())->method('validate_coupon')->with($automatic, $this->anything(), []);

        $context = $this->make_context([$this->make_item(1, 10000)], ['coupon_codes' => ['TYPED'], 'excluded_coupon_codes' => ['REMOVED']]);

        $this->make_action(['coupon_service' => $coupon_service, 'cart_service' => $cart_service, 'discount_service' => $discount_service])->execute($context);

        $this->assertSame(['AUTO', 'TYPED'], $context->coupon_codes);
    }

    /**
     * An order that is being edited keeps its stored coupons: no automatic coupon is looked up.
     *
     * @return void
     */
    public function test_an_order_edit_does_not_look_up_automatic_coupons(): void
    {
        $this->bind_default_region(0, 0, false);

        $coupon_service = $this->createMock(CouponService::class);
        $coupon_service->method('find_by_codes')->willReturn(collection());
        $coupon_service->expects($this->never())->method('get_attachable_automatic_coupons');

        $context = $this->make_context([$this->make_item(1, 10000)], ['order_id' => 5]);

        $this->make_action(['coupon_service' => $coupon_service])->execute($context);

        $this->assertSame([], $context->coupon_codes);
    }

    /**
     * @param array<string, mixed> $overrides Terms to set on top of an order placed with tax-exclusive prices and no stored tax or shipping.
     * @return StoredOrderTermsDTO
     */
    protected function make_stored_terms(array $overrides = []): StoredOrderTermsDTO
    {
        $terms = new StoredOrderTermsDTO();
        $terms->is_tax_inclusive = false;
        $terms->tax_destination = OrderTaxDestination::SHIPPING;

        foreach ($overrides as $key => $value) {
            $terms->$key = $value;
        }

        return $terms;
    }

    /**
     * @param array<int, CalculationItemDTO> $items
     * @param array $overrides
     * @return CalculationContextDTO
     */
    protected function make_context(array $items, array $overrides = []): CalculationContextDTO
    {
        $context = new CalculationContextDTO();
        $context->items = $items;
        $context->cart_id = $overrides['cart_id'] ?? null;
        $context->shipping_address = $overrides['shipping_address'] ?? [];
        $context->billing_address = $overrides['billing_address'] ?? [];
        $context->customer_id = $overrides['customer_id'] ?? null;
        $context->coupon_codes = $overrides['coupon_codes'] ?? [];
        $context->excluded_coupon_codes = $overrides['excluded_coupon_codes'] ?? [];
        $context->order_id = $overrides['order_id'] ?? null;
        $context->shipping_method_id = $overrides['shipping_method_id'] ?? null;
        $context->should_calculate_tax = $overrides['should_calculate_tax'] ?? true;

        return $context;
    }

    protected function make_item(int $variant_id, int $base_unit_price, int $quantity = 1, array $overrides = []): CalculationItemDTO
    {
        $item = new CalculationItemDTO();
        $item->line_key = $overrides['id'] ?? $variant_id;
        $item->variant_id = $variant_id;
        $item->product_id = $overrides['product_id'] ?? $variant_id;
        $item->quantity = $quantity;
        $item->base_unit_price = $base_unit_price;
        $item->base_product_total = $overrides['base_product_total'] ?? $base_unit_price;
        $item->tax_profile_id = $overrides['tax_profile_id'] ?? null;
        $item->charge_taxes = $overrides['charge_taxes'] ?? true;
        $item->product_categories = $overrides['product_categories'] ?? [];

        return $item;
    }

    protected function make_discount_result(int $shipping_discount, array $item_discounts): DiscountCalculationResultDTO
    {
        $result = new DiscountCalculationResultDTO();
        $result->shipping_discount = $shipping_discount;
        $result->item_discounts = $item_discounts;

        return $result;
    }

    /**
     * @return DiscountService&\PHPUnit\Framework\MockObject\MockObject
     */
    protected function make_discount_service(DiscountCalculationResultDTO $discount_result)
    {
        $discount_service = $this->createMock(DiscountService::class);
        $discount_service->method('calculate')->willReturn($discount_result);

        return $discount_service;
    }

    /**
     * @return ShippingService&\PHPUnit\Framework\MockObject\MockObject
     */
    protected function make_taxable_shipping_service(int $base_cost)
    {
        $shipping_service = $this->createMock(ShippingService::class);
        $shipping_service->method('calculate')->willReturn($base_cost);
        $shipping_service->method('get_selected_shipping_method')->willReturn(['is_taxable' => true, 'base_cost' => $base_cost]);

        return $shipping_service;
    }

    /**
     * @param array{shipping_service?: object, discount_service?: object, coupon_service?: object, cart_service?: object} $overrides
     * @return RecalculateCartAction
     */
    protected function make_action(array $overrides = []): RecalculateCartAction
    {
        $shipping_service = $overrides['shipping_service'] ?? $this->default_shipping_service();
        $discount_service = $overrides['discount_service'] ?? $this->default_discount_service();
        $coupon_service = $overrides['coupon_service'] ?? $this->default_coupon_service();
        $cart_service = $overrides['cart_service'] ?? $this->createMock(CartService::class);

        return new RecalculateCartAction($shipping_service, $discount_service, $coupon_service, $cart_service);
    }

    protected function default_shipping_service()
    {
        $shipping_service = $this->createMock(ShippingService::class);
        $shipping_service->method('calculate')->willReturn(0);
        $shipping_service->method('get_selected_shipping_method')->willReturn(['is_taxable' => false, 'base_cost' => 0]);

        return $shipping_service;
    }

    protected function default_discount_service()
    {
        $discount_service = $this->createMock(DiscountService::class);
        $discount_service->method('calculate')->willReturn(new DiscountCalculationResultDTO());

        return $discount_service;
    }

    protected function default_coupon_service()
    {
        $coupon_service = $this->createMock(CouponService::class);
        $coupon_service->method('find_by_codes')->willReturn(collection());
        $coupon_service->method('get_attachable_automatic_coupons')->willReturn(collection());

        return $coupon_service;
    }
}
