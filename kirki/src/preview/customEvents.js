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
 * Dispatched after the cart changed: by the add-to-cart button (scripts/addToCart), detail
 * { productId, variantId }, and by a cart line (scripts/cart/cartLines), detail { cartItemId, quantity }.
 */
export const CART_EVENTS = {
	UPDATE: 'kirki:ecom-cart-update',
};

/**
 * Dispatched from a kirki-ecom-form (scripts/form) after the server accepted it, detail
 * { type, data } (data: the server's answer, e.g. the saved review).
 */
export const FORM_EVENTS = {
	SUBMITTED: 'kirki:ecom-form-submitted',
};
