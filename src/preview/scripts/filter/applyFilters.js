/** What happens when a filter changes. */
import { getCollections, getTargetCollections, reloadCollection } from './collections';
import { getCollectionFilters, updateUrl } from './selection';
import { rerenderOptions } from './options';
import { syncCopies } from './sync';

/**
 * Applies the filters of a changed wrapper: its copies in other filter sections, URL, its product
 * collections and its own options.
 *
 * @param {HTMLElement} wrapper
 */
export const applyFilters = (wrapper) => {
	const copies = syncCopies(wrapper);
	updateUrl();

	getTargetCollections(wrapper).forEach((collectionId) => {
		const config = getCollections()[collectionId];
		if (!config) return;

		config.externalFilters = getCollectionFilters(collectionId);
		reloadCollection(collectionId);
	});

	rerenderOptions(wrapper);
	copies.forEach(rerenderOptions);
};
