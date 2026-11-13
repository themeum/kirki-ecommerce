<?php
/** Populates a product gallery asset with the current product's media. */
namespace Kirki\EcommerceElements\TemplatePopulators;

defined( 'ABSPATH' ) || exit;

class ProductGalleryTemplate {
	/**
	 * Populate only the product gallery asset when product data is available.
	 *
	 * @param array $template Accepted asset template.
	 * @param string $asset_id Library asset ID.
	 * @param mixed $product Current product, if available.
	 * @return array Prepared template, or the original for other assets.
	 */
	public static function populate_if_supported( array $template, string $asset_id, $product ): array {
		if ( 'product-gallery' !== $asset_id || ! is_array( $product ) ) {
			return $template;
		}

		return self::populate( $template, $product );
	}

	/**
	 * Replace the preset thumbnail with one block per product or variant image.
	 * The first thumbnail supplies the styles for any additional blocks.
	 *
	 * @param array $template Gallery template with a thumbnail and main image.
	 * @param array $product Current product and its media and variants.
	 * @return array Gallery template populated with the product's images.
	 */
	public static function populate( array $template, array $product ): array {
		$images = array();
		foreach ( $product['media'] ?? array() as $image ) {
			if ( ! empty( $image['id'] ) && ! empty( $image['url'] ) ) {
				$images[ (int) $image['id'] ] = $image;
			}
		}
		foreach ( $product['variants'] ?? array() as $variant ) {
			$image = $variant['media'] ?? null;
			if ( ! empty( $image['id'] ) && ! empty( $image['url'] ) && ! isset( $images[ (int) $image['id'] ] ) ) {
				$images[ (int) $image['id'] ] = $image;
			}
		}
		$images = array_values( $images );
		if ( ! $images || empty( $template['blocks'] ) ) {
			return $template;
		}

		$blocks = &$template['blocks'];
		$gallery_id = null;
		$strip_id = null;
		$main_image_id = null;
		foreach ( $blocks as $id => $block ) {
			$type = $block['properties']['type'] ?? '';
			if ( 'kirki-ecom-items' === ( $block['name'] ?? '' ) && 'gallery' === $type ) {
				$gallery_id = $id;
			}
			if ( 'kirki-ecom-items' === ( $block['name'] ?? '' ) && 'product-images' === $type ) {
				$strip_id = $id;
			}
			if ( 'kirki-ecom-meta' === ( $block['name'] ?? '' ) && 'gallery-main-product-image' === $type ) {
				foreach ( $block['children'] ?? array() as $child_id ) {
					if ( 'image' === ( $blocks[ $child_id ]['name'] ?? '' ) ) {
						$main_image_id = $child_id;
						break;
					}
				}
			}
		}
		if ( ! $gallery_id || ! $strip_id || ! $main_image_id || empty( $blocks[ $strip_id ]['children'] ) ) {
			return $template;
		}

		$selected_id = 0;
		foreach ( $product['variants'] ?? array() as $variant ) {
			if ( (int) ( $variant['id'] ?? 0 ) === (int) ( $product['selected_variant_id'] ?? 0 ) ) {
				$selected_id = (int) ( $variant['media']['id'] ?? 0 );
				break;
			}
		}
		$selected_index = 0;
		foreach ( $images as $index => $image ) {
			if ( (int) $image['id'] === $selected_id ) {
				$selected_index = $index;
				break;
			}
		}

		$original_ids = $blocks[ $strip_id ]['children'];
		$prototype = $blocks[ $original_ids[0] ];
		$prototype_image_id = $prototype['children'][0] ?? null;
		if ( ! $prototype_image_id || 'image' !== ( $blocks[ $prototype_image_id ]['name'] ?? '' ) ) {
			return $template;
		}
		$prototype_image = $blocks[ $prototype_image_id ];
		$blocks[ $strip_id ]['children'] = array();
		foreach ( $images as $index => $image ) {
			$alt = ! empty( $image['alt'] ) ? (string) $image['alt'] : (string) ( $product['title'] ?? '' );
			if ( isset( $original_ids[ $index ] ) && isset( $blocks[ $original_ids[ $index ] ]['children'][0] ) ) {
				$item_id = $original_ids[ $index ];
				$image_id = $blocks[ $item_id ]['children'][0];
			} else {
				$item_id = wp_unique_id( 'k-ecom-gallery-' );
				$image_id = wp_unique_id( 'k-ecom-gallery-' );
				$blocks[ $item_id ] = $prototype;
				$blocks[ $item_id ]['id'] = $item_id;
				$blocks[ $item_id ]['children'] = array( $image_id );
				$blocks[ $image_id ] = $prototype_image;
				$blocks[ $image_id ]['id'] = $image_id;
				$blocks[ $image_id ]['parentId'] = $item_id;
			}
			$blocks[ $item_id ]['customTitle'] = 'Thumbnail ' . ( $index + 1 );
			$blocks[ $item_id ]['properties']['attributes'] = array(
				'role'                => 'button',
				'tabindex'            => '0',
				'aria-label'          => sprintf( __( 'Show product image %d', 'kirki' ), $index + 1 ),
				'aria-pressed'        => $index === $selected_index ? 'true' : 'false',
				'data-ecom-media-id'  => (string) $image['id'],
				'data-ecom-image-url' => esc_url_raw( (string) $image['url'] ),
			);
			$blocks[ $image_id ]['properties']['attributes']['src'] = esc_url_raw( (string) ( $image['thumb'] ?? $image['url'] ) );
			$blocks[ $image_id ]['properties']['attributes']['alt'] = $alt;
			$blocks[ $strip_id ]['children'][] = $item_id;
		}
		foreach ( array_slice( $original_ids, count( $images ) ) as $unused_id ) {
			foreach ( $blocks[ $unused_id ]['children'] ?? array() as $child_id ) {
				unset( $blocks[ $child_id ] );
			}
			unset( $blocks[ $unused_id ] );
		}

		$selected = $images[ $selected_index ];
		$blocks[ $main_image_id ]['properties']['attributes']['src'] = esc_url_raw( (string) $selected['url'] );
		$blocks[ $main_image_id ]['properties']['attributes']['alt'] = ! empty( $selected['alt'] )
			? (string) $selected['alt']
			: (string) ( $product['title'] ?? '' );
		$blocks[ $main_image_id ]['properties']['attributes']['data-ecom-main-image'] = '';
		$blocks[ $gallery_id ]['properties']['attributes']['data-ecom-active-image'] = (string) $selected_index;

		return $template;
	}
}
