/** Update the selected option and displayed value within one product variation. */
const OPTION_SELECTOR = 'button[data-variant-value-id]';
const VARIANT_SELECTOR = '[kirki-ecom-item="variant"]';
const VALUE_SELECTOR = '[data-variant-current-value]';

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
	const selectedIds = Array.from(group?.querySelectorAll(`${VARIANT_SELECTOR}[data-attribute-id]`) || [], (selector) =>
		Number(selector.querySelector(`${OPTION_SELECTOR}[data-variant-state="active"]`)?.dataset.variantValueId),
	);
	variant.dispatchEvent(new CustomEvent('kirki:ecom-variant-change', { bubbles: true, detail: { selectedIds } }));
});
