export const removeHyphenAndCapitalize = (value) => {
	const words = (value || '').replace(/-/g, ' ');
	return words.charAt(0).toUpperCase() + words.slice(1);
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

const getAncestorSettings = (element, name, type) => {
	let ancestor = element?.parentId ? window.kirki.getCanvasElement(element.parentId) : null;
	while (ancestor) {
		if (ancestor.name === name && ancestor.properties?.type === type) {
			return ancestor.properties?.settings || {};
		}
		ancestor = ancestor.parentId ? window.kirki.getCanvasElement(ancestor.parentId) : null;
	}
	return {};
};

export const getVariantSettings = (element) => getAncestorSettings(element, 'kirki-ecom-item', 'variant');
export const getGallerySettings = (element) => getAncestorSettings(element, 'kirki-ecom-items', 'gallery');
export const getCartItemSettings = (element) => getAncestorSettings(element, 'kirki-ecom-item', 'cart');
export const getRatingSettings = (element) => getAncestorSettings(element, 'kirki-ecom-wrapper', 'rating');
