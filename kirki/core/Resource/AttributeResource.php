<?php

/** Product attributes (color, size, ...) from the kirki-ecommerce plugin. */

namespace Kirki\EcommerceElements\Resource;

use Kirki\Ecommerce\App\DTO\Attribute\AttributeListFilterDTO;
use Kirki\Ecommerce\App\Models\Product;
use Kirki\Ecommerce\App\Resources\AttributeResource as EcommerceAttributeResource;
use Kirki\Ecommerce\App\Services\AttributeService;

use function Kirki\Ecommerce\Framework\app;

defined('ABSPATH') || exit;

/**
 * The store's attributes, for the filter wrappers (one filter per attribute) and their options.
 *
 * @phpstan-type Attribute array{
 *     id: int,                        // e.g. 1
 *     name: string,                   // e.g. 'Color'
 *     slug: string,                   // e.g. 'color'; also the filter key, ?filter[color]=5
 *     type: string,                   // 'color' or a list type, e.g. 'select'
 *     values: list<array{
 *         id: int,
 *         value: string,              // e.g. 'Red' (not stripped here; values() strips it)
 *         color?: string|null,        // e.g. '#FF0000'
 *         media?: mixed,
 *     }>,
 * }
 *
 * @phpstan-type AttributeValueOption array{
 *     id: string,                     // value id as a string, e.g. '5' (filter option ids are strings)
 *     value: string,                  // e.g. 'Red'
 *     color: string,                  // e.g. '#FF0000'; '' when none
 *     count: int,                     // published products with this value
 * }
 */
class AttributeResource
{
    /**
     * Every attribute with its values (AttributeService + the plugin's AttributeResource), cached per
     * request: the product collection's filters() runs for every collection option list.
     *
     * @return list<Attribute>
     */
    public static function all(): array
    {
        static $attributes = null;

        if (null === $attributes) {
            $attributes = [];

            if (class_exists(AttributeService::class)) {
                $rows = EcommerceAttributeResource::collection(
                    app(AttributeService::class)->all(
                        AttributeListFilterDTO::from_array(
                            [
                                'sort_by'    => 'id',
                                'sort_order' => 'asc',
                            ]
                        )
                    )
                );

                // Resources serialize recursively (values are resources too).
                foreach ((array) json_decode(wp_json_encode($rows), true) as $attribute) {
                    $attributes[] = [
                        'id'     => (int) $attribute['id'],
                        'name'   => wp_strip_all_tags((string) $attribute['name']),
                        'slug'   => sanitize_key((string) $attribute['slug']),
                        'type'   => (string) $attribute['type'],
                        'values' => (array) ($attribute['values'] ?? []),
                    ];
                }
            }
        }

        return $attributes;
    }

    /**
     * Ids of the attributes that have a value on a published product. Uses the product's
     * attribute_values, the same link as the filter option counts (ProductService attribute_value_ids).
     * Two queries (product ids, then their values eager loaded), cached per request.
     *
     * @return list<int>
     */
    public static function used_ids(): array
    {
        static $ids = null;

        if (null === $ids) {
            $ids = Product::with('attribute_values')
                ->select('id')
                ->where('status', 'published')
                ->get()
                ->flat_map(
                    function ($product) {
                        return $product->attribute_values->pluck('attribute_id')->all();
                    }
                )
                ->unique()
                ->values()
                ->all();
        }

        return $ids;
    }

    /**
     * Values of the attribute whose slug is $slug, with the number of published products using each.
     * ponytail: one product count query per value; add a grouped count to the plugin
     * if attributes grow large.
     *
     * @param string $slug Attribute slug, e.g. 'color'.
     * @return list<AttributeValueOption> [] when no attribute has the slug.
     */
    public static function values(string $slug): array
    {
        $values = [];

        foreach (static::all() as $attribute) {
            if ($attribute['slug'] !== $slug) {
                continue;
            }

            foreach ($attribute['values'] as $value) {
                $values[] = [
                    'id'    => (string) $value['id'],
                    'value' => wp_strip_all_tags((string) $value['value']),
                    'color' => (string) ($value['color'] ?? ''),
                    'count' => ProductResource::count(
                        [
                            'status'              => 'published',
                            'attribute_value_ids' => [(int) $value['id']],
                        ]
                    ),
                ];
            }
        }

        return $values;
    }
}
