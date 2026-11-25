/**
 * Copies of the same filter in different filter sections, e.g. the sidebar on large screens and the
 * filter drawer on mobile. Each section is a <div kirki-ecom-wrapper="filters-section"> holding its own
 * copy of every filter, so a change in one copy is written into the others before it applies.
 *
 * A copy may not show every picked option (fewer pages loaded); those values are kept in its
 * data-filter-hidden, see getWrapperSelection().
 */
import { INPUT_SELECTOR, PRICE_SELECTOR, SECTION_SELECTOR, WRAPPER_SELECTOR } from './constants';
import { getTargetCollections } from './collections';
import { getPriceValues, updatePriceLabels } from './price';
import { getWrapperSelection } from './selection';

/**
 * The same filter (same key, same product collection) in the other filter sections.
 *
 * @param {HTMLElement} wrapper
 * @returns {HTMLElement[]}
 */
const getCopies = (wrapper) => {
	const section = wrapper.closest(SECTION_SELECTOR);
	if (!section) return [];

	const collections = getTargetCollections(wrapper);

	return [...document.querySelectorAll(`${SECTION_SELECTOR} ${WRAPPER_SELECTOR}`)].filter(
		(other) =>
			other.dataset.filterKey === wrapper.dataset.filterKey &&
			other.closest(SECTION_SELECTOR) !== section &&
			getTargetCollections(other).some((id) => collections.includes(id)),
	);
};

/**
 * Writes the wrapper's picked values into its copies.
 *
 * @param {HTMLElement} wrapper The filter that changed.
 * @returns {HTMLElement[]} The copies, to re-render with it.
 */
export const syncCopies = (wrapper) => {
	const copies = getCopies(wrapper);
	if (!copies.length) return copies;

	const slider = wrapper.querySelector(PRICE_SELECTOR);
	if (slider) {
		const [min, max] = getPriceValues(slider);
		copies.forEach((copy) => {
			const copySlider = copy.querySelector(PRICE_SELECTOR);
			const inputs = copySlider?.querySelectorAll('input[data-price-handle]') || [];
			if (inputs.length < 2) return;

			inputs[0].value = min;
			inputs[1].value = max;
			updatePriceLabels(copy, copySlider);
		});
		return copies;
	}

	const selected = getWrapperSelection(wrapper);
	copies.forEach((copy) => {
		const shown = new Set();
		copy.querySelectorAll(INPUT_SELECTOR).forEach((input) => {
			input.checked = selected.includes(input.value);
			shown.add(input.value);
		});
		copy.dataset.filterHidden = selected.filter((value) => !shown.has(value)).join(',');
	});

	return copies;
};
