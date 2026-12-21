<?php

namespace Kirki\Ecommerce\Database\Seeders;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\Coupon\CustomerExcludeEligibility;
use Kirki\Ecommerce\App\Constants\Coupon\CustomerIncludeEligibility;
use Kirki\Ecommerce\App\Constants\Coupon\EligibleItemType;
use Kirki\Ecommerce\App\Models\Category;
use Kirki\Ecommerce\App\Models\Coupon;
use Kirki\Ecommerce\App\Models\Product;
use Kirki\Ecommerce\Framework\Database\Seeder;
use Kirki\Ecommerce\Framework\Supports\Facades\Log;

use function Kirki\Ecommerce\Framework\throw_if;

/**
 * Seeds the curated coupons and their customer, product and category eligibility.
 *
 * @since 1.0.0
 */
class CouponSeeder extends Seeder
{
    /**
     * Seed curated coupons with deterministic relationships.
     *
     * @since 1.0.0
     *
     * @return void
     * @throws \Exception When a product or category of a coupon does not exist.
     */
    public function run(): void
    {
        foreach (SeedCatalog::get_coupons() as $coupon_data) {
            $product_ids = $this->find_ids(Product::class, $coupon_data['product_slugs'], $coupon_data['code']);
            $category_ids = $this->find_ids(Category::class, $coupon_data['category_slugs'], $coupon_data['code']);
            $customer_ids = $coupon_data['customer_ids'];
            $exclude_customer_ids = $coupon_data['exclude_customer_ids'];

            unset($coupon_data['product_slugs'], $coupon_data['category_slugs'], $coupon_data['customer_ids'], $coupon_data['exclude_customer_ids']);

            $coupon = Coupon::create($coupon_data);

            $customer_sync_data = [];

            if ($coupon_data['customer_include_eligibility'] === CustomerIncludeEligibility::SPECIFIC_CUSTOMERS) {
                foreach ($customer_ids as $customer_id) {
                    $customer_sync_data[$customer_id] = ['is_excluded' => 0];
                }
            }

            if ($coupon_data['customer_exclude_eligibility'] === CustomerExcludeEligibility::SPECIFIC_CUSTOMERS) {
                foreach ($exclude_customer_ids as $customer_id) {
                    $customer_sync_data[$customer_id] = ['is_excluded' => 1];
                }
            }

            if (!empty($customer_sync_data)) {
                $coupon->customers()->sync($customer_sync_data);
            }

            if ($coupon_data['eligible_item_type'] === EligibleItemType::SPECIFIC_PRODUCTS && !empty($product_ids)) {
                $coupon->products()->sync($product_ids);
            } elseif ($coupon_data['eligible_item_type'] === EligibleItemType::SPECIFIC_CATEGORIES && !empty($category_ids)) {
                $coupon->categories()->sync($category_ids);
            }
        }

        Log::info('CouponSeeder run successfully');
    }

    /**
     * Find the records of a coupon by slug.
     *
     * @since 1.1.0
     *
     * @param string   $model Product or Category model class.
     * @param string[] $slugs Slugs to find.
     * @param string   $code  Coupon code, for the error.
     * @return int[]
     * @throws \Exception When a slug does not exist.
     */
    protected function find_ids(string $model, array $slugs, string $code)
    {
        $ids = $model::query()->where_in('slug', $slugs)->pluck('id', 'slug')->all();
        $missing = array_diff($slugs, array_keys($ids));

        throw_if(!empty($missing), sprintf('CouponSeeder could not find %s for the coupon %s', implode(', ', $missing), $code));

        return array_values($ids);
    }
}
