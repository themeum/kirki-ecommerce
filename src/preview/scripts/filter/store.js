/**
 * The picked filter values, per product collection: the one source of truth for the URL, the
 * collections' externalFilters and every copy of a filter on the page, wherever it is.
 *
 *   { 'k-8hu0gsw7': { category: ['3'], price: ['10-50'] } }
 */
import { URL_PARAM } from './constants';

const state = new Map();

/**
 * @param {string} collectionId
 * @returns {object|null} e.g. { category: ['1', '2'] }, null when nothing is picked.
 */
export const getFilters = (collectionId) => {
	const filters = state.get(collectionId);
	return filters && Object.keys(filters).length ? { ...filters } : null;
};

/**
 * @param {string} collectionId
 * @param {string} key
 * @returns {string[]}
 */
export const getFilterValues = (collectionId, key) => state.get(collectionId)?.[key] || [];

/**
 * @param {string}   collectionId
 * @param {string}   key
 * @param {string[]} values Empty removes the filter.
 */
export const setFilterValues = (collectionId, key, values) => {
	const filters = { ...(state.get(collectionId) || {}) };
	if (values.length) {
		filters[key] = values;
	} else {
		delete filters[key];
	}
	state.set(collectionId, filters);
};

/**
 * The picked values of every product collection together, as in the URL.
 *
 * @returns {object} e.g. { category: ['1', '2'], sort: ['title'] }
 */
export const getPicked = () => {
	const picked = {};
	state.forEach((filters) => Object.assign(picked, filters));
	return picked;
};

/**
 * A filter's values in the URL (?filter[category]=1,2), the state of the page load.
 *
 * @param {string} key
 * @returns {string[]}
 */
export const getUrlValues = (key) => {
	const value = new URL(window.location.href).searchParams.get(`${URL_PARAM}[${key}]`);
	return value ? value.split(',').filter(Boolean) : [];
};

/**
 * Replaces the filter params in the URL with the picked values of every collection, without reloading.
 */
export const updateUrl = () => {
	const url = new URL(window.location.href);

	[...url.searchParams.keys()]
		.filter((key) => key.startsWith(`${URL_PARAM}[`))
		.forEach((key) => url.searchParams.delete(key));

	// Results change, so the old page number no longer applies.
	url.searchParams.delete('page');

	// ponytail: one URL param per key; two collections filtered by the same key share it on a reload.
	// Namespace the param by collection id if a page ever needs both.
	state.forEach((filters) => {
		Object.keys(filters).forEach((key) => url.searchParams.set(`${URL_PARAM}[${key}]`, filters[key].join(',')));
	});

	window.history.replaceState(window.history.state, '', url);
};
