<?php

/** Renders global assets: hidden in the footer, and with live data for the API. */

namespace Kirki\EcommerceElements\GlobalAssets;

use Kirki\EcommerceElements\Renderers\Instance\InstanceFactory;

defined('ABSPATH') || exit;

/**
 * The flow:
 *
 * 1. While the page renders, a button that can open a global asset calls GlobalAssetRegistry::use().
 * 2. On wp_footer, print_footer() renders each used asset once, hidden:
 *
 *      <div kirki-ecom-global-assets>
 *        <div kirki-ecom-global-asset="floating-cart" hidden>...the asset...</div>
 *      </div>
 *
 *    It uses the asset's "loading" state when it has one, so the shopper sees that while the
 *    real content loads.
 * 3. After a click, the preview script calls GET /global-assets/{asset}. GlobalAssetController
 *    calls render() with the live data, and the script puts the returned HTML in the container.
 */
class GlobalAssetRenderer
{
    /** State shown in the footer copy until the live content arrives. Falls back to the first state. */
    protected const FOOTER_STATE = 'loading';

    public static function hook()
    {
        add_action('wp_footer', [new self(), 'print_footer']);
    }

    /** wp_footer: every global asset used on this page, hidden. */
    public function print_footer()
    {
        $html = '';

        // used() is read again on every pass: a global asset can use another one while it renders,
        // e.g. a view-cart button opening the floating cart.
        for ($index = 0; $index < count(GlobalAssetRegistry::used()); $index++) {
            $asset_id = GlobalAssetRegistry::used()[$index];
            $asset    = $this->render($asset_id, ['assetState' => static::FOOTER_STATE]);

            $html .= sprintf('<div kirki-ecom-global-asset="%s" hidden>%s</div>', esc_attr($asset_id), $asset);
        }

        if ('' === $html) {
            return;
        }

        echo '<div kirki-ecom-global-assets>' . $html . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rendered by Kirki.
    }

    /**
     * The accepted asset rendered with its styles.
     *
     * @param array $options Render options: assetState, and data such as kirki_ecommerce_cart or kirki_ecommerce_product.
     */
    public function render(string $asset_id, array $options): string
    {
        $instance = InstanceFactory::make(['properties' => GlobalAssetRegistry::reference($asset_id)]);

        return $instance->render_asset($options);
    }
}
