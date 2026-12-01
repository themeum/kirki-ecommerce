<?php
/** Orders the editable currency symbol and amount. */
namespace Kirki\EcommerceElements\Renderers\Wrapper;

use Kirki\EcommerceElements\Renderers\Wrapper\Base\EcomWrapper;
use Kirki\EcommerceElements\Resource\CurrencyResource;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PriceWithCurrencyWrapper extends EcomWrapper {
	private const AMOUNT_TYPES = array(
		'regular-price-amount',
		'sale-price-amount',
		'cart-item-price-amount',
		'cart-subtotal-amount',
		'cart-total-amount',
		'price-min-amount',
		'price-max-amount',
	);

	public function render( array $props ): string {
		$children = array_values( $this->element['children'] ?? array() );
		if ( 2 !== count( $children ) ) {
			return parent::render( $props );
		}

		$types = array_map(
			static function ( $id ) use ( $props ) {
				return $props['elements'][ $id ]['properties']['type'] ?? '';
			},
			$children
		);
		$symbol_index = array_search( 'currency-symbol', $types, true );
		if ( false === $symbol_index || ! in_array( $types[ 1 - $symbol_index ], self::AMOUNT_TYPES, true ) ) {
			return parent::render( $props );
		}

		$symbol_after = 'after' === CurrencyResource::symbol_position();
		if ( $symbol_after !== ( 1 === $symbol_index ) ) {
			$generate = $props['generate_element'];
			$props['generate_element'] = static function ( $element, $options ) use ( $generate, $children ) {
				// Render the existing blocks as content references to swap their HTML order for this render.
				// The saved child order and block IDs stay intact.
				unset( $element['children'], $element['properties']['dynamicContent'] );
				$element['properties']['contents'] = array( array( 'id' => $children[1] ), array( 'id' => $children[0] ) );
				return $generate( $element, $options );
			};
		}

		return parent::render( $props );
	}

	protected function asset_id(): string {
		return 'price-with-currency';
	}
}
