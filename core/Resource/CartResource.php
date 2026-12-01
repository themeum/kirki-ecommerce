<?php
/** The current visitor's cart from the kirki-ecommerce plugin. */
namespace Kirki\EcommerceElements\Resource;

use Kirki\Ecommerce\App\Constants\Cart as CartConstants;
use Kirki\Ecommerce\App\Constants\Decision\Actions;
use Kirki\Ecommerce\App\Constants\Decision\Conditions;
use Kirki\Ecommerce\App\Constants\OptionKeys;
use Kirki\Ecommerce\App\Constants\ShippingMethodTypes;
use Kirki\Ecommerce\App\DTO\Calculation\CalculationContextDTO;
use Kirki\Ecommerce\App\Facades\Money;
use Kirki\Ecommerce\App\Resources\Cart\CartResource as EcommerceCartResource;
use Kirki\Ecommerce\App\Services\CartService;
use Kirki\Ecommerce\App\Services\ShippingService;
use Kirki\Ecommerce\App\Supports\Facades\Settings;

use function Kirki\Ecommerce\Framework\app;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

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
 *     is_reached: bool,                           // a threshold or another free shipping rule is met (FreeShippingInstance state)
 *     percent: int,                               // 0..100, subtotal / threshold; 100 once reached (FreeShippingProgressMeta)
 *     display_threshold_money_object: Money|null, // FreeShippingThresholdMeta: the subtotal needed; null once reached
 *     display_remaining_money_object: Money,      // FreeShippingRemainingMeta, 0 once reached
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
 *     free_shipping: FreeShipping|null,                 // null when no method gives free shipping by subtotal
 * }
 */
class CartResource {
	/**
	 * Request header the frontend scripts send the guest cart token in.
	 *
	 * @return string '' without the cart module.
	 */
	public static function token_header(): string {
		return class_exists( CartConstants::class ) ? CartConstants::HEADER_TOKEN : '';
	}

	/**
	 * The visitor's cart, found like the plugin's cart API does: the logged-in user, else the
	 * cart token cookie, else the token header.
	 *
	 * @param string $header_token The token_header() request header, if any.
	 * @return Cart|null null without the cart module; an empty cart when the visitor has none.
	 */
	public static function current( string $header_token = '' ): ?array {
		if ( ! class_exists( CartService::class ) ) {
			return null;
		}

		$token = isset( $_COOKIE[ CartConstants::COOKIE_TOKEN ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ CartConstants::COOKIE_TOKEN ] ) ) : $header_token;
		$user  = get_current_user_id();
		$cart  = app( CartService::class )->get_cart( $user ? $user : null, '' !== $token ? $token : null );

		if ( ! $cart ) {
			return self::empty_cart();
		}

		$data                  = (array) json_decode( wp_json_encode( EcommerceCartResource::make( $cart ) ), true );
		$data['free_shipping'] = self::free_shipping( $cart, $data['currency'] );

		return $data;
	}

	/**
	 * Whether the cart ships for free, and how far it is when that depends on the subtotal.
	 *
	 * Any target or rule met unlocks free shipping. Methods come from the zone of the cart's
	 * shipping address (only the picked method when the shopper picked one); a cart without an
	 * address yet uses the methods of every enabled zone.
	 *
	 * @param mixed $cart     The plugin's Cart model.
	 * @param array $currency The cart's currency (base_code, display_code).
	 * @return FreeShipping|null null when nothing is met and no target can still be met.
	 */
	private static function free_shipping( $cart, array $currency ): ?array {
		if ( ! class_exists( ShippingService::class ) || ! class_exists( CalculationContextDTO::class ) ) {
			return null;
		}

		$context = CalculationContextDTO::from_cart( $cart );
		$methods = self::shipping_methods( $context );

		$subtotal = (int) $context->get_subtotal();
		$targets  = array();
		foreach ( $methods as $method ) {
			$targets = array_merge( $targets, self::method_progress_targets( $method ) );
		}

		$is_reached = false;
		foreach ( $targets as $target ) {
			if ( self::meets_target( $subtotal, $target ) ) {
				$is_reached = true;
			}
		}

		if ( ! $is_reached ) {
			foreach ( $methods as $method ) {
				if ( self::passes_other_free_shipping_rule( $context, $method ) ) {
					$is_reached = true;
					break;
				}
			}
		}

		if ( $is_reached ) {
			return array(
				'is_reached'                     => true,
				'percent'                        => 100,
				'display_threshold_money_object' => null,
				'display_remaining_money_object' => self::money_from_minor( 0, $currency ),
			);
		}

		// The smallest subtotal that meets a target the cart can still reach by adding more.
		$needed = null;
		foreach ( $targets as $target ) {
			$target_needed = self::subtotal_needed( $target );
			if ( $target_needed > $subtotal && ( null === $needed || $target_needed < $needed ) ) {
				$needed = $target_needed;
			}
		}

		if ( null === $needed ) {
			return null;
		}

		return array(
			'is_reached'                     => false,
			'percent'                        => min( 100, (int) floor( $subtotal * 100 / $needed ) ),
			'display_threshold_money_object' => self::money_from_minor( $needed, $currency ),
			'display_remaining_money_object' => self::money_from_minor( $needed - $subtotal, $currency ),
		);
	}

	/**
	 * @param int   $subtotal Cart subtotal, minor units of the base currency.
	 * @param array $target   array{amount: int, operator: string} from method_progress_targets().
	 */
	private static function meets_target( int $subtotal, array $target ): bool {
		switch ( $target['operator'] ) {
			case '>':
				return $subtotal > $target['amount'];
			case '=':
				return $subtotal === $target['amount'];
			default: // >=
				return $subtotal >= $target['amount'];
		}
	}

	/** The lowest subtotal that meets the target: one minor unit over the amount for ">". */
	private static function subtotal_needed( array $target ): int {
		if ( '>' === $target['operator'] ) {
			return $target['amount'] + 1;
		}

		return $target['amount'];
	}

	/** The shipping methods that may apply to the cart. */
	private static function shipping_methods( CalculationContextDTO $context ): array {
		$address = is_array( $context->shipping_address ) ? $context->shipping_address : array();

		if ( empty( $address ) ) {
			return self::all_zone_methods();
		}

		$methods = app( ShippingService::class )->get_available_shipping_methods( $address );

		if ( ! empty( $context->shipping_method_id ) ) {
			foreach ( $methods as $method ) {
				if ( ( $method['id'] ?? null ) === $context->shipping_method_id ) {
					return array( $method );
				}
			}
		}

		return $methods;
	}

	/** Enabled methods of every enabled shipping zone. */
	private static function all_zone_methods(): array {
		$settings = Settings::get( OptionKeys::SHIPPING_SETTINGS )->to_array();
		$methods  = array();

		foreach ( $settings['shipping_zones'] ?? array() as $zone ) {
			if ( empty( $zone['is_enabled'] ) ) {
				continue;
			}

			foreach ( $zone['shipping_methods'] ?? array() as $method ) {
				if ( true === ( $method['is_enabled'] ?? false ) ) {
					$methods[] = $method;
				}
			}
		}

		return $methods;
	}

	// only these operators can show progressbar
	private const PROGRESS_OPERATORS = array( '>', '=', '>=' );

	/**
	 * The method's progress targets: its weight-based free shipping amount and its progress rules.
	 *
	 * @return list<array{amount: int, operator: string}> Amounts in minor units of the base currency.
	 */
	private static function method_progress_targets( array $method ): array {
		$targets = array();

		// The plugin compares the subtotal with this amount using >=.
		$is_weight_based = ShippingMethodTypes::WEIGHT_BASED === ( $method['type'] ?? '' );
		if ( $is_weight_based && true === ( $method['is_free_shipping_enabled'] ?? false ) ) {
			$targets[] = array(
				'amount'   => (int) ( $method['base_free_shipping_min_amount'] ?? 0 ),
				'operator' => '>=',
			);
		}

		foreach ( $method['shipping_rules'] ?? array() as $rule ) {
			$targets = array_merge( $targets, self::rule_progress_targets( $rule ) );
		}

		return $targets;
	}

	/**
	 * The targets of a progress rule: a free shipping rule whose conditions are all "cart subtotal"
	 * with a PROGRESS_OPERATORS operator, one or ORed. Empty for any other rule.
	 *
	 * @return list<array{amount: int, operator: string}>
	 */
	private static function rule_progress_targets( $rule ): array {
		if ( ! self::is_free_shipping_rule( $rule ) ) {
			return array();
		}

		$conditions = $rule['conditions'] ?? array();
		$relation   = strtoupper( (string) ( $rule['relation'] ?? 'AND' ) );
		if ( empty( $conditions ) || ( count( $conditions ) > 1 && 'OR' !== $relation ) ) {
			return array();
		}

		$targets = array();
		foreach ( $conditions as $condition ) {
			$operator    = (string) ( $condition['operator'] ?? '' );
			$is_subtotal = Conditions::CART_SUBTOTAL === ( $condition['type'] ?? '' );
			if ( ! $is_subtotal || ! in_array( $operator, self::PROGRESS_OPERATORS, true ) ) {
				return array();
			}

			// Rule values are in major units; the plugin compares them in minor units the same way.
			$targets[] = array(
				'amount'   => Money::of( floatval( $condition['value'] ?? 0 ) )->getMinorAmount()->toInt(),
				'operator' => $operator,
			);
		}

		return $targets;
	}

	/**
	 * Whether one of the method's free shipping rules that are not progress rules passes for the cart.
	 */
	private static function passes_other_free_shipping_rule( CalculationContextDTO $context, array $method ): bool {
		foreach ( $method['shipping_rules'] ?? array() as $rule ) {
			if ( ! self::is_free_shipping_rule( $rule ) || ! empty( self::rule_progress_targets( $rule ) ) ) {
				continue;
			}

			$probe                   = $method;
			$probe['type']           = ShippingMethodTypes::FLAT_RATE;
			$probe['base_amount']    = 1;
			$probe['shipping_rules'] = array( $rule );

			$decision = app( ShippingService::class )->get_calculated_decision_context( $context, $probe );
			if ( 0 === (int) $decision->get_shipping_cost() ) {
				return true;
			}
		}

		return false;
	}

	private static function is_free_shipping_rule( $rule ): bool {
		return is_array( $rule ) && Actions::SET_FREE_SHIPPING === ( $rule['action']['type'] ?? '' );
	}

	/** A Money array (display, ...) from a base currency minor amount, in the cart's display currency. */
	private static function money_from_minor( int $amount, array $currency ): array {
		$money = Money::prepare_amount_object_from_minor( $amount, $currency['base_code'] ?? null, $currency['display_code'] ?? null );

		return (array) json_decode( wp_json_encode( $money ), true );
	}

	/**
	 * A cart without lines, with zero subtotal and total, so the cart metas show 0 instead of their sample text.
	 *
	 * @return Cart
	 */
	private static function empty_cart(): array {
		$display = Money::resolve_display_currency();
		$base    = Money::get_base_currency();
		$zero    = (array) json_decode( wp_json_encode( Money::prepare_amount_object_from_minor( 0, $base, $display ) ), true );

		return array(
			'items'       => array(),
			'items_count' => 0,
			'currency'    => array(
				'code'         => $base,
				'base_code'    => $base,
				'display_code' => $display,
			),
			'pricing'       => array(
				'display_items_subtotal_money_object' => $zero,
				'display_total_money_object'          => $zero,
			),
			'free_shipping' => null,
		);
	}
}