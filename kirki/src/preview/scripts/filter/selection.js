/** The picked values of one filter, read from its options. */
import { ALL_VALUE, INPUT_SELECTOR, PRICE_SELECTOR } from './constants';
import { getPriceValues } from './price';

/**
 * @param {HTMLElement} wrapper
 * @returns {string[]} The filter's picked values; for the price filter ['min-max'] unless it is the full range.
 *                     Includes the values picked in a copy of the filter whose options this one has not
 *                     loaded yet (data-filter-hidden, see sync.js). A picked radio is the only value; "All" is none.
 */
export const getWrapperSelection = (wrapper) => {
	const slider = wrapper.querySelector(PRICE_SELECTOR);
	if (slider) {
		const [min, max] = getPriceValues(slider);
		const [lowest, highest] = [Number(slider.querySelector('input').min), Number(slider.querySelector('input').max)];
		return min > lowest || max < highest ? [`${min}-${max}`] : [];
	}

	const inputs = [...wrapper.querySelectorAll(INPUT_SELECTOR)];
	const radio = inputs.find((input) => input.type === 'radio' && input.checked);
	if (radio) return radio.value === ALL_VALUE ? [] : [radio.value];

	const shown = new Set(inputs.map((input) => input.value));
	const hidden = (wrapper.dataset.filterHidden || '').split(',').filter((value) => value && !shown.has(value));
	const values = inputs.filter((input) => input.checked).map((input) => input.value);
	return [...new Set([...values, ...hidden])];
};
