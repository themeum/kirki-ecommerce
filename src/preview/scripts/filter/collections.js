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
 * Product collections a filter applies to: the one it was added from, or every product
 * collection on the page when it has none (or that one is gone).
 *
 * @param {HTMLElement} wrapper
 * @returns {string[]}
 */
export const getTargetCollections = (wrapper) => {
	const collections = getCollections();
	const linked = wrapper.dataset.collectionId;

	if (linked && collections[linked]) {
		return [linked];
	}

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
