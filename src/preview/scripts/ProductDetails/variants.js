/** Update the selected option and displayed value within one product variation. */
import { PRODUCT_DETAILS_EVENTS } from '../../customEvents';

const OPTION_SELECTOR = 'button[data-variant-value-id]';
const VARIANT_SELECTOR = '[data-attribute-id]';
const VALUE_SELECTOR = '[kirki-ecom-meta="variant-selected-value"]';
const PRODUCT_SELECTOR = '[kirki-ecom-item="product"]';

document.addEventListener('click', (event) => {
	const option = event.target?.closest?.(OPTION_SELECTOR);
	const variant = option?.closest(VARIANT_SELECTOR);
	if (!variant || option.dataset.variantState === 'disabled') return;

	const active = variant.querySelector(`${OPTION_SELECTOR}[data-variant-state="active"]`);
	if (active !== option) {
		// The rendered default option supplies the design's inactive border or shadow.
		const styleProperty = option.matches('[kirki-ecom-item="variant-color"]') ? 'boxShadow' : 'border';
		if (active) {
			active.style[styleProperty] = option.style[styleProperty];
			active.dataset.variantState = 'default';
			active.setAttribute('aria-pressed', 'false');
		}
		option.style[styleProperty] = '';
		option.dataset.variantState = 'active';
		option.setAttribute('aria-pressed', 'true');
	}

	const currentValue = variant.querySelector(VALUE_SELECTOR);
	const name = option.getAttribute('aria-label') || option.textContent.trim();
	if (currentValue) currentValue.textContent = name;
	const group = variant.closest('[kirki-ecom-items="variants"]');
	const selectors = Array.from(group?.querySelectorAll(VARIANT_SELECTOR) || []).filter(
		(selector) => selector.querySelector(OPTION_SELECTOR)?.closest(VARIANT_SELECTOR) === selector,
	);
	const selectedIds = selectors.map((selector) =>
		Number(selector.querySelector(`${OPTION_SELECTOR}[data-variant-state="active"]`)?.dataset.variantValueId),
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
