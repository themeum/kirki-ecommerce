/** What happens when a filter changes. */
import { getCollections, getTargetCollections, reloadCollection } from './collections';
import { setFilterValues, getFilters, updateUrl } from './store';
import { getWrapperSelection } from './selection';
import { rerenderOptions } from './options';
import { getCopies, writeSelection } from './sync';

/**
 * Applies a changed filter: the store, its copies, the URL, its product collections and the options
 * of the filter and its copies.
 *
 * @param {HTMLElement} wrapper
 */
export const applyFilters = (wrapper) => {
	const values = getWrapperSelection(wrapper);
	const copies = getCopies(wrapper);

	copies.forEach((copy) => writeSelection(copy, values));

	getTargetCollections(wrapper).forEach((collectionId) => {
		setFilterValues(collectionId, wrapper.dataset.filterKey, values);
		getCollections()[collectionId].externalFilters = getFilters(collectionId);
		reloadCollection(collectionId);
	});
	updateUrl();

	rerenderOptions(wrapper);
	copies.forEach(rerenderOptions);
};
