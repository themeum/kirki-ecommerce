<?php
/** Populates accepted assets used inside a product collection item. */
namespace Kirki\EcommerceElements\TemplatePopulators;

use Kirki\EcommerceElements\Renderers\ProductDetails\AddToCartStateRenderer;
use Kirki\EcommerceElements\Renderers\ProductDetails\QuantityStepperStateRenderer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ProductDetailsTemplatePopulator {
	/**
	 * Populate product-specific assets, then render their supported states.
	 *
	 * @param array    $reference       Library asset identifiers, including assetId.
	 * @param array    $template        Accepted asset template.
	 * @param array    $options         Product and attribute render context.
	 * @param callable $render_template Renders the prepared template with its options.
	 * @return string Rendered asset markup.
	 */
	public function render( array $reference, array $template, array $options, callable $render_template ): string {
		$template = VariantSelectorTemplate::populate_if_supported(
			$template,
			(string) ( $reference['assetId'] ?? '' ),
			$options['kirki_ecommerce_attribute'] ?? null
		);
		$template = ProductGalleryTemplate::populate_if_supported(
			$template,
			(string) ( $reference['assetId'] ?? '' ),
			$options['kirki_ecommerce_product'] ?? null
		);

		if ( AddToCartStateRenderer::can_render( $reference, $template, $options ) ) {
			return ( new AddToCartStateRenderer() )->render(
				$options,
				function ( array $state_options ) use ( $template, $render_template ): string {
					return $render_template( $template, $state_options );
				}
			);
		}

		if ( QuantityStepperStateRenderer::can_render( $reference, $template, $options ) ) {
			return ( new QuantityStepperStateRenderer() )->render(
				$options,
				function ( array $state_options ) use ( $template, $render_template ): string {
					return $render_template( $template, $state_options );
				}
			);
		}

		return $render_template( $template, $options );
	}
}
