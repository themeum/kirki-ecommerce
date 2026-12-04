<?php

namespace Kirki\Ecommerce\Tests\Integration;

use Kirki\Ecommerce\App\Constants\Coupon\CouponMethod;
use Kirki\Ecommerce\App\Constants\Coupon\DiscountTarget;
use Kirki\Ecommerce\App\Constants\Coupon\DiscountType;
use Kirki\Ecommerce\App\Mails\Admins\AdminNewOrderMail;
use Kirki\Ecommerce\App\Mails\Customers\CustomerNewOrderMail;
use Kirki\Ecommerce\App\Models\Order;
use Kirki\Ecommerce\App\Models\OrderCoupon;
use Kirki\Ecommerce\App\Models\OrderItem;
use Kirki\Ecommerce\App\Models\OrderItemCoupon;
use Kirki\Ecommerce\App\Resources\Order\OrderResource;
use Kirki\Ecommerce\Tests\Support\RestTestCase;
use Kirki\Ecommerce\Tests\Support\SeedsTestCurrency;

use function Kirki\Ecommerce\Framework\collection;

/**
 * Order emails show one Discount row per order-targeted coupon, from the invoiced amounts.
 *
 * The order is built in memory. Its invoiced amounts differ from its base amounts, as they do
 * for an order placed in another currency, so a row that reads a base amount is detected.
 */
class OrderDiscountRowsTest extends RestTestCase
{
    use SeedsTestCurrency;

    /**
     * Prepare the base currency.
     *
     * @return void
     * @since 1.0.3
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->seed_base_currency();
    }

    /**
     * The order-targeted coupons that are not free shipping add up to the order discount.
     *
     * @return void
     * @since 1.0.3
     */
    public function test_order_targeted_coupons_add_up_to_the_order_discount(): void
    {
        $payload = OrderResource::make($this->build_order());

        $discount_coupons = array_filter($payload['order_targeted_coupons'], function ($coupon) {
            return $coupon['discount_type'] !== DiscountType::FREE_SHIPPING;
        });

        $invoiced_sum = array_sum(array_map(function ($coupon) {
            return $coupon['invoiced_discount_amount_money_object']->raw;
        }, $discount_coupons));

        $this->assertCount(2, $discount_coupons);
        $this->assertEqualsWithDelta($payload['totals']['invoiced_order_discount_money_object']->raw, $invoiced_sum, 0.001);
    }

    /**
     * The customer and admin order emails show one invoiced Discount row per order coupon, and none for free shipping.
     *
     * @return void
     * @since 1.0.3
     */
    public function test_order_emails_show_one_invoiced_discount_row_per_order_coupon(): void
    {
        $order = $this->build_order();

        foreach ([CustomerNewOrderMail::make($order), AdminNewOrderMail::make($order)] as $mail) {
            $summary = (string) $mail->with()['order_summary'];

            $this->assertStringContainsString('Discount (Save ten)', $summary);
            $this->assertStringContainsString('-$4.20', $summary);
            $this->assertStringContainsString('Discount (Auto five)', $summary);
            $this->assertStringContainsString('-$1.80', $summary);
            $this->assertStringNotContainsString('$1.40', $summary);
            $this->assertStringNotContainsString('$0.60', $summary);
            $this->assertStringNotContainsString('Discount (Free ship)', $summary);
        }
    }

    /**
     * Build an unsaved order with two items, a code coupon and an automatic coupon on the order, and a free-shipping coupon.
     *
     * @return Order
     * @since 1.0.3
     */
    protected function build_order(): Order
    {
        $order = new Order([
            'id' => 9001,
            'uuid' => 'order-discount-rows',
            'order_number' => 'ORD-ROWS',
            'currency_code' => 'USD',
            'base_currency_code' => 'USD',
            'exchange_rate' => 3,
            'invoiced_shipping_total' => 700,
            'base_shipping_total' => 350,
            'invoiced_shipping_tax_amount' => 0,
            'base_shipping_tax_amount' => 0,
            'invoiced_tax_total' => 0,
            'base_tax_total' => 0,
            'invoiced_total' => 3400,
            'base_total' => 1000,
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]);

        $items = collection([1, 2])->map(function ($item_id) {
            $item = new OrderItem([
                'id' => $item_id,
                'product_name' => 'Item ' . $item_id,
                'quantity' => 1,
                'invoiced_subtotal' => 2000,
                'base_subtotal' => 1000,
                'invoiced_catalog_product_coupon_discounted_subtotal' => 2000,
                'base_catalog_product_coupon_discounted_subtotal' => 1000,
                'invoiced_tax_total' => 0,
                'base_tax_total' => 0,
            ]);
            $item->set_relation('taxes', collection());

            return $item;
        });

        $order->set_relation('items', $items);
        $order->set_relation('order_coupons', collection([
            $this->build_order_coupon('SAVE10', 'Save ten', CouponMethod::CODE, DiscountType::AMOUNT_OFF, [210, 70]),
            $this->build_order_coupon('AUTO5', 'Auto five', CouponMethod::AUTOMATIC, DiscountType::AMOUNT_OFF, [90, 30]),
            $this->build_order_coupon('SHIPFREE', 'Free ship', CouponMethod::CODE, DiscountType::FREE_SHIPPING, null),
        ]));
        $order->set_relation('shipping_taxes', collection());
        $order->set_relation('refunds', collection());

        return $order;
    }

    /**
     * Build an order-targeted coupon. An amount-off coupon gives each item the same invoiced and base share.
     *
     * @param string         $code          Coupon code.
     * @param string         $title         Coupon title.
     * @param string         $method        Coupon method.
     * @param string         $discount_type Discount type.
     * @param int[]|null     $item_share    Invoiced and base share per item, or null for a free-shipping coupon.
     * @return OrderCoupon
     * @since 1.0.3
     */
    protected function build_order_coupon(string $code, string $title, string $method, string $discount_type, ?array $item_share): OrderCoupon
    {
        $item_coupons = collection($item_share === null ? [] : [1, 2])->map(function ($item_id) use ($item_share) {
            return new OrderItemCoupon([
                'order_item_id' => $item_id,
                'invoiced_discount_amount' => $item_share[0],
                'base_discount_amount' => $item_share[1],
            ]);
        });

        $coupon = new OrderCoupon([
            'code' => $code,
            'title' => $title,
            'method' => $method,
            'discount_type' => $discount_type,
            'discount_target' => DiscountTarget::ORDER,
            'invoiced_discount_amount' => $item_share === null ? 700 : $item_share[0] * 2,
            'base_discount_amount' => $item_share === null ? 350 : $item_share[1] * 2,
        ]);
        $coupon->set_relation('order_item_coupons', $item_coupons);

        return $coupon;
    }
}
