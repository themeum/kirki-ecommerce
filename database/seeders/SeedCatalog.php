<?php

namespace Kirki\Ecommerce\Database\Seeders;

defined('ABSPATH') || exit;

/**
 * Static catalog of the demo data that is not in the preset location (brands, coupons, customers, review texts), shared by the seeders.
 *
 * @since 1.0.0
 */
class SeedCatalog
{
    /**
     * Invented brands, one for each product set of the preset data.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>> Brand rows with id, set (the industry of its products), name, slug and description.
     */
    public static function get_brands()
    {
        return [
            ['id' => 1, 'set' => 'fashion-and-apparel', 'name' => 'Loom & Thread', 'slug' => 'loom-thread', 'description' => 'Everyday clothing in linen, wool and leather.'],
            ['id' => 2, 'set' => 'home-decor-and-furniture', 'name' => 'Oakline Home', 'slug' => 'oakline-home', 'description' => 'Furniture and decor in natural materials.'],
            ['id' => 3, 'set' => 'beauty-cosmetics-and-personal-care', 'name' => 'Petal & Dew', 'slug' => 'petal-dew', 'description' => 'Gentle skin, hair and body care.'],
            ['id' => 4, 'set' => 'food-beverage-and-gourmet', 'name' => 'Harvest Pantry', 'slug' => 'harvest-pantry', 'description' => 'Coffee, tea and pantry goods from small producers.'],
            ['id' => 5, 'set' => 'electronics-and-accessories', 'name' => 'Voltwave', 'slug' => 'voltwave', 'description' => 'Audio, charging and phone accessories.'],
            ['id' => 6, 'set' => 'sports-and-fitness', 'name' => 'Summit Motion', 'slug' => 'summit-motion', 'description' => 'Equipment for yoga, strength and outdoor training.'],
            ['id' => 7, 'set' => 'pet-supplies', 'name' => 'Tail & Whisker', 'slug' => 'tail-whisker', 'description' => 'Beds, bowls and treats for cats and dogs.'],
            ['id' => 8, 'set' => 'baby-and-kids', 'name' => 'Little Acorn', 'slug' => 'little-acorn', 'description' => 'Soft clothing, toys and tableware for young children.'],
            ['id' => 9, 'set' => 'jewelry-and-watches', 'name' => 'Lumen Row', 'slug' => 'lumen-row', 'description' => 'Simple jewelry and watches for every day.'],
            ['id' => 10, 'set' => 'automotive-parts-and-accessories', 'name' => 'Roadcraft', 'slug' => 'roadcraft', 'description' => 'Car care and interior accessories.'],
            ['id' => 11, 'set' => 'toys-games-and-hobbies', 'name' => 'Pinewood Play', 'slug' => 'pinewood-play', 'description' => 'Wooden toys, puzzles and games.'],
            ['id' => 12, 'set' => 'health-and-wellness', 'name' => 'Stillwater', 'slug' => 'stillwater', 'description' => 'Products for sleep, rest and recovery.'],
            ['id' => 13, 'set' => 'arts-and-crafts-supplies', 'name' => 'Inkwell & Clay', 'slug' => 'inkwell-clay', 'description' => 'Paint, yarn, clay and paper for makers.'],
            ['id' => 14, 'set' => 'books-stationery-and-gifts', 'name' => 'Paper Lantern', 'slug' => 'paper-lantern', 'description' => 'Notebooks, pens and gift wrap.'],
            ['id' => 15, 'set' => 'musical-instruments', 'name' => 'Tonewood', 'slug' => 'tonewood', 'description' => 'Guitars, percussion and accessories.'],
            ['id' => 16, 'set' => 'other', 'name' => 'Common Goods', 'slug' => 'common-goods', 'description' => 'Useful things for the home and the road.'],
        ];
    }

    /**
     * Customer segment tags for customer records.
     *
     * @since 1.0.0
     *
     * @return string[] Tag slugs.
     */
    public static function get_customer_tags()
    {
        return ['vip', 'repeat-buyer', 'newsletter', 'wholesale', 'first-order'];
    }

    /**
     * Curated coupon definitions for seed data.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>> Coupon rows plus product_slugs, category_slugs, customer_ids and exclude_customer_ids relations.
     */
    public static function get_coupons()
    {
        return [
            [
                'method' => 'code',
                'title' => 'Winter Sale 20% Off',
                'code' => 'WINTER20',
                'discount_type' => 'amount-off',
                'discount_target' => 'order',
                'discount_value_type' => 'percentage',
                'discount_amount_percentage' => 20,
                'base_discount_amount_fixed' => null,
                'eligible_item_type' => 'all-products',
                'spend_condition_type' => 'min-cart-amount',
                'spend_condition_value' => 5000,
                'reward_quantity' => null,
                'reward_value' => null,
                'start_datetime' => '2025-01-01 00:00:00',
                'has_end_datetime' => true,
                'end_datetime' => '2026-12-31 23:59:59',
                'target_countries' => null,
                'first_time_buyer_only' => false,
                'customer_include_eligibility' => 'everyone',
                'customer_exclude_eligibility' => 'none',
                'has_usage_limit' => true,
                'usage_limit' => 1000,
                'has_customer_limit' => true,
                'customer_limit' => 1,
                'current_usage_count' => 12,
                'is_active' => true,
                'product_slugs' => [],
                'category_slugs' => [],
                'customer_ids' => [],
                'exclude_customer_ids' => [],
            ],
            [
                'method' => 'code',
                'title' => 'Audio Collection 15% Off',
                'code' => 'AUDIO15',
                'discount_type' => 'amount-off',
                'discount_target' => 'products',
                'discount_value_type' => 'percentage',
                'discount_amount_percentage' => 15,
                'base_discount_amount_fixed' => null,
                'eligible_item_type' => 'specific-products',
                'spend_condition_type' => null,
                'spend_condition_value' => null,
                'reward_quantity' => null,
                'reward_value' => null,
                'start_datetime' => '2025-06-01 00:00:00',
                'has_end_datetime' => true,
                'end_datetime' => '2026-06-30 23:59:59',
                'target_countries' => null,
                'first_time_buyer_only' => false,
                'customer_include_eligibility' => 'everyone',
                'customer_exclude_eligibility' => 'none',
                'has_usage_limit' => true,
                'usage_limit' => 500,
                'has_customer_limit' => false,
                'customer_limit' => null,
                'current_usage_count' => 5,
                'is_active' => true,
                'product_slugs' => ['wireless-headphones', 'bluetooth-speaker'],
                'category_slugs' => [],
                'customer_ids' => [],
                'exclude_customer_ids' => [],
            ],
            [
                'method' => 'code',
                'title' => 'Furniture $50 Off',
                'code' => 'HOME50',
                'discount_type' => 'amount-off',
                'discount_target' => 'products',
                'discount_value_type' => 'fixed',
                'discount_amount_percentage' => null,
                'base_discount_amount_fixed' => 5000,
                'eligible_item_type' => 'specific-products',
                'spend_condition_type' => null,
                'spend_condition_value' => null,
                'reward_quantity' => null,
                'reward_value' => null,
                'start_datetime' => '2025-03-01 00:00:00',
                'has_end_datetime' => false,
                'end_datetime' => null,
                'target_countries' => null,
                'first_time_buyer_only' => false,
                'customer_include_eligibility' => 'everyone',
                'customer_exclude_eligibility' => 'none',
                'has_usage_limit' => false,
                'usage_limit' => null,
                'has_customer_limit' => true,
                'customer_limit' => 2,
                'current_usage_count' => 0,
                'is_active' => true,
                'product_slugs' => ['oak-side-table', 'dining-chair'],
                'category_slugs' => [],
                'customer_ids' => [],
                'exclude_customer_ids' => [],
            ],
            [
                'method' => 'code',
                'title' => 'Free Shipping on Shirts and Knitwear',
                'code' => 'WARMSHIP',
                'discount_type' => 'free-shipping',
                'discount_target' => null,
                'discount_value_type' => null,
                'discount_amount_percentage' => null,
                'base_discount_amount_fixed' => null,
                'eligible_item_type' => 'specific-categories',
                'spend_condition_type' => 'min-cart-amount',
                'spend_condition_value' => 3000,
                'reward_quantity' => null,
                'reward_value' => null,
                'start_datetime' => '2025-01-15 00:00:00',
                'has_end_datetime' => true,
                'end_datetime' => '2026-01-15 23:59:59',
                'target_countries' => null,
                'first_time_buyer_only' => false,
                'customer_include_eligibility' => 'everyone',
                'customer_exclude_eligibility' => 'none',
                'has_usage_limit' => true,
                'usage_limit' => 2000,
                'has_customer_limit' => false,
                'customer_limit' => null,
                'current_usage_count' => 48,
                'is_active' => true,
                'product_slugs' => [],
                'category_slugs' => ['shirts', 'knitwear'],
                'customer_ids' => [],
                'exclude_customer_ids' => [],
            ],
            [
                'method' => 'automatic',
                'title' => 'Buy 2 Get 1 Free Accessories',
                'code' => 'AUTOB2G1',
                'discount_type' => 'buy-x-get-y',
                'discount_target' => 'products',
                'discount_value_type' => 'percentage',
                'discount_amount_percentage' => null,
                'base_discount_amount_fixed' => null,
                'eligible_item_type' => 'specific-categories',
                'spend_condition_type' => 'min-items',
                'spend_condition_value' => 2,
                'reward_quantity' => 1,
                'reward_value' => 100,
                'start_datetime' => '2025-04-01 00:00:00',
                'has_end_datetime' => true,
                'end_datetime' => '2026-04-01 23:59:59',
                'target_countries' => null,
                'first_time_buyer_only' => false,
                'customer_include_eligibility' => 'everyone',
                'customer_exclude_eligibility' => 'none',
                'has_usage_limit' => false,
                'usage_limit' => null,
                'has_customer_limit' => false,
                'customer_limit' => null,
                'current_usage_count' => 3,
                'is_active' => true,
                'product_slugs' => [],
                'category_slugs' => ['bags', 'belts', 'necklaces', 'bracelets'],
                'customer_ids' => [],
                'exclude_customer_ids' => [],
            ],
            [
                'method' => 'code',
                'title' => 'VIP Customer Exclusive',
                'code' => 'VIP25',
                'discount_type' => 'amount-off',
                'discount_target' => 'order',
                'discount_value_type' => 'percentage',
                'discount_amount_percentage' => 25,
                'base_discount_amount_fixed' => null,
                'eligible_item_type' => 'all-products',
                'spend_condition_type' => null,
                'spend_condition_value' => null,
                'reward_quantity' => null,
                'reward_value' => null,
                'start_datetime' => '2025-01-01 00:00:00',
                'has_end_datetime' => false,
                'end_datetime' => null,
                'target_countries' => null,
                'first_time_buyer_only' => false,
                'customer_include_eligibility' => 'specific-customers',
                'customer_exclude_eligibility' => 'none',
                'has_usage_limit' => true,
                'usage_limit' => 100,
                'has_customer_limit' => true,
                'customer_limit' => 3,
                'current_usage_count' => 2,
                'is_active' => true,
                'product_slugs' => [],
                'category_slugs' => [],
                'customer_ids' => [1, 2, 3],
                'exclude_customer_ids' => [],
            ],
            [
                'method' => 'code',
                'title' => 'Kids Clearance $10 Off',
                'code' => 'KIDS10',
                'discount_type' => 'amount-off',
                'discount_target' => 'products',
                'discount_value_type' => 'fixed',
                'discount_amount_percentage' => null,
                'base_discount_amount_fixed' => 1000,
                'eligible_item_type' => 'specific-categories',
                'spend_condition_type' => 'min-cart-amount',
                'spend_condition_value' => 2000,
                'reward_quantity' => null,
                'reward_value' => null,
                'start_datetime' => '2025-05-01 00:00:00',
                'has_end_datetime' => true,
                'end_datetime' => '2026-05-01 23:59:59',
                'target_countries' => null,
                'first_time_buyer_only' => false,
                'customer_include_eligibility' => 'everyone',
                'customer_exclude_eligibility' => 'none',
                'has_usage_limit' => true,
                'usage_limit' => 300,
                'has_customer_limit' => false,
                'customer_limit' => null,
                'current_usage_count' => 7,
                'is_active' => true,
                'product_slugs' => [],
                'category_slugs' => ['baby-clothing', 'bibs', 'soft-toys'],
                'customer_ids' => [],
                'exclude_customer_ids' => [],
            ],
            [
                'method' => 'code',
                'title' => 'First Order Welcome',
                'code' => 'WELCOME10',
                'discount_type' => 'amount-off',
                'discount_target' => 'order',
                'discount_value_type' => 'percentage',
                'discount_amount_percentage' => 10,
                'base_discount_amount_fixed' => null,
                'eligible_item_type' => 'all-products',
                'spend_condition_type' => null,
                'spend_condition_value' => null,
                'reward_quantity' => null,
                'reward_value' => null,
                'start_datetime' => '2025-01-01 00:00:00',
                'has_end_datetime' => false,
                'end_datetime' => null,
                'target_countries' => null,
                'first_time_buyer_only' => true,
                'customer_include_eligibility' => 'everyone',
                'customer_exclude_eligibility' => 'none',
                'has_usage_limit' => false,
                'usage_limit' => null,
                'has_customer_limit' => true,
                'customer_limit' => 1,
                'current_usage_count' => 15,
                'is_active' => true,
                'product_slugs' => [],
                'category_slugs' => [],
                'customer_ids' => [],
                'exclude_customer_ids' => [],
            ],
        ];
    }

    /**
     * Curated customer records for seed data.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>> Customer records with name, email, phone, comma-separated tags and note.
     */
    public static function get_customers()
    {
        return [
            [
                'first_name' => 'Sarah',
                'last_name' => 'Johnson',
                'email' => 'sarah.johnson@example.com',
                'phone' => '+1-555-0101',
                'tags' => 'vip,repeat-buyer',
                'note' => 'Prefers express shipping. Regular coffee and stationery buyer.',
            ],
            [
                'first_name' => 'Michael',
                'last_name' => 'Chen',
                'email' => 'michael.chen@example.com',
                'phone' => '+1-555-0102',
                'tags' => 'newsletter,repeat-buyer',
                'note' => 'Interested in audio deals and seasonal drops.',
            ],
            [
                'first_name' => 'Emily',
                'last_name' => 'Rodriguez',
                'email' => 'emily.rodriguez@example.com',
                'phone' => '+1-555-0103',
                'tags' => 'vip,newsletter',
                'note' => 'Jewelry and home decor enthusiast.',
            ],
            [
                'first_name' => 'James',
                'last_name' => 'Wilson',
                'email' => 'james.wilson@example.com',
                'phone' => '+1-555-0104',
                'tags' => 'wholesale',
                'note' => 'Bulk orders for corporate gifts.',
            ],
            [
                'first_name' => 'Aisha',
                'last_name' => 'Patel',
                'email' => 'aisha.patel@example.com',
                'phone' => '+1-555-0105',
                'tags' => 'first-order,newsletter',
                'note' => 'New customer signed up via homepage popup.',
            ],
            [
                'first_name' => 'David',
                'last_name' => 'Kim',
                'email' => 'david.kim@example.com',
                'phone' => '+1-555-0106',
                'tags' => 'repeat-buyer',
                'note' => 'Frequently purchases yoga and fitness products.',
            ],
            [
                'first_name' => 'Olivia',
                'last_name' => 'Brown',
                'email' => 'olivia.brown@example.com',
                'phone' => '+1-555-0107',
                'tags' => 'vip,wholesale',
                'note' => 'Corporate account for team gift orders.',
            ],
            [
                'first_name' => 'Daniel',
                'last_name' => 'Martinez',
                'email' => 'daniel.martinez@example.com',
                'phone' => '+1-555-0108',
                'tags' => 'newsletter',
                'note' => 'Subscribed to sale alerts.',
            ],
            [
                'first_name' => 'Sophia',
                'last_name' => 'Taylor',
                'email' => 'sophia.taylor@example.com',
                'phone' => '+1-555-0109',
                'tags' => 'repeat-buyer,first-order',
                'note' => 'Recently switched from guest checkout to registered account.',
            ],
            [
                'first_name' => 'Ahmed',
                'last_name' => 'Hassan',
                'email' => 'ahmed.hassan@example.com',
                'phone' => '+880-1710-000010',
                'tags' => 'vip,repeat-buyer,newsletter',
                'note' => 'Local customer in Bangladesh. Primary test account.',
            ],
        ];
    }

    /**
     * Review texts, grouped by rating, with two more groups for spam and for hidden reviews.
     *
     * `{product}` is replaced by the product name. A null title and a null
     * text are a review with stars only.
     *
     * @since 1.1.0
     *
     * @return array<int|string, array<int, array{0: string|null, 1: string|null}>> Title and text pairs keyed by rating, "spam" or "hidden".
     */
    public static function get_review_texts()
    {
        return [
            5 => [
                [null, null],
                ['Exactly what I wanted', 'The {product} looks just like the photos and the quality is better than I expected for the price.'],
                ['Worth every penny', 'I compared a few before I chose this one. After three weeks of daily use I have no complaints at all.'],
                ['Bought a second one', 'Liked the {product} so much that I ordered another one as a gift for my sister.'],
                ['Love it ❤️', 'Fast delivery, beautiful packaging and it feels great in the hand. 😍👍'],
                [null, 'Arrived two days early and in perfect condition. Thank you!'],
                ['খুব ভালো পণ্য', 'পণ্যের মান অনেক ভালো, ছবির সাথে পুরোপুরি মিল আছে। ডেলিভারিও সময়মতো পেয়েছি। আবার কিনব।'],
                ['منتج رائع', 'الجودة ممتازة والتوصيل كان سريعًا جدًا. أنصح به بشدة لكل من يبحث عن منتج جيد.'],
                ['A long-term review', "I waited three months before I wrote this, because first impressions are easy and the real test is everyday use. The {product} came well packed, with no plastic and a small card that explains how to look after it. In the first week I checked it closely for loose parts, uneven edges and marks, and I found none.\n\nSince then it has been used almost every day by three different people. It has been moved, cleaned, dropped once on a wooden floor and left in the sun for an afternoon. It still looks almost new. The color has not faded and nothing has come loose.\n\nI also had a question about care, and the support team answered the same afternoon with a clear reply. They did not try to sell me anything else.\n\nIs it the cheapest choice? No. But I have replaced cheaper ones twice in the last two years, so this one costs less in the end. If you are not sure, read the description carefully, check the size, and then just buy it."],
                ['Perfect gift', 'Gave it to my dad for his birthday. He does not like most presents, but he uses this one every day.'],
                ['Great quality', 'You can see that somebody cared about the details. The finish is clean and it feels solid.'],
                [null, 'Simple, well made, does the job. Five stars.'],
                ['Better than the one it replaced', 'My old one lasted a year. The {product} already feels much stronger.'],
                ['Will order again', 'Easy checkout, quick shipping and a product that matches its description.'],
            ],
            4 => [
                [null, null],
                ['Very good, small remark', 'The {product} is great, but the box was a little damaged when it arrived. The product itself was fine.'],
                ['Happy with it', 'Good quality for the price. I took one star off because delivery took eight days.'],
                ['Nice, color is a bit darker', 'In real life the color is slightly darker than in the photos. I still like it.'],
                [null, 'Does what it should. I would like to see more options to choose from.'],
                ['Almost perfect', 'I use the {product} every week. A short care guide in the box would make it five stars.'],
                ['Solid choice', 'No surprises, and that is a good thing.'],
                ['Good value', 'I was not sure at this price, but it was a good decision. 👌'],
                ['Recommended', 'My friend told me about this shop. The product is good and support answers quickly.'],
                ['Good, but check the size', 'It is a little smaller than I imagined. The measurements on the page are correct, I just did not read them.'],
            ],
            3 => [
                ['It is okay', 'The {product} is fine, but nothing special. I expected a bit more from the photos.'],
                ['Average', 'Good design, average material. It works, so I will keep it.'],
                [null, 'Not bad, not great.'],
                ['Mixed feelings', 'I like how it looks. But it needed a good clean before I could use it.'],
                ['Late, but okay', 'Delivery took more than two weeks. The product itself is all right.'],
                ['Good idea, so-so finish', 'There was a rough edge that I had to fix myself. After that it was fine.'],
                ['Fine for the sale price', 'I would not pay the full price for the {product}, but on sale it is fair.'],
                ['Does the job', 'It works. The instructions are hard to follow, so it took me longer than it should.'],
            ],
            2 => [
                ['Disappointed', 'The {product} looks cheaper than in the photos. I expected better quality.'],
                ['Not for me', 'It is much smaller than I thought, and the return took a long time.'],
                ['Started to wear out', 'After four weeks it already shows clear signs of wear.'],
                [null, 'The color does not match the picture. I asked for an exchange.'],
                ['Poor packaging', 'It came in a thin bag and had a scratch. Please pack it better.'],
                ['Expected more', 'The idea is good, but the one I got was not finished well.'],
                ['Support was slow', 'I had a simple question about the {product} and waited six days for an answer.'],
                ['Would not buy again', 'It works, but not well enough for this price.'],
            ],
            1 => [
                ['Broken on arrival', 'The {product} was broken when I opened the box. I want my money back.'],
                ['Stopped working after a week', 'It was fine for a few days and then it failed. Very poor quality.'],
                ['Wrong item', 'I received a different item, and nobody has answered my email yet.'],
                [null, 'Waste of money.'],
                ['Nothing like the photos', 'The photos are very nice. The product is not.'],
                ['Never again', 'Three weeks late, damaged box, and a part was missing.'],
                ['Very poor quality', 'The {product} fell apart the second time I used it.'],
                ['Missing parts', 'Two parts were missing, so I cannot use it at all.'],
            ],
            'spam' => [
                ['MAKE $5000 A WEEK FROM HOME', 'I quit my job thanks to this simple trick!!! Visit http://easy-money.example.com now and start today!!!'],
                ['Cheap watches', 'Best replica watches 90% OFF >>> http://watches.example.com <<< free shipping worldwide'],
                ['Free gift card', 'Congratulations! You have been selected. Claim your free gift card at http://gift.example.com before midnight.'],
                ['Need followers?', 'Buy 10,000 real followers for only $9. Message me at promo@spam.example.com'],
                ['crypto crypto crypto', 'Double your coins in 24 hours, guaranteed. http://coins.example.com http://coins.example.com http://coins.example.com'],
                ['Nice post', 'Great article, very informative! Please also visit my blog about online casinos: http://casino.example.com'],
                ['SEO services', 'Hello dear, we put your website on page one of search results. Contact seo@spam.example.com for a free quote.'],
                ['asdf', 'asdfgh jkl asdfgh jkl http://click.example.com'],
            ],
            'hidden' => [
                ['Idiots', 'Whoever runs this shop is an idiot. Learn to do your job.'],
                ['Off topic', 'Does anybody know if the parking next to the train station is free on Sunday?'],
                ['Delivery driver', 'The driver was rude and parked in front of my gate. He is useless and should lose his job.'],
                ['Wrong shop', 'This review is for a different shop. I do not know how to delete it.'],
                ['Call me', 'I have a problem with my invoice. Call me today. I am very angry and I will not wait.'],
            ],
        ];
    }

    /**
     * Store replies to reviews, for good and for poor ratings.
     *
     * @since 1.1.0
     *
     * @return array<string, string[]> Reply texts keyed by "good" (4 and 5 stars) and "poor" (1 to 3 stars).
     */
    public static function get_review_replies()
    {
        return [
            'good' => [
                'Thank you for your kind words! We are happy that you like it.',
                'Thanks for taking the time to write a review. See you again soon!',
                'We are glad that it arrived safely. Enjoy it!',
                'Thank you! We shared your review with the team and it made our day.',
                'Thanks for the feedback. We will use it to make the product page better.',
            ],
            'poor' => [
                'We are sorry about this. Please contact our support team with your order number and we will make it right.',
                'Thank you for telling us. This is not the quality that we want to send. We will email you about a replacement.',
                'We are sorry for the delay and the trouble. Our support team will contact you today.',
                'Thanks for the honest review. We passed it on to the team that checks the products.',
            ],
        ];
    }

    /**
     * Names of the invented reviewers who have no order.
     *
     * @since 1.1.0
     *
     * @return string[]
     */
    public static function get_reviewer_names()
    {
        return [
            'Liam Carter', 'Nadia Rahman', 'Tom B.', 'Grace Okafor', 'Yuki Tanaka', 'Marta Silva', 'Omar Farouk',
            'Elena Petrova', 'Chris', 'Priya Nair', 'Jonas Weber', 'Amelia Stone', 'Rafi', 'Chloé Dubois', 'Mateo Cruz',
        ];
    }
}
