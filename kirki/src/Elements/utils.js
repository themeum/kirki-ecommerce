export const removeHyphenAndCapitalize = (value) => {
	const words = (value || '').replace(/-/g, ' ');
	return words.charAt(0).toUpperCase() + words.slice(1);
};

/** Collections whose items are products: the product collection and the mini wishlist's collection. */
const PRODUCT_COLLECTIONS = ['kirki_ecommerce_products', 'kirki_ecommerce_wishlist'];

/**
 * The product a canvas element is shown for: the product collection item it is in, or on the product details
 * template, outside a collection, the product picked in its item selector (templateEditContext).
 *
 * @param {object} props The element component's props.
 * @returns {string|number|null}
 */
export const getCanvasProductId = (props) => {
	const { collectionItem, collectionProperties } = props;
	const templateItem = window.kirki.getDynamicContentInfo(props).templateEditContext;
	if (!collectionItem && templateItem?.collectionType === 'kirki_ecommerce_products') return templateItem.id;
	return PRODUCT_COLLECTIONS.includes(collectionProperties?.collectionType) ? collectionItem?.id : null;
};

export const updateElementsStyles = (updates = []) => {
	const { kirki } = window;
	const data = updates
		.filter(({ elementId, attributes }) => elementId && Object.keys(attributes || {}).length)
		.map(({ elementId, attributes }) => ({
			elementId,
			attributes,
			styleBlockId: kirki.getElementStyleBlockId(elementId),
		}));

	if (!data.length) return;

	kirki.updateUncontrolElementsStyleAttributes({
		data,
		options: {
			viewport: kirki.getActiveViewportName(),
			REDUX_CHANGE_SYNC_FORCEFULLY: true,
			DISABLE_REALTIME_CSS_UPDATE: true,
		},
	});
};

export function* getParentElements(element) {
	const visited = new Set();
	let ancestor = element?.parentId ? window.kirki.getCanvasElement(element.parentId) : null;
	while (ancestor?.id && !visited.has(ancestor.id)) {
		visited.add(ancestor.id);
		yield ancestor;
		ancestor = ancestor.parentId ? window.kirki.getCanvasElement(ancestor.parentId) : null;
	}
}

const getAncestorSettings = (element, name, type) => {
	for (const ancestor of getParentElements(element)) {
		if (ancestor.name === name && ancestor.properties?.type === type) {
			return ancestor.properties?.settings || {};
		}
	}
	return {};
};

export const getVariantSettings = (element) => getAncestorSettings(element, 'kirki-ecom-item', 'variant');
export const getGallerySettings = (element) => getAncestorSettings(element, 'kirki-ecom-items', 'gallery');
export const getCartItemSettings = (element) => getAncestorSettings(element, 'kirki-ecom-item', 'cart');
export const getRatingSettings = (element) => getAncestorSettings(element, 'kirki-ecom-wrapper', 'rating');
