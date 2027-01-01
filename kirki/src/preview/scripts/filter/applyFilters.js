/** What happens when filters change. */
import { getCollections, getTargetCollections, reloadCollection } from './collections';
import { setFilterValues, getFilters, updateUrl } from './store';
import { getWrapperSelection } from './selection';
import { rerenderOptions } from './options';
import { getCopies, writeSelection } from './sync';
import { getWaitingScope } from './panel';
import { refreshSummaries } from './summary';
import { WRAPPER_SELECTOR } from './constants';

/**
 * Reloads these product collections with the store's values, then the URL, chips and counts follow.
 *
 * @param {Set<string>} collectionIds
 */
const reloadCollections = (collectionIds) => {
	// The URL first: a review collection reloads from the page at this URL (collections.js).
	updateUrl();
	collectionIds.forEach((collectionId) => {
		getCollections()[collectionId].externalFilters = getFilters(collectionId);
		reloadCollection(collectionId);
	});
	refreshSummaries();
};

/**
 * Applies the values these filters show: the store, their copies anywhere on the page, the URL, their
 * product collections (each reloaded once), and the options of the filters and their copies.
 *
 * @param {HTMLElement[]} wrappers
 */
export const applyFilters = (wrappers) => {
	const collectionIds = new Set();

	wrappers.forEach((wrapper) => {
		const values = getWrapperSelection(wrapper);
		const copies = getCopies(wrapper);
		copies.forEach((copy) => writeSelection(copy, values));

		getTargetCollections(wrapper).forEach((collectionId) => {
			setFilterValues(collectionId, wrapper.dataset.filterKey, values);
			collectionIds.add(collectionId);
		});

		rerenderOptions(wrapper);
		copies.forEach(rerenderOptions);
	});

	reloadCollections(collectionIds);
};

/**
 * A change in these filters (one filter, or filters of one scope): covered by a shown Apply button it
 * stays a draft, which the filters' options, chips and counts show; otherwise it applies.
 *
 * @param {HTMLElement[]} wrappers
 */
export const changeFilters = (wrappers) => {
	const scope = wrappers.length ? getWaitingScope(wrappers[0]) : null;
	if (!scope) {
		applyFilters(wrappers);
		return;
	}

	wrappers.forEach((wrapper) => {
		// Its copies waiting for the same Apply show the draft too, so Apply reads the same values from all.
		const values = getWrapperSelection(wrapper);
		getCopies(wrapper)
			.filter((copy) => scope.contains(copy))
			.forEach((copy) => {
				writeSelection(copy, values);
				rerenderOptions(copy);
			});
		rerenderOptions(wrapper);
	});
	// The whole page: an Apply button or result count may sit outside the scope.
	refreshSummaries();
};

/**
 * Sets filter values in the store, for changes made outside the filters (a chip, Clear all outside a
 * panel); the filters showing them follow.
 *
 * @param {{collectionId: string, key: string, values: string[]}[]} changes
 */
export const applyValues = (changes) => {
	const collectionIds = new Set();

	changes.forEach(({ collectionId, key, values }) => {
		setFilterValues(collectionId, key, values);
		collectionIds.add(collectionId);

		document.querySelectorAll(WRAPPER_SELECTOR).forEach((wrapper) => {
			if (wrapper.dataset.filterKey === key && getTargetCollections(wrapper).includes(collectionId)) {
				writeSelection(wrapper, values);
				rerenderOptions(wrapper);
			}
		});
	});

	reloadCollections(collectionIds);
};
