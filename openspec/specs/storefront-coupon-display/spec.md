# storefront-coupon-display Specification

## Purpose

Defines which coupon list each storefront surface shows (the checkout coupon form, the checkout summary, the account order details and the order email) and how order-level discounts appear as one row per coupon.

## Requirements

### Requirement: The checkout coupon form lists only the coupons the shopper applied
The checkout coupon form SHALL list the coupons of the cart's `applied_coupons` list, each with a remove action. It SHALL NOT list automatic coupons. When the shopper places the order, the checkout SHALL send the codes of `applied_coupons` as `coupon_codes`.

#### Scenario: Cart with a typed code and an automatic coupon
- **WHEN** the cart has one code coupon and one automatic coupon
- **THEN** the coupon form lists only the code coupon

#### Scenario: Cart with only an automatic coupon
- **WHEN** the cart has only an automatic coupon
- **THEN** the coupon form lists no coupon

#### Scenario: Shopper applies or removes a code
- **WHEN** the shopper applies or removes a code and the cart response returns
- **THEN** the coupon form lists the response's `applied_coupons`

### Requirement: Order-level discounts are shown as one Discount row per coupon
The checkout summary, the account order details and the order email SHALL show one "Discount" row for each coupon in the payload's `order_targeted_coupons` list, with the coupon's title (or code when it has no title) and its discount amount as a negative figure. A coupon whose discount type is `free-shipping` SHALL NOT get a Discount row. When no coupon gets a Discount row, no Discount row SHALL be shown. Product-scoped coupons SHALL NOT get a Discount row; they stay on their line items. The row amount SHALL be the coupon's `display_discount_amount_money_object` on the checkout summary, and its `invoiced_discount_amount_money_object` on the account order details and in the order emails, including the admin order emails.

#### Scenario: Two order coupons, one typed and one automatic
- **WHEN** the payload has two order-targeted coupons, one code and one automatic, neither free shipping
- **THEN** the surface shows two Discount rows, each with its own coupon amount

#### Scenario: Only an automatic order coupon
- **WHEN** the cart or order has only an automatic order-targeted coupon
- **THEN** the surface shows one Discount row for it

#### Scenario: A free-shipping order coupon
- **WHEN** the payload's only order-targeted coupon is a free-shipping coupon
- **THEN** the surface shows no Discount row
- **AND** the shipping discount stays visible in the shipping figures

#### Scenario: A product coupon
- **WHEN** the payload has only a coupon that targets specific products
- **THEN** the surface shows no Discount row
- **AND** the coupon stays listed on the line items it discounted

#### Scenario: An order in a currency other than the base currency
- **WHEN** an order was placed in a currency other than the store's base currency and has an order-targeted coupon that is not free shipping
- **THEN** the account order details and every order email, customer or admin, show the Discount row with the coupon's invoiced amount, not its base amount

### Requirement: The Discount rows add up to the order discount
On every surface with Discount rows, the sum of the rows' amounts SHALL equal the payload's order discount figure (`display_order_discount_money_object` for the cart, `invoiced_order_discount_money_object` for an order).

#### Scenario: Several order coupons
- **WHEN** the payload has several order-targeted coupons that are not free shipping
- **THEN** the sum of the Discount rows equals the payload's order discount

### Requirement: The order total row shows when a Discount row shows
The checkout summary SHALL show its order total row (subtotal after order discounts) when at least one Discount row shows, and SHALL hide it otherwise.

#### Scenario: Cart with an order discount
- **WHEN** the checkout summary shows at least one Discount row
- **THEN** the order total row shows

#### Scenario: Cart without an order discount
- **WHEN** the checkout summary shows no Discount row
- **THEN** the order total row does not show
