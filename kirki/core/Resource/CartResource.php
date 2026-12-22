<?php

/** The current visitor's cart from the kirki-ecommerce plugin. */

namespace Kirki\EcommerceElements\Resource;

use Kirki\Ecommerce\App\Constants\Cart as CartConstants;
use Kirki\Ecommerce\App\Constants\Decision\Actions;
use Kirki\Ecommerce\App\Constants\Decision\Conditions;
use Kirki\Ecommerce\App\Constants\ShippingMethodTypes;
use Kirki\Ecommerce\App\DTO\Calculation\CalculationContextDTO;
use Kirki\Ecommerce\App\Facades\Money;
use Kirki\Ecommerce\App\Resources\Cart\CartResource as EcommerceCartResource;
use Kirki\Ecommerce\App\Services\CartService;
use Kirki\Ecommerce\App\Services\ShippingService;

use function Kirki\Ecommerce\Framework\app;

defined('ABSPATH') || exit;

/**
 * The cart is the plugin's CartResource as an array (render option kirki_ecommerce_cart). The types
 * list the keys the renderers read; the plugin's resource has more.
 *
 * @phpstan-type Money array{
 *     display: string,                // formatted, e.g. '৳30.00'
 *     currency: array{code: string, symbol: string}, // e.g. BDT, ৳
 * }
 *
 * @phpstan-type CartLineProduct array{
 *     id: int,                        // product id, e.g. 3 (ProductImageMeta)
 *     variant_id: int,                // e.g. 11
 *     attributes: list<string>,       // the variant's values, e.g. ['Red', 'L'] (CartItemVariantMeta)
 *     media?: mixed,                  // line image (ProductImageMeta)
 *     display_price_money_object?: Money,
 *     display_sale_price_money_object?: Money,
 *     track_inventory?: bool,
 *     allow_back_order?: bool,
 *     available_quantity?: int,
 *     has_limit_per_order?: bool,
 *     max_per_order?: int|null,
 *     is_available?: bool,            // false: "No longer available"
 *     in_stock?: bool,                // false: "Out of stock"
 * }
 *
 * @phpstan-type CartLine array{
 *     id: int,                        // cart item id, e.g. 101 (PUT / DELETE cart/items/{id})
 *     quantity: int,
 *     display_subtotal_money_object?: Money, // CartItemPriceMeta
 *     product: CartLineProduct,
 * }
 *
 * @phpstan-type FreeShipping array{
 *     is_reached: bool,
 *     percent: int,                               // 0..100 (FreeShippingProgressMeta)
 *     display_threshold_money_object: Money|null, // FreeShippingThresholdMeta
 *     display_remaining_money_object: Money,      // FreeShippingRemainingMeta
 * }
 *
 * @phpstan-type Cart array{
 *     items: list<CartLine>,          // CartItem renders one per line (render option kirki_ecommerce_cart_item)
 *     items_count: int,               // CartCountMeta
 *     currency: array{
 *         code: string,               // e.g. 'BDT'
 *         base_code: string,
 *         display_code: string,
 *     },
 *     shipping_method?: mixed,        // ShippingPriceMeta shows once it is set
 *     pricing: array{
 *         display_items_subtotal_money_object: Money,   // CartSubtotalMeta
 *         display_total_money_object: Money,            // CartTotalMeta; its currency for CurrencyMeta
 *         display_shipping_amount_money_object?: Money, // ShippingPriceMeta
 *         tax_lines?: list<mixed>,                      // TaxPriceMeta shows when not empty
 *         display_tax_total_money_object?: Money,       // TaxPriceMeta
 *     },
 *     free_shipping: FreeShipping|null,                 // only with current( ..., true )
 * }
 */
class CartResource
{
    protected const PROGRESS_OPERATORS = ['>', '>='];

    /**
     * Request header the frontend scripts send the guest cart token in.
     *
     * @return string '' without the cart module.
     */
    public static function token_header(): string
    {
        return class_exists(CartConstants::class) ? CartConstants::HEADER_TOKEN : '';
    }

    /**
     * The visitor's cart, found like the plugin's cart API does: the logged-in user, else the
     * cart token cookie, else the token header.
     *
     * @param string $header_token       The token_header() request header, if any.
     * @param bool   $with_free_shipping Also work out free_shipping (otherwise null).
     * @return Cart|null null without the cart module; an empty cart when the visitor has none.
     */
    public static function current(string $header_token = '', bool $with_free_shipping = false): ?array
    {
        if (!class_exists(CartService::class)) {
            return null;
        }

        $token = isset($_COOKIE[CartConstants::COOKIE_TOKEN]) ? sanitize_text_field(wp_unslash($_COOKIE[CartConstants::COOKIE_TOKEN])) : $header_token;
        $user  = get_current_user_id();
        $cart  = app(CartService::class)->get_cart($user ? $user : null, '' !== $token ? $token : null);

        if (!$cart) {
            return static::empty_cart();
        }

        $data                  = (array) json_decode(wp_json_encode(EcommerceCartResource::make($cart)), true);
        $data['free_shipping'] = $with_free_shipping ? static::free_shipping($cart, $data) : null;

        return $data;
    }

    /**
     * Whether the cart ships for free, and how far it is from a subtotal rule's threshold.
     *
     * @param mixed $cart The plugin's Cart model.
     * @param array $data The cart as an array.
     * @return FreeShipping|null null when there is nothing to show.
     */
    protected static function free_shipping($cart, array $data): ?array
    {
        if (!class_exists(ShippingService::class) || !class_exists(CalculationContextDTO::class)) {
            return null;
        }

        $context = CalculationContextDTO::from_cart($cart);
        $method  = static::chosen_method($context);
        if (null === $method) {
            return null;
        }

        $currency = $data['currency'];
        $pricing  = $data['pricing'];

        // A free shipping coupon already covers the shipping.
        $shipping_amount = (float) ($pricing['display_shipping_amount_money_object']['raw'] ?? -1);
        $shipping_before = (float) ($pricing['display_shipping_strikethrough_money_object']['raw'] ?? 0);
        if (0.0 === $shipping_amount && $shipping_before > 0) {
            return static::reached($currency);
        }

        if (!static::offers_free_shipping($method)) {
            return null;
        }

        $decision = app(ShippingService::class)->get_calculated_decision_context($context, $method);
        if ($decision->is_disabled()) {
            return null;
        }
        if (0 === (int) $decision->get_shipping_cost()) {
            return static::reached($currency);
        }

        // The nearest threshold above the subtotal; ">" needs one cent more.
        $subtotal = (int) $context->get_subtotal();
        $needed   = null;
        foreach (static::method_progress_targets($method) as $target) {
            $amount = $target['amount'];
            if ('>' === $target['operator']) {
                ++$amount;
            }

            if ($amount > $subtotal && (null === $needed || $amount < $needed)) {
                $needed = $amount;
            }
        }

        if (null === $needed) {
            return null;
        }

        return [
            'is_reached'                     => false,
            'percent'                        => (int) floor($subtotal * 100 / $needed),
            'display_threshold_money_object' => static::money_from_minor($needed, $currency),
            'display_remaining_money_object' => static::money_from_minor($needed - $subtotal, $currency),
        ];
    }

    /** @return FreeShipping */
    protected static function reached(array $currency): array
    {
        return [
            'is_reached'                     => true,
            'percent'                        => 100,
            'display_threshold_money_object' => null,
            'display_remaining_money_object' => static::money_from_minor(0, $currency),
        ];
    }

    /** Whether the method has a free shipping rule or weight-based free shipping. */
    protected static function offers_free_shipping(array $method): bool
    {
        $is_weight_based = ShippingMethodTypes::WEIGHT_BASED === ($method['type'] ?? '');
        if ($is_weight_based && true === ($method['is_free_shipping_enabled'] ?? false)) {
            return true;
        }

        foreach ($method['shipping_rules'] ?? [] as $rule) {
            if (static::is_free_shipping_rule($rule)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The shipping method checkout uses: the chosen one, or the first enabled one when none is chosen
     * (checkout selects it by default).
     */
    protected static function chosen_method(CalculationContextDTO $context): ?array
    {
        $address = is_array($context->shipping_address) ? $context->shipping_address : [];
        if (empty($address)) {
            return null;
        }

        $shipping_service = app(ShippingService::class);
        foreach ($shipping_service->get_available_shipping_methods($address) as $method) {
            if (empty($context->shipping_method_id)) {
                if (!$shipping_service->get_calculated_decision_context($context, $method)->is_disabled()) {
                    return $method;
                }
                continue;
            }

            if (($method['id'] ?? null) === $context->shipping_method_id) {
                return $method;
            }
        }

        return null;
    }

    /** @return list<array{amount: int, operator: string}> Amounts in minor units. */
    protected static function method_progress_targets(array $method): array
    {
        $targets = [];

        foreach ($method['shipping_rules'] ?? [] as $rule) {
            $targets = array_merge($targets, static::rule_progress_targets($rule));
        }

        return $targets;
    }

    /**
     * Targets of a free shipping rule made only of "subtotal > / >=" conditions (one, or ORed).
     *
     * @return list<array{amount: int, operator: string}>
     */
    protected static function rule_progress_targets($rule): array
    {
        if (!static::is_free_shipping_rule($rule)) {
            return [];
        }

        $conditions = $rule['conditions'] ?? [];
        $relation   = strtoupper((string) ($rule['relation'] ?? 'AND'));
        if (empty($conditions) || (count($conditions) > 1 && 'OR' !== $relation)) {
            return [];
        }

        $targets = [];
        foreach ($conditions as $condition) {
            $operator    = (string) ($condition['operator'] ?? '');
            $is_subtotal = Conditions::CART_SUBTOTAL === ($condition['type'] ?? '');
            if (!$is_subtotal || !in_array($operator, static::PROGRESS_OPERATORS, true)) {
                return [];
            }

            $targets[] = [
                'amount'   => Money::of(floatval($condition['value'] ?? 0))->getMinorAmount()->toInt(),
                'operator' => $operator,
            ];
        }

        return $targets;
    }

    protected static function is_free_shipping_rule($rule): bool
    {
        return is_array($rule) && Actions::SET_FREE_SHIPPING === ($rule['action']['type'] ?? '');
    }

    /** A Money array in the cart's display currency. */
    protected static function money_from_minor(int $amount, array $currency): array
    {
        $money = Money::prepare_amount_object_from_minor($amount, $currency['base_code'] ?? null, $currency['display_code'] ?? null);

        return (array) json_decode(wp_json_encode($money), true);
    }

    /**
     * A cart without lines, with zero subtotal and total, so the cart metas show 0 instead of their sample text.
     *
     * @return Cart
     */
    protected static function empty_cart(): array
    {
        $display = Money::resolve_display_currency();
        $base    = Money::get_base_currency();
        $zero    = (array) json_decode(wp_json_encode(Money::prepare_amount_object_from_minor(0, $base, $display)), true);

        return [
            'items'       => [],
            'items_count' => 0,
            'currency'    => [
                'code'         => $base,
                'base_code'    => $base,
                'display_code' => $display,
            ],
            'pricing'       => [
                'display_items_subtotal_money_object' => $zero,
                'display_total_money_object'          => $zero,
            ],
            'free_shipping' => null,
        ];
    }
}
