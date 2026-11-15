/** Update the selected option and displayed value within one product variation. */
import { PRODUCT_DETAILS_EVENTS } from '../../customEvents';

const OPTION_SELECTOR = 'button[data-variant-value-id]';
const VARIANT_SELECTOR = '[data-attribute-id]';
const VALUE_SELECTOR = '[kirki-ecom-meta="variant-selected-value"]';
const PRODUCT_SELECTOR = '[kirki-ecom-item="product"]';

const setOptionState = (option, state, selected = false) => {
	const stateName = `${state.charAt(0).toUpperCase()}${state.slice(1)}`;
	const classes = option.dataset[`variantClasses${stateName}`] || '';
	const activeClasses = selected && state === 'disabled' ? option.dataset.variantClassesActive || '' : '';
	const combinedClasses = [...new Set(`${classes} ${activeClasses}`.trim().split(/\s+/).filter(Boolean))];
	if (combinedClasses.length) option.className = combinedClasses.join(' ');
	option.dataset.variantState = state;
};

document.addEventListener('click', (event) => {
	const option = event.target?.closest?.(OPTION_SELECTOR);
	const variant = option?.closest(VARIANT_SELECTOR);
	if (!variant) return;

	const selected = variant.querySelector(`${OPTION_SELECTOR}[aria-pressed="true"]`);
	if (selected !== option) {
		if (selected) {
			const previousState = selected.dataset.variantState === 'disabled' ? 'disabled' : 'default';
			setOptionState(selected, previousState);
			selected.setAttribute('aria-pressed', 'false');
		}
		const state = option.dataset.variantState === 'disabled' ? 'disabled' : 'active';
		setOptionState(option, state, true);
		option.setAttribute('aria-pressed', 'true');
	} else if (option.dataset.variantState === 'disabled') {
		setOptionState(option, 'disabled', true);
	}

	const currentValue = variant.querySelector(VALUE_SELECTOR);
	const name = option.getAttribute('aria-label') || option.textContent.trim();
	if (currentValue) currentValue.textContent = name;
	const group = variant.closest('[kirki-ecom-items="variants"]');
	const selectors = Array.from(group?.querySelectorAll(VARIANT_SELECTOR) || []).filter(
		(selector) => selector.querySelector(OPTION_SELECTOR)?.closest(VARIANT_SELECTOR) === selector,
	);
	const selectedIds = selectors.map((selector) =>
		Number(selector.querySelector(`${OPTION_SELECTOR}[aria-pressed="true"]`)?.dataset.variantValueId),
	);
	const product = variant.closest(PRODUCT_SELECTOR);
	if (!product || !selectedIds.length) return;

	let variants;
	try {
		variants = JSON.parse(product.dataset.productVariants);
	} catch (error) {
		return;
	}
	if (!Array.isArray(variants)) return;

	let selectedVariant = null;
	if (!selectedIds.some((id) => !id)) {
		selectedVariant = variants.find(
			(item) =>
				item.attribute_values.length === selectedIds.length &&
				selectedIds.every((id) => item.attribute_values.includes(id)),
		);
	}
	product.dataset.selectedVariantId = selectedVariant?.id || '';
	variant.dispatchEvent(
		new CustomEvent(PRODUCT_DETAILS_EVENTS.VARIANT_CHANGE, { bubbles: true, detail: { variant: selectedVariant } }),
	);
});
