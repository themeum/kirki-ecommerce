<?php
/** View-cart action: links to the cart page and can open a global asset instead. */
namespace Kirki\EcommerceElements\Renderers\Actions;

use Kirki\EcommerceElements\Renderers\Traits\OpensGlobalAssets;
use WP_HTML_Tag_Processor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * ViewCartSettings stores settings.show, the global asset to open, e.g. 'floating-cart'. The editor
 * shows the floating cart as picked when nothing is saved, so that is the default here too.
 * The button gets data-ecom-show and keeps href to the cart page (LinkAction) for when the
 * asset is not available, e.g. the button sits inside that same asset.
 */
class ViewCartAction extends LinkAction {
	use OpensGlobalAssets;

	private const DEFAULT_SHOW = 'floating-cart';

	protected function decorate( WP_HTML_Tag_Processor $tags, array $options ) {
		parent::decorate( $tags, $options );

		if ( ! isset( $this->element['properties']['settings']['show'] ) ) {
			$this->element['properties']['settings']['show'] = self::DEFAULT_SHOW;
		}

		$this->add_global_assets( $tags, array( 'show' ) );
	}
}
