/** Custom events shared by ecommerce preview scripts. */
export const PRODUCT_DETAILS_EVENTS = {
	VARIANT_CHANGE: 'kirki:ecom-variant-change',
};

/** Dispatched from a global asset's container (scripts/globalAssets), detail { assetId }. */
export const GLOBAL_ASSET_EVENTS = {
	OPEN: 'kirki:ecom-global-asset-open',
	CLOSE: 'kirki:ecom-global-asset-close',
};

/**
 * Dispatched from the add-to-cart button after a successful add (scripts/addToCart),
 * detail { productId, variantId }.
 */
export const CART_EVENTS = {
	UPDATE: 'kirki:ecom-cart-update',
};
