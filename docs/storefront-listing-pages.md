# Category, Brand and Collection Pages

Every active category, brand and collection has its own page on the storefront.
The page shows its products with the same grid, search, sort and pagination as
the Shop page. There is nothing to create and nothing to switch on.

- [1. Quick start](#1-quick-start)
- [2. Addresses](#2-addresses)
- [3. What the page shows](#3-what-the-page-shows)
- [4. Product addresses inside a listing](#4-product-addresses-inside-a-listing)
- [5. When WordPress already has content at the address](#5-when-wordpress-already-has-content-at-the-address)
- [6. Add the pages to a menu](#6-add-the-pages-to-a-menu)
- [7. Search engines and social media](#7-search-engines-and-social-media)
- [8. For developers](#8-for-developers)
- [9. Limits](#9-limits)
- [10. Where this differs from WooCommerce and Shopify](#10-where-this-differs-from-woocommerce-and-shopify)

---

## 1. Quick start

1. Go to **eCommerce > Categories** (or **Brands**, or **Collections**).
2. Open the row actions of an active item and select **View page**.
3. To use the address in a menu or an email, select **Copy link**.

An item that is not active has no page, so its row does not have these actions.

The site must use pretty permalinks. Any structure other than **Plain** in
**Settings > Permalinks** is correct.

---

## 2. Addresses

| Page | Address |
|---|---|
| Category | `/categories/{category-slug}` |
| Brand | `/brands/{brand-slug}` |
| Collection | `/collections/{collection-slug}` |
| Product, opened from one of them | `/{categories, brands or collections}/{slug}/products/{product-slug}` |

- The words `categories`, `brands` and `collections` are fixed.
- A child category has a short address too: `/categories/denim`, not
  `/categories/clothing/denim`.
- An unknown slug and an item that is not active give a 404 page.
- `/categories`, `/brands` and `/collections` alone are not pages of Kirki eCommerce.

---

## 3. What the page shows

- The title, the description and the image (the logo of a brand, the banner of a
  collection). An empty field is left out.
- The published products. A category page also shows the products of all active
  categories below it. An inactive category hides everything below it.
- Links to the active child categories, one level down.
- A breadcrumb. A category page includes the active parent categories.

Search, sort and pagination stay inside the listing.

---

## 4. Product addresses inside a listing

A product card on a listing page links to an address inside that listing, for
example `/categories/clothing/products/straight-jeans`. The breadcrumb then shows
the page that the shopper came from: **Home > Clothing > Straight Jeans**.

The permanent address of a product does not change: `/{shop-page-slug}/{product-slug}`.
Search engines get only this one (section 7). There, the breadcrumb shows the
deepest active category of the product, or **Shop** when it has none.

When the product is not in the listing, or the listing does not exist, the
address redirects (301) to the permanent address and keeps the query parameters.
An unknown or unpublished product gives a 404 page.

---

## 5. When WordPress already has content at the address

Your existing content wins. If a published page, post or archive already answers
an address such as `/brands/arden`, WordPress continues to show it, and Kirki
eCommerce does not show its brand page there. To show the brand page, change the
slug of the WordPress page or the slug of the brand.

If the slug of the Shop page is `categories`, `brands` or `collections`, the
product addresses of the Shop page win over the listing pages with that word.

---

## 6. Add the pages to a menu

### Classic themes

1. Go to **Appearance > Menus**.
2. Open the box **Product categories**, **Product brands** or **Product
   collections**. If you do not see the boxes, select them in **Screen Options**.
3. Select the items, click **Add to Menu**, and save the menu.

A custom link with the address of a listing page works the same way.

The menu item stays connected to the category, brand or collection:

- When its slug changes, the menu uses the new address.
- When it is not active or deleted, visitors do not see the menu item, and the
  menu editor marks it as invalid.
- When you change the address of the menu item to something else, the connection ends.

### Block themes

1. Go to **Appearance > Editor** and select the **Navigation** block of your header.
2. Click **+** in the menu. If a link panel opens, click **Add block**.
3. Click **Browse all** and select a block in the **Kirki eCommerce** group, or
   search for it. The short list in step 2 does not show all blocks.

   | Block | Links to |
   |---|---|
   | **Category Link** | A category page |
   | **Brand Link** | A brand page |
   | **Collection Link** | A collection page |

4. Select the category, brand or collection. Fill **Label** only if you want a text
   other than the current name. To open these fields again, click the link.
5. Save.

WordPress has its own **Category Link** block, which links to a category of blog
posts. For a product category, use the block in the **Kirki eCommerce** group.

You can add the blocks to a submenu too. They are only available inside a Navigation
block. The site always uses the current address and name. When nothing is selected,
or the item is not active or deleted, the site shows nothing for the block.

Only a user who can manage Kirki eCommerce can select an item. Other users see a
message in the block.

---

## 7. Search engines and social media

A listing page prints a description, a canonical link, and Open Graph and Twitter
Card tags. A page with no products gets `noindex`. A product that opens inside a
listing has the permanent address as its canonical address.

See [SEO, Social Share and Structured Data](seo-and-social-meta.md).

---

## 8. For developers

**Replace the page.** `kirki_ecommerce_template_override` gets the names
`listing.categories`, `listing.brands` and `listing.collections`. The request has
`listing_type` and `listing_slug`. A product inside a listing uses the name
`shop.single`, the same as the permanent product page.

**Storefront API.** `GET /shop/products` has two optional parameters:

| Parameter | Value |
|---|---|
| `listing` | `categories`, `brands` or `collections` |
| `listing_slug` | The slug of the item |

The response then has only the products of that listing, and each `product_url` is
an address inside it. An unknown or inactive item gives a 404. Without `listing`,
the response is the same as before.

**Admin API.** The category, brand and collection resources have a `url` field.
It is `null` when the item is not active.

**Menu items.** The connection is the post meta `_kirki_ecommerce_listing` on the
menu item, with a value such as `brands:12`.

---

## 9. Limits

- An old address gives a 404 after you change a slug. Menu items follow the
  change, but links from other sites do not.
- Slugs with letters outside the Latin alphabet (for example Japanese or Bengali)
  do not work. The product pages have the same limit. Use Latin letters in the slug.
- The menu boxes show all active items in one list, without a search.
- The three link blocks do not mark the link of the current page.

---

## 10. Where this differs from WooCommerce and Shopify

- **Not a taxonomy.** WooCommerce categories are WordPress terms, so WordPress
  features and plugins for terms work with them. Categories, brands and collections
  of Kirki eCommerce have their own tables. Term widgets, term queries and the
  taxonomy templates of a theme do not apply.
- **Fixed address words.** WooCommerce has a setting for the category base. Here,
  as in Shopify, the words are fixed.
- **No parent in the address.** WooCommerce uses `/product-category/clothing/denim/`.
- **Products have a context address.** Shopify also uses
  `/collections/{slug}/products/{slug}` with one canonical address. WooCommerce does not.
- **No redirect from an old slug.** Shopify can make one for you.
- **No sitemap entries.** WooCommerce terms are in the WordPress sitemap. These pages are not.
- **No page with all categories, brands or collections**, and no filters by
  attribute or price on the page.
- **No sort order by hand** for the products of a collection page.
