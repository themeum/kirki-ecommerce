<?php
/** Populates accepted assets used inside a product collection item. */
namespace Kirki\EcommerceElements\TemplatePopulators;

use Kirki\EcommerceElements\Renderers\States\AddToCartStateRenderer;
use Kirki\EcommerceElements\Renderers\States\QuantityStepperStateRenderer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ProductDetailsTemplatePopulator {
	/** Populate selectors and render each supported product asset state. */
	public function render( array $reference, array $template, array $options, callable $render_template ): string {
		$template = VariantSelectorTemplate::populate_if_supported(
			$template,
			(string) ( $reference['assetId'] ?? '' ),
			$options['kirki_ecommerce_attribute'] ?? null
		);

		if ( AddToCartStateRenderer::supports( $reference, $template, $options ) ) {
			return ( new AddToCartStateRenderer() )->render(
				$options,
				function ( array $state_options ) use ( $template, $render_template ): string {
					return $render_template( $template, $state_options );
				}
			);
		}

		if ( QuantityStepperStateRenderer::supports( $reference, $template, $options ) ) {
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
