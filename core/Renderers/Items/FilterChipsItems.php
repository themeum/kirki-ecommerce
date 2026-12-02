<?php
/** Active filter chips: one removable chip per picked filter value. */
namespace Kirki\EcommerceElements\Renderers\Items;

use Kirki\EcommerceElements\Collections\ProductCollection;
use Kirki\EcommerceElements\Renderers\Items\Base\FilterItems;
use Kirki\EcommerceElements\Renderers\Meta\PriceRangeMeta;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Item asset: filter-chip-item (kirki-ecom-item type "filter-chips"), holding a filter-title meta
 * (the value's title) and a filter-chip-remove action.
 *
 * Each picked value of ecom_filter.picked is an option: ['id' => 'color:2', 'title' => 'Black'], the id
 * being "<filter key>:<value>" for the remove button (Ecommerce/src/preview/scripts/filter/chips.js).
 * On the page the picked values come from the URL; the script re-renders the chips with the current
 * values, inside a filter panel only its filters' (POST /filters/render-batch, scripts/filter/summary.js).
 */
class FilterChipsItems extends FilterItems {
	public function render( array $props ): string {
		$props['options']['ecom_filter'] = self::context(
			array(
				'type'   => $this->type,
				'picked' => self::picked_from_url(),
			)
		);

		return parent::render( $props );
	}

	/**
	 * The list's own chip asset, or the default one when its instance was moved out of it.
	 */
	protected function item_reference( array $elements ) {
		return parent::item_reference( $elements ) ?? self::reference(
			array(
				'assetId'        => 'filter-chip-item',
				'assetVariantId' => 'base',
			)
		);
	}

	/** A chip is a picked value, so it shows its default state. */
	protected function is_selected( array $option, array $filter ): bool {
		return false;
	}

	protected function options( array $filter ): array {
		$types = array();
		foreach ( ( new ProductCollection() )->filters() as $option ) {
			$types[ $option['id'] ] = $option['type'];
		}

		$chips = array();
		foreach ( $filter['picked'] as $key => $values ) {
			$titles = $this->titles( $key, $types[ $key ] ?? '' );

			foreach ( $values as $value ) {
				$title = 'price' === $key ? $this->price_title( $value ) : ( $titles[ $value ] ?? '' );
				if ( '' !== $title ) {
					$chips[] = array(
						'id'    => $key . ':' . $value,
						'title' => $title,
					);
				}
			}
		}

		return $chips;
	}

	/**
	 * Option titles of a filter by option id, sub options included.
	 *
	 * @param string $key  Filter key, e.g. 'color'.
	 * @param string $type Its wrapper type, e.g. 'filter-color'.
	 * @return array<string, string>
	 */
	private function titles( string $key, string $type ): array {
		$items = ItemsFactory::make(
			array(
				'name'       => ItemsFactory::ELEMENT_NAME,
				'properties' => array( 'type' => $type ),
			)
		);
		if ( '' === $type || 'filter-price' === $type || ! $items instanceof FilterItems ) {
			return array();
		}

		$titles  = array();
		$options = $items->options(
			self::context(
				array(
					'type' => $type,
					'key'  => $key,
				)
			)
		);
		while ( $options ) {
			$option                            = array_shift( $options );
			$titles[ (string) $option['id'] ] = (string) $option['title'];
			array_push( $options, ...( $option['children'] ?? array() ) );
		}

		return $titles;
	}

	/** '10-50' => '$10 – $50' */
	private function price_title( string $value ): string {
		$range = explode( '-', $value );
		if ( 2 !== count( $range ) ) {
			return '';
		}

		return PriceRangeMeta::format( (string) (int) $range[0] ) . ' – ' . PriceRangeMeta::format( (string) (int) $range[1] );
	}
}
