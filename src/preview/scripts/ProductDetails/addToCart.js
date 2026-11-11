/** Show the accepted Add to cart asset state for the selected product variation. */
const PRODUCT_SELECTOR = '[kirki-ecom-item="product"]';
const STATE_SELECTOR = '[data-ecom-state="add-to-cart"]';

document.addEventListener('kirki:ecom-variant-change', (event) => {
	const product = event.target.closest(PRODUCT_SELECTOR);
	if (!product) return;
	const variant = event.detail?.variant;
	const state = variant && ['in_stock', 'low_stock'].includes(variant.availability_status) ? 'in-stock' : 'out-of-stock';
	product.querySelectorAll(STATE_SELECTOR).forEach((element) => {
		if (element.closest(PRODUCT_SELECTOR) !== product) return;
		element.dataset.selectedVariantId = variant?.id || '';
		if (element.dataset.ecomStateValue === state) {
			element.removeAttribute('data-element_hide');
		} else {
			element.setAttribute('data-element_hide', 'true');
		}
	});
});
