/**
 * Copies of the same filter: every filter wrapper with the same key that applies to the same product
 * collections, wherever it is on the page (a sidebar, a mobile drawer, a popover, an overlay loaded
 * later). A change in one copy is written into the others, so they all show the store's values.
 *
 * A copy may not show every picked option (fewer pages loaded, or the review filter and the rating breakdown,
 * which share the key review_rating but list other options); those values are kept in its
 * data-filter-hidden, see getWrapperSelection().
 */
import { ALL_VALUE, INPUT_SELECTOR, PRICE_SELECTOR, WRAPPER_SELECTOR } from './constants';
import { getTargetCollections } from './collections';
import { updatePriceLabels } from './price';

/**
 * @param {HTMLElement} wrapper
 * @returns {HTMLElement[]} The other wrappers with its key and product collections.
 */
export const getCopies = (wrapper) => {
	const collections = getTargetCollections(wrapper).join(',');

	return [...document.querySelectorAll(WRAPPER_SELECTOR)].filter(
		(other) =>
			other !== wrapper &&
			other.dataset.filterKey === wrapper.dataset.filterKey &&
			getTargetCollections(other).join(',') === collections,
	);
};

/**
 * Shows these values in a filter: ticks its options, or moves its price slider.
 *
 * @param {HTMLElement} wrapper
 * @param {string[]}    values See getWrapperSelection(); [] for the price filter is the full range.
 */
export const writeSelection = (wrapper, values) => {
	const slider = wrapper.querySelector(PRICE_SELECTOR);
	if (slider) {
		const inputs = slider.querySelectorAll('input[data-price-handle]');
		if (inputs.length < 2) return;

		const [min, max] = values[0] ? values[0].split('-') : [inputs[0].min, inputs[0].max];
		inputs[0].value = min;
		inputs[1].value = max;
		updatePriceLabels(wrapper, slider);
		return;
	}

	const shown = new Set();
	wrapper.querySelectorAll(INPUT_SELECTOR).forEach((input) => {
		input.checked = values.length ? values.includes(input.value) : input.value === ALL_VALUE;
		shown.add(input.value);
	});
	wrapper.dataset.filterHidden = values.filter((value) => !shown.has(value)).join(',');
};
