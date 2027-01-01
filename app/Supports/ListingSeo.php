<?php

namespace Kirki\Ecommerce\App\Supports;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\ListingTypes;
use Kirki\Ecommerce\Framework\Route;

use function Kirki\Ecommerce\Framework\view_data;

/**
 * Resolves the SEO and social values of a category, brand or collection page.
 *
 * Uses the same keys as ProductSeo, so the head hooks print both in the same way.
 *
 * @since 1.2.0
 */
class ListingSeo
{
    /**
     * Resolve the SEO data of the listing page being rendered.
     *
     * @since 1.2.0
     *
     * @return array<string, mixed>|null The resolved data, or null outside a listing page or when the output is switched off.
     */
    public static function current()
    {
        $listing = static::current_listing();

        if ($listing === null || !ProductSeo::is_enabled()) {
            return null;
        }

        $data = view_data();
        $page = $data['products']->get_current_page();
        $seo_description = ProductSeo::plain_text($listing['seo_description']);
        $description = $seo_description !== '' ? $seo_description : ProductSeo::plain_text($listing['description']);
        $title = $listing['seo_title'] !== '' ? $listing['seo_title'] : $listing['name'];

        return [
            'description' => $description,
            'keywords' => [],
            'url' => $page > 1 ? add_query_arg('current_page', $page, $listing['url']) : $listing['url'],
            'site_name' => get_bloginfo('name'),
            'locale' => get_locale(),
            'og_type' => 'website',
            'og_title' => $title,
            'og_description' => $description,
            'image' => [
                'url' => (string) ($listing['image']['url'] ?? ''),
                'width' => (int) ($listing['image']['width'] ?? 0),
                'height' => (int) ($listing['image']['height'] ?? 0),
            ],
            'offers' => ['items' => []],
            'indexable' => !$data['is_empty'],
        ];
    }

    /**
     * Get the document title of the listing page being rendered.
     *
     * @since 1.2.0
     *
     * @return string|null Null outside a listing page.
     */
    public static function document_title()
    {
        $listing = static::current_listing();

        if ($listing === null) {
            return null;
        }

        return $listing['seo_title'] !== '' ? $listing['seo_title'] : $listing['name'] . ' - ' . get_bloginfo('name');
    }

    /**
     * Get the listing of the page being rendered.
     *
     * @since 1.2.0
     *
     * @return array<string, mixed>|null Null outside a listing page.
     */
    protected static function current_listing()
    {
        foreach (ListingTypes::get_constant_values() as $type) {
            if (Route::is("listing.{$type}")) {
                return view_data()['listing'] ?? null;
            }
        }

        return null;
    }
}
