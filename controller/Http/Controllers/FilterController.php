<?php
/** Renders filter and sort options for the frontend script and the editor canvas. */
namespace Kirki\EcommerceElements\Http\Controllers;

use Kirki\EcommerceElements\Renderers\Items\Base\FilterItems;
use Kirki\EcommerceElements\Renderers\Items\ItemsFactory;
use WP_Error;
use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FilterController {
	/**
	 * GET /filters/render: one page of a filter's options, rendered with its item asset.
	 *
	 * Takes only settings and a library reference, never page blocks, so it is public:
	 * it can render nothing but ecommerce library assets with store data.
	 *
	 * Query: type (items type, e.g. filter-category), key, assetId, assetVariantId,
	 * selected ('1,2'), page, accordion, limit, limitEnabled, overflow, withStyle.
	 *
	 * @param WP_REST_Request $request
	 * @return array|WP_Error ['html' => string, 'hasMore' => bool]
	 */
	public function render( WP_REST_Request $request ) {
		$type  = sanitize_key( (string) $request->get_param( 'type' ) );
		$items = ItemsFactory::make(
			array(
				'name'       => ItemsFactory::ELEMENT_NAME,
				'properties' => array( 'type' => $type ),
			)
		);

		if ( ! $items instanceof FilterItems || '' === (string) $request->get_param( 'assetId' ) ) {
			return new WP_Error( 'kirki_ecommerce_invalid_filter', __( 'Unknown filter.', 'kirki' ), array( 'status' => 400 ) );
		}

		// '1,2' from filter.js; an array (selected[]=1) is accepted too.
		$selected = $request->get_param( 'selected' );
		$selected = sanitize_text_field( is_array( $selected ) ? implode( ',', $selected ) : (string) $selected );
		$filter   = FilterItems::context(
			array(
				// The items type is the wrapper type (filter-category, sort, ...).
				'type'         => $type,
				'key'          => $request->get_param( 'key' ),
				'selected'     => '' === $selected ? array() : explode( ',', $selected ),
				'accordion'    => rest_sanitize_boolean( $request->get_param( 'accordion' ) ?? true ),
				'limit'        => absint( $request->get_param( 'limit' ) ),
				'limitEnabled' => rest_sanitize_boolean( $request->get_param( 'limitEnabled' ) ),
				'overflow'     => $request->get_param( 'overflow' ),
			)
		);

		$result = $items->render_page(
			FilterItems::reference( $request->get_params() ),
			$filter,
			max( 1, absint( $request->get_param( 'page' ) ) ),
			rest_sanitize_boolean( $request->get_param( 'withStyle' ) )
		);

		return array(
			'html'    => $result['html'],
			'hasMore' => $result['has_more'],
		);
	}
}
