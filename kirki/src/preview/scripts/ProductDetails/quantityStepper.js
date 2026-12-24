/** Keep a product's quantity within the selected variant's available stock. */
import { PRODUCT_DETAILS_EVENTS } from '../../customEvents';

const STEPPER_SELECTOR = '[data-ecom-state="quantity-stepper"]';
const PRODUCT_SELECTOR = '[kirki-ecom-item="product"]';
const BUTTON_SELECTOR = '[kirki-ecom-action="quantity-add"], [kirki-ecom-action="quantity-subtract"]';

// Get the product's variants from the data attribute,
// returning an empty array
// if the attribute is missing or invalid.
const productVariants = (product) => {
	try {
		const variants = JSON.parse(product.dataset.productVariants);
		return Array.isArray(variants) ? variants : [];
	} catch (error) {
		return [];
	}
};

// Update the quantity stepper's state for a product and variant,
// showing the correct quantity and stock message.
const statesFor = (product, instanceId) =>
	Array.from(product.querySelectorAll(STEPPER_SELECTOR)).filter(
		(state) => state.closest(PRODUCT_SELECTOR) === product && state.dataset.ecomInstanceId === instanceId,
	);

// Update the quantity stepper's buttons
// to show the correct cursor for the current quantity and variant.
const updateButtonCursors = (state, quantity, variant) => {
	const stock = Math.max(0, Number(variant?.available_quantity) || 0);
	const cannotIncrease =
		!variant || variant.availability_status === 'out_of_stock' || (variant.track_inventory && quantity >= stock);
	const cannotDecrease = !variant || quantity <= 1;
	state.querySelectorAll(BUTTON_SELECTOR).forEach((button) => {
		const isIncrease = button.getAttribute('kirki-ecom-action') === 'quantity-add';
		button.style.cursor = (isIncrease ? cannotIncrease : cannotDecrease) ? 'not-allowed' : '';
	});
};

// Show the correct quantity and stock message for a product and variant,
// hiding the stepper if the quantity exceeds the available stock.
const showQuantity = (states, requested, variant) => {
	const stock = Math.max(0, Number(variant?.available_quantity) || 0);
	const tracked = Boolean(variant?.track_inventory);
	const quantity = Math.max(1, Math.floor(requested));
	const exceeded = tracked && quantity > stock;
	const next = exceeded ? Math.max(1, stock) : quantity;

	states.forEach((state) => {
		state.dataset.quantity = String(next);
		updateButtonCursors(state, next, variant);
		state.querySelectorAll('[data-ecom-quantity-value]').forEach((element) => {
			element.textContent = String(next);
		});

		const message = state.querySelector('[data-ecom-stock-count]');
		if (message && exceeded) {
			message.textContent = window.wp.i18n.sprintf(
				window.wp.i18n._n('Only %d pc available', 'Only %d pcs available', stock, 'kirki-ecommerce'),
				stock,
			);
		}
		if (state.dataset.ecomStateValue === (exceeded ? 'information' : 'default')) {
			state.removeAttribute('data-element_hide');
		} else {
			state.setAttribute('data-element_hide', 'true');
		}
	});
};

// Listen for clicks on the quantity stepper's
// buttons and update the quantity accordingly.
document.addEventListener('click', (event) => {
	const button = event.target?.closest?.(BUTTON_SELECTOR);
	const stepper = button?.closest(STEPPER_SELECTOR);
	if (!stepper) return;
	const product = stepper.closest(PRODUCT_SELECTOR);
	if (!product) return;
	const states = statesFor(product, stepper.dataset.ecomInstanceId);

	const variant = productVariants(product).find((item) => item.id === Number(product.dataset.selectedVariantId));
	if (!variant) return;

	const quantity = Number(stepper.dataset.quantity) || 1;
	if (button.getAttribute('kirki-ecom-action') === 'quantity-add') {
		if (variant.availability_status === 'out_of_stock') {
			if (variant.track_inventory) showQuantity(states, quantity, variant);
			return;
		}
		showQuantity(states, quantity + 1, variant);
		return;
	}

	showQuantity(states, quantity - 1, variant);
});

// Listen for the DOMContentLoaded event and
// update the quantity stepper's buttons for each product and variant.
document.addEventListener('DOMContentLoaded', () => {
	document.querySelectorAll(STEPPER_SELECTOR).forEach((state) => {
		const product = state.closest(PRODUCT_SELECTOR);
		if (!product) return;
		const variant = productVariants(product).find((item) => item.id === Number(product.dataset.selectedVariantId));
		updateButtonCursors(state, Number(state.dataset.quantity) || 1, variant);
	});
});

// Listen for the variant change event and
// update the quantity stepper's state accordingly.
document.addEventListener(PRODUCT_DETAILS_EVENTS.VARIANT_CHANGE, (event) => {
	const product = event.target.closest(PRODUCT_SELECTOR);
	if (!product) return;
	const variant = event.detail?.variant;
	const updatedInstances = new Set();
	product.querySelectorAll(STEPPER_SELECTOR).forEach((stepper) => {
		if (stepper.closest(PRODUCT_SELECTOR) !== product) return;
		const instanceId = stepper.dataset.ecomInstanceId;
		if (updatedInstances.has(instanceId)) return;
		updatedInstances.add(instanceId);

		const states = statesFor(product, instanceId);
		states.forEach((state) => {
			state.dataset.selectedVariantId = variant?.id || '';
		});
		showQuantity(states, variant ? Number(stepper.dataset.quantity) || 1 : 1, variant);
	});
});
