<?php
/** Trigger for a shop page's filter sidebar. */
namespace Kirki\EcommerceElements\Renderers\Actions;

use Kirki\App\Supports\Facades\GlobalData;
use Kirki\EcommerceElements\Asset;
use Kirki\EcommerceElements\Renderers\Actions\Base\EcomAction;
use Kirki\HelperFunctions;
use WP_HTML_Tag_Processor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FilterButtonAction extends EcomAction {
	private $elements = array();
	private $targets = array();

	public function render( array $props ): string {
		$this->elements = $props['elements'] ?? array();
		$properties     = $this->element['properties'] ?? array();
		$this->targets  = array_keys( $properties['interactions']['elementAsTrigger']['click']['custom'][0]['data'] ?? array() );
		$html           = parent::render( $props );
		if ( Asset::is_library_preview() ) {
			return $html;
		}

		$options = $props['options'] ?? array();
		$templates = '';
		foreach ( $this->targets as $id ) {
			$panel = $this->elements[ $id ] ?? array();
			if ( empty( $panel['children'] ) || ! in_array( $panel['parentId'] ?? '', $this->targets, true ) ) {
				continue;
			}

			// The authored drawer frame can be hidden on the page. Render its panel separately
			// so the trigger can use the original header, close icon and filter spacing.
			$blocks = $this->elements;
			unset( $blocks[ $id ]['hide'] );
			$templates .= '<template data-filter-drawer-design>' . HelperFunctions::get_html_using_preview_script(
				array(
					'blocks'                 => $blocks,
					'style_blocks'           => $props['style_blocks'] ?? array(),
					'root'                   => $id,
					'options'                => $options,
					'get_initial_script'     => false,
					'should_take_app_script' => false,
				)
			) . '</template>';
			break;
		}

		if ( 'view-result' === ( $properties['settings']['apply'] ?? '' ) ) {
			$preset = json_decode( file_get_contents( KIRKI_ECOM_ELEMENTS_PATH . 'assets/prebuilts/filters/panel/elements/apply-button.json' ), true );
			if ( ! empty( $preset['root'] ) ) {
				$templates .= '<template data-filter-drawer-results>' . HelperFunctions::rec_update_data_id_then_return_new_html(
					$preset['blocks'],
					$preset['styles'],
					$preset['root'],
					$options
				) . '</template>';
			}
		}

		return '' === $templates ? $html : $html . '<template data-filter-drawer-assets>' . $templates . '</template>';
	}

	protected function decorate( WP_HTML_Tag_Processor $tags, array $options ) {
		$tags->set_attribute( 'type', 'button' );
		$properties = $this->element['properties'] ?? array();
		$settings   = $properties['settings'] ?? array();
		$targets    = $this->targets;
		$position   = $settings['position'] ?? 'left';
		$position   = is_array( $position ) ? ( $position['x'] ?? 'left' ) : $position;
		$show_on    = $settings['navButtonViewPort'] ?? '';
		if ( '' === $show_on ) {
			$show_on = $targets && isset( GlobalData::get_view_port_list()['tablet'] ) ? 'tablet' : 'md';
		}

		if ( false === ( $settings['enabled'] ?? true ) ) {
			$tags->set_attribute( 'disabled', true );
		}
		if ( Asset::is_library_preview() ) {
			return;
		}

		// The existing storefront preset uses a designed close control with Kirki interactions.
		foreach ( $this->elements as $id => $element ) {
			if ( 'Close Button' !== ( $element['customTitle'] ?? '' ) ) {
				continue;
			}
			$close_targets = array_keys( $element['properties']['interactions']['elementAsTrigger']['click']['custom'][0]['data'] ?? array() );
			if ( $targets && ! array_diff( $targets, $close_targets ) ) {
				$tags->set_attribute( 'data-filter-drawer-close-id', $id );
				break;
			}
		}

		$tags->set_attribute( 'aria-haspopup', 'dialog' );
		$tags->set_attribute( 'aria-expanded', 'false' );
		$tags->set_attribute( 'data-filter-show-on', sanitize_text_field( (string) $show_on ) );
		$tags->set_attribute( 'data-filter-drawer-targets', wp_json_encode( $targets ) );
		$tags->set_attribute( 'data-filter-drawer-settings', wp_json_encode(
			array(
				'position'            => 'right' === $position ? 'right' : 'left',
				'apply'               => 'view-result' === ( $settings['apply'] ?? '' ) ? 'view-result' : 'instant',
				'closeOnClickOutside' => $settings['closeOnClickOutside'] ?? true,
				'closeButton'         => $settings['closeButton'] ?? true,
				'overlayBackground'   => $settings['overlayBackground'] ?? true,
				'title'               => __( 'Filters', 'kirki-ecommerce' ),
				'closeLabel'          => __( 'Close filters', 'kirki-ecommerce' ),
			)
		) );
	}
}
