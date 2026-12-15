<?php

/** Lets a renderer show an accepted library asset instead of the element's own markup. */

namespace Kirki\EcommerceElements\Renderers\Traits;

use Kirki\App\LibraryAssets\LibraryAssetService;
use Kirki\Frontend\Preview\DataHelper;
use Kirki\HelperFunctions;

defined('ABSPATH') || exit;

/**
 * Renders the accepted template of a library asset, so edits to the asset reach every page.
 * Used by library instances (EcomInstance) and by elements that show a library asset instead of
 * their own markup (AddToCartAction, FilterItem, VariantsItems). The ecom elements inside the
 * template fill in their data from $options.
 */
trait RendersLibraryAsset
{
    /**
     * @param array $reference library, sourceId, assetId, assetVariantId.
     * @param array $options   Render options passed to the template (e.g. state).
     * @return string '' when the asset is not accepted.
     */
    protected function render_library_asset(array $reference, array $options): string
    {
        $template = $this->library_asset_template($reference);
        if (!empty($template['blocks']) && !empty($template['root'])) {
            try {
                return $this->render_template($template, $options);
            } catch (\Throwable $error) {
                // Do not invent a visual fallback when the accepted asset is unavailable.
            }
        }

        return '';
    }

    /** The selected variant of the accepted asset, or an empty array when unavailable. */
    protected function library_asset_template(array $reference): array
    {
        try {
            $asset    = (new LibraryAssetService())->template(
                (string) ($reference['library'] ?? 'ecommerce'),
                (string) ($reference['sourceId'] ?? ''),
                (string) ($reference['assetId'] ?? '')
            );
            $template = $this->selected_template($asset, (string) ($reference['assetVariantId'] ?? ''));


            $data_helper = new DataHelper();
            $data_helper->rec_update_data_id_to_new_id($template['blocks'], $template['styles'], $template['root'], null);

            $template['blocks'] = $data_helper->temp_data;
            $template['styles'] = $data_helper->temp_styles;
            $template['root'] = isset($data_helper->temp_ids[$template['root']]) ? $data_helper->temp_ids[$template['root']] : false;

            return is_array($template) ? $template : [];
        } catch (\Throwable $error) {
            // Do not invent a visual fallback when the accepted asset is unavailable.
        }

        return [];
    }

    protected function render_template(array $template, array $options): string
    {
        return HelperFunctions::get_html_using_preview_script(
            [
                'blocks'                 => $template['blocks'],
                'style_blocks'           => $template['styles'] ?? [],
                'root'                   => $template['root'],
                'options'                => $options,
                'get_style'              => true,
                'should_take_app_script' => false,
            ]
        );
    }

    protected function selected_template(array $asset, string $variant_id)
    {
        if ('' === $variant_id || $variant_id === ($asset['asset_variant_id'] ?? '')) {
            return $asset['template'] ?? [];
        }

        foreach ($asset['template']['variants'] ?? [] as $variant) {
            if ($variant_id === ($variant['id'] ?? '')) {
                return $variant['template'] ?? [];
            }
        }

        return $asset['template'] ?? [];
    }
}
