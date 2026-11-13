<?php
/** Lets a renderer show an accepted library asset instead of the element's own markup. */
namespace Kirki\EcommerceElements\Renderers\Traits;

use Kirki\App\LibraryAssets\LibraryAssetService;
use Kirki\HelperFunctions;
use Kirki\EcommerceElements\TemplatePopulators\TemplatePopulator;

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

			if ( ! empty( $template['blocks'] ) && ! empty( $template['root'] ) ) {
				if ( TemplatePopulator::handles_product_asset( $reference, $options ) ) {
					return ( new TemplatePopulator() )->render(
						$reference,
						$template,
						$options,
						function ( array $prepared_template, array $render_options ): string {
							return $this->render_template( $prepared_template, $render_options );
						}
					);
				}

				return $this->render_template( $template, $options );
			}
		} catch ( \Throwable $error ) {
			// Do not invent a visual fallback when the accepted asset is unavailable.
		}

		return '';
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
