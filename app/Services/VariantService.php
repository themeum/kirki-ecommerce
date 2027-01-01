<?php

namespace Kirki\Ecommerce\App\Services;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Concerns\HasSortableColumns;
use Kirki\Ecommerce\App\Models\Product;
use Kirki\Ecommerce\App\Constants\InventoryType;
use Kirki\Ecommerce\App\Constants\Product\ProductStatus;
use Kirki\Ecommerce\App\DTO\Variant\VariantListFilterDTO;
use Kirki\Ecommerce\App\Models\Variant;
use Kirki\Ecommerce\App\Supports\ListPaginator;
use Kirki\Ecommerce\App\Constants\Pagination;
use Kirki\Ecommerce\Framework\Collections\Collection;
use Kirki\Ecommerce\Framework\Database\Query\Paginator;
use Kirki\Ecommerce\Framework\Database\Query\QueryBuilder;
use Kirki\Ecommerce\App\DTO\Variant\CreateVariantDTO;
use Kirki\Ecommerce\App\DTO\Variant\UpdateVariantDTO;
use Kirki\Ecommerce\Framework\Exceptions\NotFoundException;
use Kirki\Ecommerce\Framework\Http\Response;
use Kirki\Ecommerce\Framework\Supports\Facades\DB;

use function Kirki\Ecommerce\Framework\throw_anyway;
use function Kirki\Ecommerce\Framework\throw_if;
use function Kirki\Ecommerce\Framework\user;

/**
 * Manages product variants: listing, lookup, creation, updates, stock counters and deletion.
 *
 * @since 1.0.0
 */
class VariantService
{
    use HasSortableColumns;

    /**
     * @inheritDoc
     *
     * @since 1.0.0
     */
    protected function sortable_columns()
    {
        return [
            'id' => 'id',
            'product_id' => 'product_id',
            'name' => 'name',
            'sku' => 'sku',
            'base_price' => 'base_price',
            'base_sale_price' => 'base_sale_price',
            'available_quantity' => 'available_quantity',
            'committed_quantity' => 'committed_quantity',
            'title' => function () {
                return Product::where_raw('id = product_id')->limit(1)->select('title');
            },
            'created_at' => 'created_at',
            'updated_at' => 'updated_at',
        ];
    }

    /**
     * Get all variants matching the filters, with their product and media.
     *
     * @since 1.0.0
     *
     * @param VariantListFilterDTO $filters Search, product, stock, date and sorting filters.
     * @return Collection Collection of Variant.
     */
    public function all(VariantListFilterDTO $filters)
    {
        return $this->list_query($filters)->get();
    }

    /**
     * Get a page of variants matching the filters, with their product and media.
     *
     * @since 1.0.0
     *
     * @param VariantListFilterDTO $filters Search, product, stock, date, sorting and pagination filters.
     * @return Paginator
     */
    public function paginated(VariantListFilterDTO $filters)
    {
        $page = $this->list_query($filters)->paginate($filters->limit ?? Pagination::LIMIT, $filters->page ?? 1);

        return ListPaginator::from($page, Variant::query());
    }

    /**
     * Get the variants with the given IDs, with their product and media.
     *
     * @since 1.0.0
     *
     * @param int[] $ids Variant IDs.
     * @return Collection Collection of Variant.
     */
    public function get_by_ids(array $ids)
    {
        return $this->list_query(new VariantListFilterDTO())->where_in('id', $ids)->get();
    }

    /**
     * Find a variant by ID or throw an exception.
     *
     * @since 1.0.0
     *
     * @param int $id Variant ID.
     * @return Variant
     * @throws NotFoundException When the variant does not exist.
     */
    public function find(int $id)
    {
        $variant = $this->find_or_null($id);

        throw_if(empty($variant), __('Variant not found.', 'kirki-ecommerce'), NotFoundException::class, Response::NOT_FOUND);

        return $variant;
    }

    /**
     * Find a variant by ID without throwing when missing.
     *
     * @since 1.0.0
     *
     * @param int $id Variant ID.
     * @return Variant|null
     */
    public function find_or_null(int $id)
    {
        return Variant::with(['product.media', 'attribute_values'])->where('id', $id)->first();
    }

    /**
     * Create a new variant and sync its attribute values.
     *
     * @since 1.0.0
     *
     * @param CreateVariantDTO $data Variant data.
     * @return Variant
     */
    public function create(CreateVariantDTO $data)
    {
        $data_array = $data->all();

        $data_array['created_by'] = user()->get_id();
        $data_array['updated_by'] = user()->get_id();

        $variant = Variant::create($data_array);

        $variant->attribute_values()->sync($data->attribute_values);

        $this->ensure_single_default((int) $variant->product_id, $variant->is_default ? (int) $variant->id : null);

        return $variant;
    }

    /**
     * Update a variant and sync its attribute values.
     *
     * @since 1.0.0
     *
     * @param UpdateVariantDTO $data Variant data, including its ID.
     * @return Variant
     * @throws NotFoundException When the variant does not exist or could not be updated.
     */
    public function update(UpdateVariantDTO $data)
    {
        $data_array = $data->all();

        $data_array['updated_by'] = user()->get_id();

        $variant = $this->update_variant($data->id, $data_array);

        $variant->attribute_values()->sync($data->attribute_values);

        /* translators: %s: variant ID */
        throw_if(!$variant, sprintf(__('Variant with id %s could not be updated.', 'kirki-ecommerce'), $data->id), NotFoundException::class, Response::NOT_FOUND);

        return $variant;
    }

    /**
     * Update only the given fields of a variant.
     *
     * @since 1.0.0
     *
     * @param int                  $id   Variant ID.
     * @param array<string, mixed> $data Column values to update.
     * @return Variant|null The reloaded variant; null when the update failed.
     * @throws NotFoundException When the variant does not exist.
     */
    public function partial_update($id, array $data)
    {
        return $this->update_variant($id, $data) ? $this->find($id) : null;
    }

    /**
     * Update several variants in one transaction.
     *
     * Rolls back and throws when any variant cannot be updated.
     *
     * @since 1.0.0
     *
     * @param array<int, array<string, mixed>> $variants Column values per variant, each including its `id`.
     * @return Variant[] The updated variants.
     * @throws NotFoundException When no variants are given, one has no ID, or one cannot be updated.
     */
    public function bulk_update(array $variants)
    {
        throw_if(empty($variants), __('No variants selected.', 'kirki-ecommerce'), NotFoundException::class, Response::NOT_FOUND);

        $ids = [];
        $updatable_columns = array_flip(array_merge(['id'], array_diff((new Variant())->get_fillable(), ['product_id', 'created_by', 'is_default', 'committed_quantity'])));

        foreach ($variants as $key => $variant) {
            throw_if(empty($variant['id']), __('Variant id is required.', 'kirki-ecommerce'), NotFoundException::class, Response::NOT_FOUND);
            $ids[] = (int) $variant['id'];

            $variant = array_intersect_key($variant, $updatable_columns);
            $variant['updated_by'] = user()->get_id();

            if (!empty($variant['has_limit_per_order']) && array_key_exists('max_per_order', $variant) && (int) $variant['max_per_order'] < 1) {
                $variant['max_per_order'] = 1;
            }

            $variants[$key] = $variant;
        }

        $missing_ids = array_diff($ids, array_map('intval', Variant::query()->where_in('id', $ids)->pluck('id')->all()));

        throw_if(
            !empty($missing_ids),
            sprintf(
                /* translators: %s: comma separated variant ids */
                __('Variant with id %s could not be updated.', 'kirki-ecommerce'),
                implode(', ', $missing_ids)
            ),
            NotFoundException::class,
            Response::NOT_FOUND
        );

        Variant::query()->upsert($variants);

        return Variant::query()->with(['product.media', 'attribute_values'])->where_in('id', $ids)->get()->all();
    }

    /**
     * Increment a numeric column of a variant.
     *
     * @since 1.0.0
     *
     * @param int    $id     Variant ID.
     * @param string $column Column to increment.
     * @param int    $amount Amount to add.
     * @return bool True when a row was updated.
     */
    public function increment(int $id, string $column, int $amount = 1)
    {
        return (bool) Variant::query()->where('id', $id)->increment($column, $amount);
    }

    /**
     * Decrement a numeric column of a variant.
     *
     * @since 1.0.0
     *
     * @param int    $id     Variant ID.
     * @param string $column Column to decrement.
     * @param int    $amount Amount to subtract.
     * @return bool True when a row was updated.
     */
    public function decrement(int $id, string $column, int $amount = 1)
    {
        return (bool) Variant::query()->where('id', $id)->decrement($column, $amount);
    }

    /**
     * Decrease the available quantity of a variant in one statement.
     *
     * When stock is required, the statement only matches a row that still holds
     * the amount, so concurrent requests cannot take the same stock twice.
     *
     * @since 1.0.0
     *
     * @param int  $id            Variant ID.
     * @param int  $amount        Amount to subtract.
     * @param bool $require_stock Whether the available quantity must cover the amount.
     * @return bool False when the amount is not positive or no row matched.
     */
    public function decrement_available(int $id, int $amount, bool $require_stock)
    {
        if ($amount <= 0) {
            return false;
        }

        $query = Variant::query()->where('id', $id);

        if ($require_stock) {
            $query->where('available_quantity', '>=', $amount);
        }

        return (bool) $query->decrement('available_quantity', $amount);
    }

    /**
     * Move an amount from available to committed in one statement.
     *
     * When stock is required, the statement only matches a row that still holds
     * the amount, so concurrent requests cannot reserve the same stock twice.
     * Both columns change together, so a failed reserve changes neither.
     *
     * @since 1.0.0
     *
     * @param int  $id            Variant ID.
     * @param int  $amount        Amount to reserve.
     * @param bool $require_stock Whether the available quantity must cover the amount.
     * @return bool False when the amount is not positive or no row matched.
     */
    public function reserve_available(int $id, int $amount, bool $require_stock)
    {
        if ($amount <= 0) {
            return false;
        }

        $query = Variant::query()->where('id', $id);

        if ($require_stock) {
            $query->where('available_quantity', '>=', $amount);
        }

        return (bool) $query->decrement('available_quantity', $amount, ['committed_quantity' => $query->raw('committed_quantity + ' . $amount)]);
    }

    /**
     * Move at most the committed quantity back to available in one statement.
     *
     * The amount moved is the smaller of the request and the committed quantity
     * at the moment of the update. MySQL applies the assignments from left to
     * right, so available_quantity must stay before committed_quantity: it has to
     * read the committed quantity before that column is reduced.
     *
     * @since 1.0.0
     *
     * @param int $id     Variant ID.
     * @param int $amount Amount to release.
     * @return bool False when the amount is not positive or nothing was committed.
     */
    public function release_committed(int $id, int $amount)
    {
        if ($amount <= 0) {
            return false;
        }

        $query = Variant::query()->where('id', $id)->where('committed_quantity', '>', 0);

        return (bool) $query->update([
            'available_quantity' => $query->raw('available_quantity + LEAST(committed_quantity, ' . $amount . ')'),
            'committed_quantity' => $query->raw('committed_quantity - LEAST(committed_quantity, ' . $amount . ')'),
        ]);
    }

    /**
     * Remove at most the committed quantity in one statement.
     *
     * The amount removed is the smaller of the request and the committed quantity
     * at the moment of the update.
     *
     * @since 1.0.0
     *
     * @param int $id     Variant ID.
     * @param int $amount Amount to confirm.
     * @return bool False when the amount is not positive or nothing was committed.
     */
    public function confirm_committed(int $id, int $amount)
    {
        if ($amount <= 0) {
            return false;
        }

        $query = Variant::query()->where('id', $id)->where('committed_quantity', '>', 0);

        return (bool) $query->update([
            'committed_quantity' => $query->raw('committed_quantity - LEAST(committed_quantity, ' . $amount . ')'),
        ]);
    }

    /**
     * Remove committed quantities from many variants in one statement.
     *
     * Works like confirm_committed() for each variant, or like release_committed()
     * when restocking: at most the committed quantity is taken. Variants that do
     * not track inventory, or no longer exist, are left alone. As in
     * release_committed(), available_quantity must stay before committed_quantity.
     *
     * @since 1.0.4
     *
     * @param array<int, int> $quantities_by_variant_id Quantity to remove, keyed by variant ID.
     * @param bool            $should_restock           Whether the removed quantity goes back to available.
     * @return bool True when a variant was updated.
     */
    public function reduce_committed_quantities(array $quantities_by_variant_id, bool $should_restock)
    {
        if (empty($quantities_by_variant_id)) {
            return false;
        }

        $quantity_cases = '';

        foreach ($quantities_by_variant_id as $variant_id => $quantity) {
            $quantity_cases .= ' WHEN ' . (int) $variant_id . ' THEN ' . (int) $quantity;
        }

        $query = Variant::query()
            ->where_in('id', array_keys($quantities_by_variant_id))
            ->where('track_inventory', true);
        $removed_quantity_sql = 'LEAST(committed_quantity, CASE id' . $quantity_cases . ' END)';
        $updates = ['committed_quantity' => $query->raw('committed_quantity - ' . $removed_quantity_sql)];

        if ($should_restock) {
            $updates = ['available_quantity' => $query->raw('available_quantity + ' . $removed_quantity_sql)] + $updates;
        }

        return (bool) $query->update($updates);
    }

    /**
     * Delete a variant by ID.
     *
     * @since 1.0.0
     *
     * @param int $id Variant ID.
     * @return bool Always true; failure throws.
     * @throws NotFoundException When no variant was deleted.
     */
    public function delete(int $id)
    {
        $product_ids = $this->product_ids_of([$id]);

        $is_deleted = (bool) Variant::query()->where('id', $id)->delete();

        /* translators: %s: variant ID */
        throw_if(!$is_deleted, sprintf(__('Variant with id %s could not be deleted.', 'kirki-ecommerce'), $id), NotFoundException::class, Response::NOT_FOUND);

        foreach ($product_ids as $product_id) {
            $this->ensure_single_default($product_id);
        }

        return true;
    }

    /**
     * Delete multiple variants by their IDs.
     *
     * @since 1.0.0
     *
     * @param int[] $ids IDs of the variants to delete.
     * @return bool Always true; failure throws.
     * @throws NotFoundException When no IDs are given or no variant was deleted.
     */
    public function bulk_delete(array $ids)
    {
        throw_if(empty($ids), __('No variants selected.', 'kirki-ecommerce'), NotFoundException::class, Response::NOT_FOUND);

        $product_ids = $this->product_ids_of($ids);

        $is_deleted = (bool) Variant::where_in('id', $ids)->delete();

        throw_if(!$is_deleted, __('Variants could not be deleted.', 'kirki-ecommerce'), NotFoundException::class, Response::NOT_FOUND);

        foreach ($product_ids as $product_id) {
            $this->ensure_single_default($product_id);
        }

        return true;
    }

    /**
     * Delete every variant.
     *
     * @since 1.0.0
     *
     * @return bool True when rows were deleted.
     */
    public function delete_all()
    {
        return (bool) Variant::query()->delete();
    }

    /**
     * Update a variant and reload it with its product, media and attribute values.
     *
     * @since 1.0.0
     *
     * @param int                  $id   Variant ID.
     * @param array<string, mixed> $data Column values to update.
     * @return Variant|false False when the update did not succeed.
     * @throws NotFoundException When the variant does not exist.
     */
    protected function update_variant(int $id, array $data)
    {
        $variant = Variant::find($id);

        throw_if(empty($variant), __('Variant not found!', 'kirki-ecommerce'), NotFoundException::class, Response::NOT_FOUND);

        if (!$variant->update($data)) {
            return false;
        }

        if (array_key_exists('is_default', $data)) {
            $this->ensure_single_default((int) $variant->product_id, $variant->is_default ? (int) $variant->id : null);
        }

        return $variant->load('product.media', 'attribute_values');
    }

    /**
     * Get the IDs of the products that own the given variants.
     *
     * @since 1.0.0
     *
     * @param int[] $variant_ids Variant IDs.
     * @return int[] Distinct product IDs.
     */
    protected function product_ids_of(array $variant_ids): array
    {
        return array_values(array_unique(array_map('intval', Variant::where_in('id', $variant_ids)->pluck('product_id')->all())));
    }

    /**
     * Make exactly one variant of a product the default one.
     *
     * Keeps the preferred variant. Without one, keeps the lowest-ID variant that is already default, or the lowest-ID variant when none is. Every other variant of the product is cleared.
     *
     * @since 1.0.0
     *
     * @param int      $product_id   Product ID.
     * @param int|null $preferred_id Variant to make the default, or null to keep the current default.
     * @return void
     */
    protected function ensure_single_default(int $product_id, ?int $preferred_id = null): void
    {
        $default_id = $preferred_id;

        if (!$default_id) {
            $current = Variant::where('product_id', $product_id)->where('is_default', true)->order_by('id')->first()
                ?: Variant::where('product_id', $product_id)->order_by('id')->first();

            $default_id = $current ? (int) $current->id : null;
        }

        if (!$default_id) {
            return;
        }

        Variant::where('product_id', $product_id)->where('id', '!=', $default_id)->where('is_default', true)->update(['is_default' => false]);
        Variant::where('id', $default_id)->where('is_default', false)->update(['is_default' => true]);
    }

    /**
     * Build the filtered and sorted query for the list of variants.
     *
     * Filters by product search text or SKU, product brand, category, collection and
     * status, stock state and creation date range.
     *
     * @since 1.0.0
     *
     * @param VariantListFilterDTO $filters Search, product, stock, date and sorting filters.
     * @return QueryBuilder
     */
    protected function list_query(VariantListFilterDTO $filters)
    {
        $query = Variant::with('product.media', 'attribute_values');

        $query->where(function ($query) use ($filters) {
            $query->where_has('product', function ($product_query) use ($filters) {
                $product_query->when($filters->search, function ($product_query) use ($filters) {
                    return $product_query->where(function ($product_query) use ($filters) {
                        $product_query->where_like('title', '%' . $filters->search . '%');
                        $product_query->or_where_like('description', '%' . $filters->search . '%');
                        return $product_query;
                    });
                });
            });

            $query->when($filters->search, function ($query) use ($filters) {
                return $query->or_where_like('sku', '%' . $filters->search . '%');
            });
        });

        $query->where_has('product', function ($product_query) use ($filters) {
            $product_query->when($filters->brand_id, function ($product_query) use ($filters) {
                return $product_query->where('brand_id', $filters->brand_id);
            });

            $product_query->when($filters->category_ids, function ($product_query) use ($filters) {
                return $product_query->where_relation('categories', fn($q) => $q->where_in('category_id', $filters->category_ids));
            });

            $product_query->when($filters->collection_id, function ($product_query) use ($filters) {
                return $product_query->where_relation('collections', fn($q) => $q->where('collection_id', $filters->collection_id));
            });

            $product_query->when(!empty($filters->status) && in_array($filters->status, ProductStatus::get_constant_values()), function ($product_query) use ($filters) {
                return $product_query->where('status', $filters->status);
            });
        });

        $query->when(!empty($filters->inventory_type) && $filters->inventory_type === InventoryType::IN_STOCK, function ($query) {
            $query->where(function ($query) {
                $query->where(function ($query) {
                    $query->where('track_inventory', true);
                    $query->where('available_quantity', '>', 0);
                });

                $query->or_where(function ($query) {
                    $query->where('track_inventory', false);
                    $query->where('in_stock', true);
                });
            });

            return $query;
        });

        $query->when(!empty($filters->inventory_type) && $filters->inventory_type === InventoryType::OUT_OF_STOCK, function ($query) {
            return $query->only_out_of_stock();
        });

        $query->when(!empty($filters->inventory_type) && $filters->inventory_type === InventoryType::LOW_STOCK, function ($query) {
            return $query->only_low_stock();
        });

        $query->filter_with_datetime_range($filters->from_date, $filters->to_date);

        $this->apply_sorting($query, $filters);

        return $query;
    }
}
