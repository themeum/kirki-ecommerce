/** What happens when a filter changes. */
import { getCollections, getTargetCollections, reloadCollection } from './collections';
import { getCollectionFilters, updateUrl } from './selection';
import { rerenderOptions } from './options';

/**
 * Applies the filters of a changed wrapper: URL, its product collections and its own options.
 *
 * @param {HTMLElement} wrapper
 */
export const applyFilters = (wrapper) => {
	updateUrl();

	getTargetCollections(wrapper).forEach((collectionId) => {
		const config = getCollections()[collectionId];
		if (!config) return;

		config.externalFilters = getCollectionFilters(collectionId);
		reloadCollection(collectionId);
	});

	rerenderOptions(wrapper);
};
