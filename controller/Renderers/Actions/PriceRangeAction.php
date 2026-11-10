<?php
/** Min/max price slider of the price filter. */
namespace Kirki\EcommerceElements\Renderers\Actions;

use Kirki\Ecommerce\App\Managers\MoneyManager;
use Kirki\EcommerceElements\Renderers\Actions\Base\EcomAction;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders two overlapping range inputs inside the element: data-price-handle="min" and "max".
 * The element itself is the track, styled in the Builder. filter.js writes the picked range
 * to ?filter[price]=10-50 and updates the price-min / price-max metas.
 */
class PriceRangeAction extends EcomAction {
	/** Outputs the slider's base CSS once per page. */
	private static $style_printed = false;

	public function render( array $props ): string {
		$html  = parent::render( $props );
		$range = $props['options']['ecom_filter']['price'] ?? self::range( array() );
		$close = strrpos( $html, '</' );

		$inputs = '';
		foreach ( array( 'min', 'max' ) as $index => $handle ) {
			$inputs .= sprintf(
				'<input type="range" data-price-handle="%1$s" min="%2$s" max="%3$s" step="1" value="%4$s" aria-label="%5$s">',
				esc_attr( $handle ),
				esc_attr( $range['min'] ),
				esc_attr( $range['max'] ),
				esc_attr( $range['value'][ $index ] ),
				esc_attr( 'min' === $handle ? __( 'Minimum price', 'kirki' ) : __( 'Maximum price', 'kirki' ) )
			);
		}

		if ( ! self::$style_printed ) {
			self::$style_printed = true;
			$inputs             .= '<style>[kirki-ecom-action="price-range"]{position:relative}'
				. '[kirki-ecom-action="price-range"] input{position:absolute;left:0;top:50%;width:100%;margin:0;transform:translateY(-50%);background:none;pointer-events:none;-webkit-appearance:none;appearance:none}'
				. '[kirki-ecom-action="price-range"] input::-webkit-slider-thumb{pointer-events:auto}'
				. '[kirki-ecom-action="price-range"] input::-moz-range-thumb{pointer-events:auto}</style>';
		}

		return false === $close ? $html . $inputs : substr( $html, 0, $close ) . $inputs . substr( $html, $close );
	}

	/**
	 * Lowest and highest variant price of published products, and the picked range.
	 *
	 * @param string[] $selected e.g. ['10-50'] from ?filter[price]=10-50.
	 * @return array ['min' => 0, 'max' => 180, 'value' => [45, 180]]
	 */
	public static function range( array $selected ): array {
		global $wpdb;

		$min = 0;
		$max = 0;

		if ( class_exists( MoneyManager::class ) ) {
			$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				"SELECT MIN(v.base_price) AS min_price, MAX(v.base_price) AS max_price
				FROM {$wpdb->prefix}kirki_ecommerce_variants v
				INNER JOIN {$wpdb->prefix}kirki_ecommerce_products p ON p.id = v.product_id
				WHERE p.status = 'published'",
				ARRAY_A
			);

			if ( $row && null !== $row['max_price'] ) {
				$min = (int) floor( MoneyManager::from_minor( (int) $row['min_price'] )->getAmount()->toFloat() );
				$max = (int) ceil( MoneyManager::from_minor( (int) $row['max_price'] )->getAmount()->toFloat() );
			}
		}

		$value = array( $min, $max );
		if ( ! empty( $selected[0] ) ) {
			$picked = array_map( 'intval', explode( '-', (string) $selected[0] ) );
			$value  = array(
				max( $min, min( $max, $picked[0] ?? $min ) ),
				max( $min, min( $max, $picked[1] ?? $max ) ),
			);
		}

		return array(
			'min'   => $min,
			'max'   => $max,
			'value' => $value,
		);
	}
}
