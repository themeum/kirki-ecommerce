<?php

/** Kirki Ecommerce: one store collection as its own collection source. */

namespace Kirki\EcommerceElements\Collections;

use Kirki\App\ExternalCollections\CollectionQuery;
use Kirki\App\ExternalCollections\CollectionResult;

defined('ABSPATH') || exit;

/**
 * One store collection (e.g. "gym collection - store collection"), its only item. CollectionRegistry
 * adds one per store collection, so they need no class each. Same fields and nested Products
 * collection as StoreCollectionCollection: the insert panel drops the nested preset, and the
 * Products collection (Inherit) inside lists this collection's products.
 */
class SingleStoreCollectionCollection extends StoreCollectionCollection
{
    const TYPE_PREFIX = 'kirki_ecommerce_store_collection_';

    /** @var array{id: int, title: string} */
    protected $store_collection;

    /**
     * @param array{id: int, title: string} $store_collection From StoreCollectionResource::all().
     */
    public function __construct(array $store_collection)
    {
        $this->store_collection = $store_collection;
    }

    public function collection_type()
    {
        return self::TYPE_PREFIX . $this->store_collection['id'];
    }

    public function title()
    {
        /* translators: %s: store collection name. */
        return sprintf(__('%s - store collection', 'kirki-ecommerce'), $this->store_collection['title']);
    }

    public function items(CollectionQuery $query)
    {
        $item = $this->find_item($this->store_collection['id']);
        $is_first_page = 0 === $query->offset && 1 === $query->page;

        return new CollectionResult($item && $is_first_page ? [$item] : [], $item ? 1 : 0);
    }
}
