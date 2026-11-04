<?php
/** Frontend rendering for ecommerce elements. */
namespace Kirki\EcommerceElements;

use Kirki\App\LibraryAssets\LibraryAssetService;
use Kirki\HelperFunctions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ElementGenerator {
	private $props;

	public function __construct( $props ) {
		$this->props = $props;
	}

	public function generate( $html ) {
		$element    = $this->props['element'] ?? array();
		$properties = $element['properties'] ?? array();
		if ( in_array( $element['name'] ?? '', array( 'instance', 'states' ), true ) && 'ecommerce' === ( $properties['library'] ?? '' ) && ! empty( $properties['assetId'] ) ) {
			return $this->render_add_to_cart();
		}
		switch ( $element['name'] ?? '' ) {
			case 'kirki-ecom-action':
				return call_user_func( $this->props['generate_element'], $element, $this->props['options'] );
			case 'kirki-add-to-cart':
				return $this->render_add_to_cart();
			default:
				return $html;
		}
	}

	private function render_add_to_cart() {
		$reference = $this->props['element']['properties'] ?? array();
		$parent_id = $this->props['element']['parentId'] ?? '';
		$parent_state = $this->props['elements'][ $parent_id ]['properties']['state'] ?? '';
		$options = $this->props['options'] ?? array();
		if ( is_string( $parent_state ) && '' !== $parent_state ) {
			$options['state'] = $parent_state;
		}

		try {
			$asset = ( new LibraryAssetService() )->template(
				(string) ( $reference['library'] ?? 'ecommerce' ),
				(string) ( $reference['sourceId'] ?? '' ),
				(string) ( $reference['assetId'] ?? '' )
			);
			$template = $this->selected_template( $asset, $reference['assetVariantId'] ?? '' );

			if ( ! empty( $template['blocks'] ) && ! empty( $template['root'] ) ) {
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
		} catch ( \Throwable $error ) {
			// Do not invent a visual fallback when the accepted asset is unavailable.
		}

		return '';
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
