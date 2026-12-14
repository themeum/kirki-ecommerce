import React from 'react';

const { kirki } = window;
const { Label, Wrapper, Select } = kirki.molecules;
const { useState } = kirki.hooks;
const { __ } = window.wp.i18n;

const PRODUCTS_TYPE = 'kirki_ecommerce_products';

/**
 * Kirki keeps ?q= for a collection on page load only when a block holds its search link
 * (properties.dynamicContent.related / relatedCollection, HelperFunctions::collect_search_related_collection_ids()).
 * The search box keeps it equal to its collectionFilter.collectionId. Called only on a user change (the Collection
 * setting), so rendering the canvas never changes the page. A copied box keeps the old relatedCollection (Kirki
 * relinks collectionFilter only); search.js initSearch() still searches every product collection, so results stay
 * correct.
 *
 * @param {string} elementId A kirki-ecom-action of type product-search.
 */
export const syncSearchLink = (elementId) => {
	const properties = kirki.getCanvasElement(elementId)?.properties || {};
	const collectionId = properties.collectionFilter?.collectionId || '';
	if ((properties.dynamicContent?.relatedCollection || '') === collectionId) return;

	kirki.updateElementProperties(elementId, {
		dynamicContent: collectionId ? { related: true, relatedCollection: collectionId } : undefined,
	});
};

/** @returns {Array<{value: string, title: string}>} The product collections of the page. */
const getProductCollections = () => {
	const collections = [];
	const queue = [...(kirki.getCanvasElement('body')?.children || [])];

	while (queue.length) {
		const element = kirki.getCanvasElement(queue.shift());
		if (!element) continue;
		if (element.name === 'collection' && element.properties?.dynamicContent?.collectionType === PRODUCTS_TYPE) {
			collections.push({ value: element.id, title: element.customTitle || element.title || element.id });
		}
		queue.push(...(element.children || []));
	}

	return collections;
};

/**
 * "Collection" of a product search box: the product collection it searches (properties.collectionFilter.collectionId),
 * or every product collection of the page. Rendered by Renderers/Actions/ProductSearchAction.php.
 */
const ProductSearchSettings = () => {
	const elementId = kirki.getSelectedElementId();
	// The store update does not re-render the right panel by itself.
	const [collectionId, setCollectionId] = useState(
		kirki.getCanvasElement(elementId)?.properties?.collectionFilter?.collectionId || '',
	);
	const options = [{ value: '', title: __('All product collections', 'kirki-ecommerce') }, ...getProductCollections()];

	const onChange = (_event, value) => {
		const collectionFilter = kirki.getCanvasElement(elementId)?.properties?.collectionFilter || {};
		kirki.updateElementProperties(elementId, {
			collectionFilter: { ...collectionFilter, type: 'search', key: 'q', collectionId: value },
		});
		syncSearchLink(elementId);
		setCollectionId(value);
	};

	return (
		<Wrapper type="l-s">
			<Label name={__('Collection', 'kirki-ecommerce')} />
			<Select value={collectionId} options={options} onChange={onChange} />
		</Wrapper>
	);
};

export default ProductSearchSettings;
