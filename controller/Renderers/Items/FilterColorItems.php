<?php
/** Color swatch filter: the values of a color attribute. */
namespace Kirki\EcommerceElements\Renderers\Items;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Same options as a list; FilterAction paints each swatch with the option's color. */
class FilterColorItems extends FilterListItems {}
