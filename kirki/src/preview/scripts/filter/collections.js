/** The collections the filters apply to, and their re-render. */
import kirkiPreview, { restartSlider } from '../../kirki';
import { getGlobalAsset, globalAssetSelector } from '../globalAssets/globalAssets';
import { DELETE_REVIEW_SELECTOR, PRODUCTS_TYPE, REVIEWS_TYPE } from './constants';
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
 * The collections a filter applies to, wherever the filter is on the page: the one its
 * data-collection-id links (properties.collectionFilter.collectionId), of any source (products, reviews),
 * or every product collection of the page when it has no link or the linked one is not on the page
 * (e.g. a filter inside a library asset).
 *
 * @param {HTMLElement} wrapper
 * @returns {string[]}
 */
export const getTargetCollections = (wrapper) => {
	const linked = wrapper.dataset.collectionId;
	return linked && getCollections()[linked] ? [linked] : getProductCollections();
};

/** @returns {string[]} Every product collection of the page, dynamic product sliders included. */
export const getProductCollections = () => {
	const collections = getCollections();
	return Object.keys(collections).filter((id) => collections[id]?.collectionType === PRODUCTS_TYPE);
};

/**
 * @param {Object<string, string|number>} [params] Extra URL params, e.g. { review_page: 2 }.
 * @returns {Promise<Document>} The current page as the server renders it now, with the URL's filters.
 */
export const fetchFreshPage = async (params = {}) => {
	const url = new URL(window.location.href);
	Object.entries(params).forEach(([name, value]) => url.searchParams.set(name, value));
	const response = await fetch(url, { credentials: 'same-origin', cache: 'no-store' });
	if (!response.ok) throw new Error(`Could not reload the page: ${response.status}`);
	const fresh = new DOMParser().parseFromString(await response.text(), 'text/html');

	// A new review, a different sort or the next page can introduce the first Delete button.
	// Its popup is in the footer, outside the collection we copy into the page.
	const popupAssetId = fresh.querySelector(DELETE_REVIEW_SELECTOR)?.dataset.ecomPopup;
	if (popupAssetId && !getGlobalAsset(popupAssetId)) {
		const asset = fresh.querySelector(globalAssetSelector(popupAssetId));
		if (asset) document.body.appendChild(asset);
	}

	return fresh;
};

/**
 * Puts a freshly rendered collection element in place of the one on the page.
 *
 * The page only has CSS for the elements it first rendered (e.g. not for the empty state when it had items), so
 * the fresh styles go inside the collection. The next swap replaces them.
 *
 * @param {string} collectionId
 * @param {ParentNode} fresh The fresh page or response.
 */
const swapCollection = (collectionId, fresh) => {
	const next = fresh.querySelector(`[${DATA_ATTRIBUTE_FOR_ELEMENT_ID}="${CSS.escape(collectionId)}"]`);
	if (!next) return;
	const node = document.importNode(next, true);
	// Copies: review.js swaps several collections from one fresh page.
	const styles = Array.from(fresh.querySelectorAll('style[data^="kirki-element-styles"]'));
	node.prepend(...styles.filter((style) => !next.contains(style)).map((style) => document.importNode(style, true)));
	getHTMLElementByID(collectionId, false)?.replaceWith(node);
	maybeInitiateCollectionPagination(collectionId);
	initPreviewScripts(node, window);
	restartSlider(collectionId);
};

/**
 * Re-renders a collection with its current externalFilters.
 *
 * A review collection sits on a product page, which Kirki's collection endpoint cannot render (the page has no
 * context, so the endpoint answers 403). It is taken from the page itself: the server reads the URL's
 * filter[...] params, so the fresh page holds page 1 with the picked filters.
 *
 * @param {string} collectionId
 * @param {Document} [page] A fresh page (fetchFreshPage) to take a review collection from, instead of fetching one.
 */
export const reloadCollection = async (collectionId, page) => {
	const collectionConfig = getCollections()[collectionId];
	const collectionElement = getHTMLElementByID(collectionId, false);
	if (!collectionConfig || !collectionElement) return;

	if (REVIEWS_TYPE === collectionConfig.collectionType) {
		const stillLatest = isLatest(collectionId);
		const fresh = page || (await fetchFreshPage());
		if (!stillLatest()) return;
		swapCollection(collectionId, fresh);
		return;
	}

	const stillLatest = isLatest(collectionId);
	const html = await handleCollectionApiCall({ pageNo: 1, collectionId, collectionConfig, collectionElement });
	if (!stillLatest() || !html || typeof html !== 'string') return;

	const div = document.createElement('div');
	div.innerHTML = html;

	// The response is the whole collection element, plus its styles next to it.
	swapCollection(collectionId, div);
};
