<?php
/** Add-to-cart action: kirki-ecom-action with type "add-to-cart". */
namespace Kirki\EcommerceElements\Renderers\Actions;

use Kirki\EcommerceElements\Renderers\Actions\Base\EcomAction;
use Kirki\EcommerceElements\Renderers\Traits\RendersLibraryAsset;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pointing to a library asset (properties: library, sourceId, assetId, assetVariantId), it renders
 * that asset's accepted template, with the parent's `state` (in-stock, out-of-stock, ...) passed on.
 * Otherwise it is a plain add-to-cart button (EcomAction).
 */
class AddToCartAction extends EcomAction {
	use RendersLibraryAsset;

	public function render( array $props ): string {
		$reference = $this->element['properties'] ?? array();

		if ( empty( $reference['assetId'] ) ) {
			return parent::render( $props );
		}

		$parent_id    = $this->element['parentId'] ?? '';
		$parent_state = $props['elements'][ $parent_id ]['properties']['state'] ?? '';
		$options      = $props['options'] ?? array();

		if ( is_string( $parent_state ) && '' !== $parent_state ) {
			$options['state'] = $parent_state;
		}

		return $this->render_library_asset( $reference, $options );
	}
}
