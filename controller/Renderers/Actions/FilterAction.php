<?php
/** The input of a filter or sort option (checkbox, radio, color swatch). */
namespace Kirki\EcommerceElements\Renderers\Actions;

use Kirki\EcommerceElements\Renderers\Actions\Base\EcomAction;
use WP_HTML_Tag_Processor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Inside a filter item asset (rendered by FilterItems) the input gets
 * name="<filter key>" value="<option id>", checked when the option is picked
 * (?filter[category]=1,2). Sort options are radios; color options get the swatch color as
 * the CSS variable --kirki-filter-color. Ecommerce/src/preview/scripts/filter/filter.js
 * applies the picked ones to the product collection.
 *
 * Older filters built as collections have no ecom_filter_option; they keep the collection
 * type as the name.
 */
class FilterAction extends EcomAction {
	protected function decorate( WP_HTML_Tag_Processor $tags, array $options ) {
		$filter = $options['ecom_filter'] ?? array();
		$option = $options['ecom_filter_option'] ?? null;

		// Kirki renders a plain <input>; its type comes from here.
		$tags->set_attribute( 'type', 'sort' === ( $filter['type'] ?? '' ) ? 'radio' : 'checkbox' );

		// New-style filter items: each item carries an explicit ecom_filter_option.
		if ( is_array( $option ) || is_object( $option ) ) {
			$opt_id    = self::get_id_from( $option );
			$opt_color = is_array( $option ) ? ( $option['color'] ?? '' ) : ( $option->color ?? '' );

			$tags->set_attribute( 'name', (string) ( $filter['key'] ?? '' ) );
			$tags->set_attribute( 'value', $opt_id );
			$tags->set_attribute( 'checked', in_array( $opt_id, $filter['selected'] ?? array(), true ) );
			$tags->set_attribute( 'disabled', 'disabled' === ( $options['assetState'] ?? '' ) );

			if ( ! empty( $opt_color ) ) {
				$tags->set_attribute( 'style', trim( $tags->get_attribute( 'style' ) . ';--kirki-filter-color:' . $opt_color, ';' ) );
			}
			return;
		}

		// Legacy collection-based filters: resolve the item from the collection context.
		$collection_type = $options['relation_type'] ?? '';
		$item_type       = $options['itemType'] ?? '';
		$item            = ! empty( $item_type ) ? ( $options[ $item_type ] ?? null ) : ( $options['post'] ?? $options['term'] ?? null );
		$item_id         = self::get_id_from( $item );

		if ( '' === $collection_type || '' === $item_id ) {
			return;
		}

		$url_key  = preg_replace( '/^kirki_/', '', $collection_type );
		$selected = $_GET['filter'][ $url_key ] ?? ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		$selected = is_string( $selected ) ? explode( ',', sanitize_text_field( wp_unslash( $selected ) ) ) : array();

		$tags->set_attribute( 'name', $collection_type );
		$tags->set_attribute( 'value', $item_id );
		$tags->set_attribute( 'checked', in_array( $item_id, $selected, true ) );
	}

	/**
	 * Extracts a numeric/string ID from an item that may be an array, object, or scalar.
	 * Checks ID → term_id → id, in that order. Returns '' when nothing is found.
	 *
	 * @param mixed $item
	 * @return string
	 */
	private static function get_id_from( $item ): string {
		if ( is_array( $item ) ) {
			return (string) ( $item['ID'] ?? $item['term_id'] ?? $item['id'] ?? '' );
		}
		if ( is_object( $item ) ) {
			return (string) ( $item->ID ?? $item->term_id ?? $item->id ?? '' );
		}
		if ( is_numeric( $item ) ) {
			return (string) $item;
		}

		return '';
	}
}
