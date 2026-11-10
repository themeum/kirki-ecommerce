<?php
/** Lets a renderer show an accepted library asset instead of the element's own markup. */
namespace Kirki\EcommerceElements\Renderers\Traits;

use Kirki\App\LibraryAssets\LibraryAssetService;
use Kirki\HelperFunctions;
use Kirki\EcommerceElements\VariantSelectorTemplate;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the accepted template of a library asset, so edits to the asset reach every page.
 * Used by actions that show a library asset instead of their own markup (AddToCartAction).
 */
trait RendersLibraryAsset {
	/**
	 * @param array $reference library, sourceId, assetId, assetVariantId.
	 * @param array $options   Render options passed to the template (e.g. state).
	 * @return string '' when the asset is not accepted.
	 */
	protected function render_library_asset( array $reference, array $options ): string {
		try {
			$asset    = ( new LibraryAssetService() )->template(
				(string) ( $reference['library'] ?? 'ecommerce' ),
				(string) ( $reference['sourceId'] ?? '' ),
				(string) ( $reference['assetId'] ?? '' )
			);
			$template = $this->selected_template( $asset, (string) ( $reference['assetVariantId'] ?? '' ) );
			if ( in_array( $reference['assetId'] ?? '', array( 'variant-color', 'variant-list' ), true ) ) {
				$attribute = $options['kirki_ecommerce_attribute'] ?? array();
				if ( is_array( $attribute ) ) {
					$template = VariantSelectorTemplate::populate( $template, $attribute );
				}
			}

			if ( ! empty( $template['blocks'] ) && ! empty( $template['root'] ) ) {
				if (
					'add-to-cart' === ( $reference['assetId'] ?? '' )
					&& 'states' === ( $template['blocks'][ $template['root'] ]['name'] ?? '' )
					&& ! empty( $options['kirki_ecommerce_product'] )
				) {
					return $this->render_add_to_cart_states( $template, $options );
				}

				return $this->render_template( $template, $options );
			}
		} catch ( \Throwable $error ) {
			// Do not invent a visual fallback when the accepted asset is unavailable.
		}

		return '';
	}

	private function render_add_to_cart_states( array $template, array $options ): string {
		$product    = $options['kirki_ecommerce_product'];
		$status     = $product['selected_variant_status'] ?? $product['availability_status'] ?? '';
		$active     = in_array( $status, array( 'in_stock', 'low_stock' ), true ) ? 'in-stock' : 'out-of-stock';
		$variants   = esc_attr( wp_json_encode( $product['variants'] ?? array() ) );
		$variant_id = (int) ( $product['selected_variant_id'] ?? 0 );
		$html       = '<div data-ecom-add-to-cart data-product-variants="' . $variants . '" data-selected-variant-id="' . $variant_id . '">';

		foreach ( array( 'in-stock', 'out-of-stock' ) as $state ) {
			$options['assetState'] = $state;
			$hidden = $state === $active ? '' : ' style="display:none"';
			$html  .= '<div data-ecom-stock-state="' . esc_attr( $state ) . '"' . $hidden . '>';
			$html  .= $this->render_template( $template, $options );
			$html  .= '</div>';
		}

		return $html . '</div>';
	}

	private function render_template( array $template, array $options ): string {
		return HelperFunctions::get_html_using_preview_script(
			array(
				'blocks'                 => $template['blocks'],
				'style_blocks'           => $template['styles'] ?? array(),
				'root'                   => $template['root'],
				'options'                => $options,
				'get_style'              => true,
				'should_take_app_script' => false,
			)
		);
	}

	private function selected_template( array $asset, string $variant_id ) {
		if ( '' === $variant_id || $variant_id === ( $asset['asset_variant_id'] ?? '' ) ) {
			return $asset['template'] ?? array();
		}

		foreach ( $asset['template']['variants'] ?? array() as $variant ) {
			if ( $variant_id === ( $variant['id'] ?? '' ) ) {
				return $variant['template'] ?? array();
			}
		}

		return $asset['template'] ?? array();
	}
}
