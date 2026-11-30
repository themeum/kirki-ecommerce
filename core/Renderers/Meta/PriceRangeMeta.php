<?php
/** Picked minimum (price-min) or maximum (price-max) of the price filter. */
namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\Ecommerce\App\Managers\MoneyManager;
use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;
use WP_HTML_Tag_Processor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Formatted with the store currency. filter.js updates the text while the slider moves,
 * using data-currency-format ("$%s").
 */
class PriceRangeMeta extends EcomMeta {
	public function render( array $props ): string {
		$tags = new WP_HTML_Tag_Processor( parent::render( $props ) );
		$tags->next_tag();
		$tags->set_attribute( 'data-currency-format', self::format( '%s' ) );

		return $tags->get_updated_html();
	}

	protected function value( array $options ): ?string {
		$price = $options['ecom_filter_option'] ?? null;
		if ( ! is_array( $price ) || ! isset( $price['value'] ) ) {
			return null;
		}

		return self::format( (string) $price['value'][ 'price-max' === $this->type ? 1 : 0 ] );
	}

	/**
	 * @param string $amount A number, or '%s' to get the format itself.
	 */
	public static function format( string $amount ): string {
		if ( ! class_exists( MoneyManager::class ) ) {
			return $amount;
		}

		$code = MoneyManager::from_minor( 0 )->getCurrency()->getCurrencyCode();

		return MoneyManager::get_currency_symbol( $code ) . $amount;
	}
}
