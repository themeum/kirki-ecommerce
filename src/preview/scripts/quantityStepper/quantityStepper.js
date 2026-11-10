/** Keep a product's quantity within the selected variant's available stock. */
const STEPPER_SELECTOR = '[data-ecom-quantity-stepper]';
const GROUP_SELECTOR = '[kirki-ecom-items="variants"]';
const BUTTON_SELECTOR = '[kirki-ecom-action="quantity-add"], [kirki-ecom-action="quantity-subtract"]';

const productVariants = (stepper) => {
	try {
		const variants = JSON.parse(stepper.dataset.productVariants);
		return Array.isArray(variants) ? variants : [];
	} catch (error) {
		return [];
	}
};

const showQuantity = (stepper, requested, variant) => {
	const stock = Math.max(0, Number(variant?.available_quantity) || 0);
	const tracked = Boolean(variant?.track_inventory);
	const quantity = Math.max(1, Math.floor(requested));
	const exceeded = tracked && quantity > stock;
	const next = exceeded ? Math.max(1, stock) : quantity;

	stepper.dataset.quantity = String(next);
	stepper.querySelectorAll('[data-ecom-quantity-value]').forEach((element) => {
		element.textContent = String(next);
	});

	const message = stepper.querySelector('[data-ecom-stock-count]');
	if (message && exceeded) {
		message.textContent = window.wp.i18n.sprintf(
			window.wp.i18n._n('Only %d pc available', 'Only %d pcs available', stock, 'kirki'),
			stock,
		);
	}
	stepper.querySelectorAll('[data-ecom-quantity-state]').forEach((state) => {
		state.style.display = state.dataset.ecomQuantityState === (exceeded ? 'information' : 'default') ? '' : 'none';
	});
};

document.addEventListener('click', (event) => {
	const button = event.target?.closest?.(BUTTON_SELECTOR);
	const stepper = button?.closest(STEPPER_SELECTOR);
	if (!stepper) return;

	const variant = productVariants(stepper).find((item) => item.id === Number(stepper.dataset.selectedVariantId));
	if (!variant) return;

	const quantity = Number(stepper.dataset.quantity) || 1;
	if (button.getAttribute('kirki-ecom-action') === 'quantity-add') {
		if (variant.availability_status === 'out_of_stock') {
			if (variant.track_inventory) showQuantity(stepper, quantity, variant);
			return;
		}
		showQuantity(stepper, quantity + 1, variant);
		return;
	}

	showQuantity(stepper, quantity - 1, variant);
});

document.addEventListener('kirki:ecom-variant-change', (event) => {
	const group = event.target.closest(GROUP_SELECTOR);
	if (!group) return;

	let container = group.parentElement;
	while (container && !container.querySelector(STEPPER_SELECTOR)) {
		container = container.parentElement;
	}
	const stepper = container?.querySelector(STEPPER_SELECTOR);
	if (!stepper) return;

	const selectedIds = event.detail?.selectedIds || [];
	if (!selectedIds.length || selectedIds.some((id) => !id)) return;

	const variant = productVariants(stepper).find(
		(item) =>
			item.attribute_values.length === selectedIds.length &&
			selectedIds.every((id) => item.attribute_values.includes(id)),
	);
	stepper.dataset.selectedVariantId = variant?.id || '';
	showQuantity(stepper, variant ? Number(stepper.dataset.quantity) || 1 : 1, variant);
});
