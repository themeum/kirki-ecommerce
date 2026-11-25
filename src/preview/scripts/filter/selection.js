/** The picked values of the filters, per filter, per product collection and in the URL. */
import { INPUT_SELECTOR, PRICE_SELECTOR, URL_PARAM, WRAPPER_SELECTOR } from './constants';
import { getTargetCollections } from './collections';
import { getPriceValues } from './price';

/**
 * @param {HTMLElement} wrapper
 * @returns {string[]} The filter's picked values; for the price filter ['min-max'] unless it is the full range.
 *                     Includes the values picked in a copy of the filter whose options this one has not
 *                     loaded yet (data-filter-hidden, see sync.js).
 */
export const getWrapperSelection = (wrapper) => {
	const slider = wrapper.querySelector(PRICE_SELECTOR);
	if (slider) {
		const [min, max] = getPriceValues(slider);
		const [lowest, highest] = [Number(slider.querySelector('input').min), Number(slider.querySelector('input').max)];
		return min > lowest || max < highest ? [`${min}-${max}`] : [];
	}

	const inputs = [...wrapper.querySelectorAll(INPUT_SELECTOR)];
	const shown = new Set(inputs.map((input) => input.value));
	const hidden = (wrapper.dataset.filterHidden || '').split(',').filter((value) => value && !shown.has(value));
	const values = inputs.filter((input) => input.checked).map((input) => input.value);
	return [...new Set([...values, ...hidden])];
};

/**
 * @param {string} collectionId
 * @returns {object|null} e.g. { category: ['1', '2'], price: ['10-50'] }, null when nothing is picked.
 */
export const getCollectionFilters = (collectionId) => {
	const filters = {};

	document.querySelectorAll(WRAPPER_SELECTOR).forEach((wrapper) => {
		if (!getTargetCollections(wrapper).includes(collectionId)) return;

		const values = getWrapperSelection(wrapper);
		if (values.length) {
			filters[wrapper.dataset.filterKey] = values;
		}
	});

	return Object.keys(filters).length ? filters : null;
};

/**
 * Replaces the filter params in the URL with every filter on the page, without reloading.
 */
export const updateUrl = () => {
	const url = new URL(window.location.href);

	[...url.searchParams.keys()]
		.filter((key) => key.startsWith(`${URL_PARAM}[`))
		.forEach((key) => url.searchParams.delete(key));

	// Results change, so the old page number no longer applies.
	url.searchParams.delete('page');

	document.querySelectorAll(WRAPPER_SELECTOR).forEach((wrapper) => {
		const values = getWrapperSelection(wrapper);
		if (values.length) {
			url.searchParams.set(`${URL_PARAM}[${wrapper.dataset.filterKey}]`, values.join(','));
		}
	});

	window.history.replaceState(window.history.state, '', url);
};
