/** Show the accepted Add to cart asset state for the selected product variation. */
const PRODUCT_SELECTOR = '[data-ecom-product-context]';
const CART_SELECTOR = '[data-ecom-add-to-cart]';

document.addEventListener('kirki:ecom-variant-change', (event) => {
	const product = event.target.closest(PRODUCT_SELECTOR);
	if (!product) return;
	const variant = event.detail?.variant;
	const state = variant && ['in_stock', 'low_stock'].includes(variant.availability_status) ? 'in-stock' : 'out-of-stock';
	product.querySelectorAll(CART_SELECTOR).forEach((cart) => {
		if (cart.closest(PRODUCT_SELECTOR) !== product) return;
		cart.dataset.selectedVariantId = variant?.id || '';
		cart.querySelectorAll('[data-ecom-stock-state]').forEach((element) => {
			element.style.display = element.dataset.ecomStockState === state ? '' : 'none';
		});
	});
});
