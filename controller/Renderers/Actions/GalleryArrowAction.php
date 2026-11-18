<?php
/** Gallery arrows: kirki-ecom-action with type "previous-image" or "next-image". */
namespace Kirki\EcommerceElements\Renderers\Actions;

use Kirki\EcommerceElements\Renderers\Actions\Base\EcomAction;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GalleryArrowAction extends EcomAction {
	private const ITEMS_ELEMENT = 'kirki-ecom-items';
	private const GALLERY_TYPE  = 'gallery';
	private const NONE          = 'none';

	public function render( array $props ): string {
		$elements = $props['elements'] ?? array();
		$chosen   = $this->chosen_icon( $elements );

		if ( self::NONE === $chosen ) {
			return '';
		}

		$samples = $this->samples( $elements );

		if ( '' !== $chosen && isset( $samples[ $chosen ] ) ) {
			return $samples[ $chosen ] === ( $this->element['id'] ?? '' ) ? parent::render( $props ) : '';
		}

		return $this->is_first_sample( $elements ) ? parent::render( $props ) : '';
	}

	private function chosen_icon( array $elements ): string {
		$id = (string) ( $this->element['parentId'] ?? '' );

		while ( '' !== $id && isset( $elements[ $id ] ) ) {
			$element = $elements[ $id ];

			if ( self::ITEMS_ELEMENT === ( $element['name'] ?? '' )
				&& self::GALLERY_TYPE === ( $element['properties']['type'] ?? '' ) ) {
				return (string) ( $element['properties']['settings']['arrowIconName'] ?? '' );
			}

			$id = (string) ( $element['parentId'] ?? '' );
		}

		return '';
	}

	private function samples( array $elements ): array {
		$samples = array();

		foreach ( $this->siblings( $elements ) as $sibling ) {
			$icon = (string) ( $sibling['properties']['settings']['arrowIcon'] ?? '' );
			if ( '' !== $icon && ! isset( $samples[ $icon ] ) ) {
				$samples[ $icon ] = (string) ( $sibling['id'] ?? '' );
			}
		}

		return $samples;
	}

	private function is_first_sample( array $elements ): bool {
		foreach ( $this->siblings( $elements ) as $sibling ) {
			return ( $sibling['id'] ?? '' ) === ( $this->element['id'] ?? '' );
		}

		return true;
	}

	private function siblings( array $elements ): array {
		$parent_id = (string) ( $this->element['parentId'] ?? '' );
		$siblings  = array();

		foreach ( $elements[ $parent_id ]['children'] ?? array() as $child_id ) {
			$child = $elements[ $child_id ] ?? array();
			if ( ( $child['name'] ?? '' ) === ( $this->element['name'] ?? '' )
				&& ( $child['properties']['type'] ?? '' ) === $this->type ) {
				$siblings[] = $child;
			}
		}

		return $siblings;
	}
}