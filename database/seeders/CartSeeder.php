<?php

namespace Kirki\Ecommerce\Database\Seeders;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Models\Cart;
use Kirki\Ecommerce\App\Models\Product;
use Kirki\Ecommerce\Framework\Database\Seeder;
use Kirki\Ecommerce\Framework\Supports\Facades\Log;
use Kirki\Ecommerce\Framework\Supports\Str;

use function Kirki\Ecommerce\Framework\throw_if;
use function Kirki\Ecommerce\Framework\uuid;

/**
 * Seeds one active cart for each of a few seeded customers.
 *
 * @since 1.0.0
 */
class CartSeeder extends Seeder
{
    /**
     * Slug of the product in every cart.
     */
    const PRODUCT = 'linen-shirt';

    /**
     * Seed curated shopping carts for seeded customers.
     *
     * Creates a cart with the first two variants of the linen shirt for customers 1, 3 and 5.
     *
     * @since 1.0.0
     *
     * @return void
     * @throws \Exception When the product does not exist.
     */
    public function run(): void
    {
        $customer_ids = [1, 3, 5];
        $product = Product::query()->where('slug', static::PRODUCT)->first();

        throw_if(empty($product), sprintf('CartSeeder could not find the product %s', static::PRODUCT));

        $items = $product->variants()->order_by('id')->limit(2)->get()->map(fn($variant) => [
            'product_id' => $product->id,
            'variant_id' => $variant->id,
            'quantity' => 1,
        ])->all();

        foreach ($customer_ids as $customer_id) {
            $cart = Cart::create([
                'customer_id' => $customer_id,
                'cart_token' => uuid(),
                'currency_code' => 'USD',
                'base_currency_code' => 'USD',
                'items_count' => 2,
                'expires_at' => gmdate('Y-m-d H:i:s', strtotime('+7 days')),
            ]);

            $cart->items()->create_many($items);
        }

        Log::info('CartSeeder run successfully');
    }
}
