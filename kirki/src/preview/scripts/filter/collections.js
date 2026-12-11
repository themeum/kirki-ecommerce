/** The product collections the filters apply to, and their re-render. */
import kirkiPreview from '../../kirki';
import { PRODUCTS_TYPE } from './constants';
import { isLatest } from './latestRequest';

const {
	DATA_ATTRIBUTE_FOR_ELEMENT_ID,
	getHTMLElementByID,
	getOwnElementConfig,
	initPreviewScripts,
	handleCollectionApiCall,
	maybeInitiateCollectionPagination,
} = kirkiPreview;

export const getCollections = () => getOwnElementConfig('kirkiCollections') || {};

/**
 * The product collections a filter applies to, wherever the filter is on the page: the one its
 * data-collection-id links (properties.collectionFilter.collectionId), or every product collection of
 * the page when it has no link or the linked one is not on the page (e.g. a filter inside a library
 * asset). Other collection types are never filtered.
 *
 * @param {HTMLElement} wrapper
 * @returns {string[]}
 */
export const getTargetCollections = (wrapper) => {
	const linked = wrapper.dataset.collectionId;
	return getCollections()[linked]?.collectionType === PRODUCTS_TYPE ? [linked] : getProductCollections();
};

/** @returns {string[]} Every product collection of the page. */
export const getProductCollections = () => {
	const collections = getCollections();
	return Object.keys(collections).filter((id) => collections[id]?.collectionType === PRODUCTS_TYPE);
};

/**
 * Re-renders a product collection with its current externalFilters.
 *
 * @param {string} collectionId
 */
export const reloadCollection = async (collectionId) => {
	const collectionConfig = getCollections()[collectionId];
	const collectionElement = getHTMLElementByID(collectionId, false);
	if (!collectionConfig || !collectionElement) return;

	const stillLatest = isLatest(collectionId);
	const html = await handleCollectionApiCall({ pageNo: 1, collectionId, collectionConfig, collectionElement });
	if (!stillLatest() || !html || typeof html !== 'string') return;

	const div = document.createElement('div');
	div.innerHTML = html;

	// The response is the whole collection element (plus its styles); the first match is the collection.
	const newCollectionElement = div.querySelector(`[${DATA_ATTRIBUTE_FOR_ELEMENT_ID}="${collectionId}"]`);
	if (!newCollectionElement) return;

	getHTMLElementByID(collectionId, false)?.replaceWith(newCollectionElement);
	maybeInitiateCollectionPagination(collectionId);
	initPreviewScripts(newCollectionElement, window);
};
