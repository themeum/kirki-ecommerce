<?php

namespace Kirki\Ecommerce\App\Resources;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\ListingTypes;
use Kirki\Ecommerce\App\Supports\Url;
use Kirki\Ecommerce\Framework\Resource;
use Kirki\Ecommerce\Framework\Supports\MediaAttachment;

/**
 * API resource for a product category.
 *
 * @since 1.0.0
 */
class CategoryResource extends Resource
{
    /**
     * Convert the category resource to an array.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed> The category data, including its product count.
     */
    public function to_array()
    {
        return [
            'id' => $this->id,
            'parent_id' => $this->parent_id,
            'name' => $this->name,
            'slug' => $this->slug,
            'url' => $this->is_active ? Url::get_listing_url(ListingTypes::CATEGORIES, $this->slug) : null,
            'description' => $this->description,
            'image' => MediaAttachment::make($this->image),
            'count' => (int) $this->products_count,
            'level' => $this->level,
            'ordering' => $this->ordering,
            'is_active' => $this->is_active,
            'is_deletable' => $this->is_deletable,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
