/** Show the accepted Add to cart asset state for the selected product variation. */
const GROUP_SELECTOR = '[kirki-ecom-items="variants"]';
const VARIANT_SELECTOR = '[kirki-ecom-item="variant"][data-attribute-id]';
const SELECTED_SELECTOR = '[data-variant-value-id][data-variant-state="active"]';
const CART_SELECTOR = '[data-ecom-add-to-cart]';

document.addEventListener('kirki:ecom-variant-change', (event) => {
	const group = event.target.closest(GROUP_SELECTOR);
	if (!group) return;

	// The collection Item is a core Kirki element. Find the cart instance in this
	// product's nearest shared container, without relying on an ecommerce Item marker.
	let container = group.parentElement;
	while (container && !container.querySelector(CART_SELECTOR)) {
		container = container.parentElement;
	}
	const cart = container?.querySelector(CART_SELECTOR);
	if (!cart) return;

	let variants;
	try {
		variants = JSON.parse(cart.dataset.productVariants);
	} catch (error) {
		return;
	}

	const selectedIds = Array.from(group.querySelectorAll(VARIANT_SELECTOR), (selector) =>
		Number(selector.querySelector(SELECTED_SELECTOR)?.dataset.variantValueId),
	);
	if (selectedIds.some((id) => !id)) return;

	const variant = variants.find(
		(item) =>
			item.attribute_values.length === selectedIds.length &&
			selectedIds.every((id) => item.attribute_values.includes(id)),
	);
	const state = variant && ['in_stock', 'low_stock'].includes(variant.availability_status) ? 'in-stock' : 'out-of-stock';
	cart.dataset.selectedVariantId = variant?.id || '';

	cart.querySelectorAll('[data-ecom-stock-state]').forEach((element) => {
		element.style.display = element.dataset.ecomStockState === state ? '' : 'none';
	});
});
