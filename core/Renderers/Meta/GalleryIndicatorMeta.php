<?php
/** Gallery indicator: kirki-ecom-meta with type "gallery-indicator". */
namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Item\ProductImageItem;
use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;
use Kirki\EcommerceElements\Renderers\Traits\ReadsGallerySettings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GalleryIndicatorMeta extends EcomMeta {
	use ReadsGallerySettings;

	private const NONE    = 'none';
	private const COUNTER = 'counter';

	public function render( array $props ): string {
		$settings = $this->gallery_settings( $props['elements'] ?? array() );
		$icon     = (string) ( $settings['indicatorIconName'] ?? '' );

		if ( self::NONE === $icon ) {
			return '';
		}

		$html  = parent::render( $props );
		$count = $this->image_count( $props['options'] ?? array() );

		if ( 0 === $count ) {
			return $html;
		}

		return self::COUNTER === $icon
			? $this->replace_inner_html( $html, $this->counter_markup( $html, $count ) )
			: $this->replace_inner_html( $html, $this->dots_markup( $html, $count ) );
	}

	/** How many images the gallery shows, 0 without a product. */
	private function image_count( array $options ): int {
		$product = $options['kirki_ecommerce_product'] ?? null;

		return is_array( $product ) ? count( ProductImageItem::images( $product ) ) : 0;
	}

	private function dots_markup( string $html, int $count ): string {
		$icon = $this->inner_html( $html );
		if ( '' === $icon ) {
			return '';
		}

		$dots = '';
		for ( $index = 0; $index < $count; $index++ ) {
			$dots .= sprintf(
				'<span data-ecom-indicator-dot="%d" style="display:inline-flex;opacity:%s;">%s</span>',
				$index,
				0 === $index ? '1' : '0.5',
				$icon
			);
		}

		return $dots;
	}


	private function counter_markup( string $html, int $count ): string {
		$counter = $this->inner_html( $html );
		$text    = sprintf( '<span data-ecom-indicator-current="1">1</span>/%d', $count );

		return '' === $counter ? $text : $this->replace_inner_html( $counter, $text );
	}

	private function inner_html( string $html ): string {
		$open  = strpos( $html, '>' );
		$close = strrpos( $html, '</' );

		if ( false === $open || false === $close || $close < $open ) {
			return '';
		}

		return substr( $html, $open + 1, $close - $open - 1 );
	}

	private function replace_inner_html( string $html, string $inner ): string {
		$open  = strpos( $html, '>' );
		$close = strrpos( $html, '</' );

		if ( false === $open || false === $close || $close < $open ) {
			return $html . $inner;
		}

		return substr( $html, 0, $open + 1 ) . $inner . substr( $html, $close );
	}
}