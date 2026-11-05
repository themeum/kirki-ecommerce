<?php
/** Filter option of a filter collection (e.g. one category). */
namespace Kirki\EcommerceElements\Renderers\Actions;

use Kirki\EcommerceElements\Renderers\Actions\Base\EcomAction;
use WP_HTML_Tag_Processor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sits in a filter collection item and wraps a checkbox. The checkbox gets
 * name="<collection type>" value="<item id>", checked when the URL selects the item:
 * ?filter[ecommerce_categories]=1,2 (URL keys drop the 'kirki_' prefix).
 * Ecommerce/src/preview/scripts/filter/filter.js applies the checked ones to the product collection.
 */
class FilterAction extends EcomAction {
	protected function decorate( WP_HTML_Tag_Processor $tags, array $options ) {
		$collection_type = $options['relation_type'] ?? '';
		$item_type       = $options['itemType'] ?? '';
		$item_id         = (string) ( $options[ $item_type ]['id'] ?? '' );

		if ( '' === $collection_type || '' === $item_id ) {
			return;
		}
		if ( ! $tags->next_tag( array( 'tag_name' => 'input' ) ) ) {
			return;
		}

		$url_key  = preg_replace( '/^kirki_/', '', $collection_type );
		$selected = $_GET['filter'][ $url_key ] ?? ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		$selected = is_string( $selected ) ? explode( ',', sanitize_text_field( wp_unslash( $selected ) ) ) : array();

		$tags->set_attribute( 'name', $collection_type );
		$tags->set_attribute( 'value', $item_id );
		$tags->set_attribute( 'checked', in_array( $item_id, $selected, true ) );
	}
}
