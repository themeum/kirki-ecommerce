export const removeHyphenAndCapitalize = (value) => {
	const words = (value || '').replace(/-/g, ' ');
	return words.charAt(0).toUpperCase() + words.slice(1);
};

export const getVariantSettings = (element) => {
	let ancestor = element?.parentId ? window.kirki.getCanvasElement(element.parentId) : null;
	while (ancestor) {
		if (ancestor.name === 'kirki-ecom-item' && ancestor.properties?.type === 'variant') {
			return ancestor.properties?.settings || {};
		}
		ancestor = ancestor.parentId ? window.kirki.getCanvasElement(ancestor.parentId) : null;
	}
	return {};
};

export const getGallerySettings = (element) => {
	let ancestor = element?.parentId ? window.kirki.getCanvasElement(element.parentId) : null;
	while (ancestor) {
		if (ancestor.name === 'kirki-ecom-items' && ancestor.properties?.type === 'gallery') {
			return ancestor.properties?.settings || {};
		}
		ancestor = ancestor.parentId ? window.kirki.getCanvasElement(ancestor.parentId) : null;
	}
	return {};
};
