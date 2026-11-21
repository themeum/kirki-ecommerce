import { updateElementsStyles } from '../../../utils';

const { kirki } = window;

const ITEMS_ELEMENT = 'kirki-ecom-items';
const ITEM_ELEMENT = 'kirki-ecom-item';
const STRIP_TYPE = 'product-images';
const THUMBNAIL_TYPE = 'product-image';

const AUTO = { value: 'auto', unit: 'auto' };
const FULL = { value: 100, unit: '%' };

const besideMainImage = (direction) => ({
	wrapper: { 'flex-direction': direction, 'max-width': { value: 100, unit: '%' } },
	strip: {
		padding: '2px',
		'flex-direction': 'column',
		width: { value: 132, unit: 'px' },
		height: AUTO,
		'aspect-ratio': 'auto',
		contain: 'size',
		'overflow-x': 'hidden',
		'overflow-y': 'auto',
	},
	thumbnail: {
		width: FULL,
		height: AUTO,
		overflow: 'hidden',
		'flex-grow': 0,
		'flex-shrink': 0,
		'flex-basis': AUTO,
	},
});

const STRIP_LAYOUTS = {
	left: besideMainImage('row'),
	right: besideMainImage('row-reverse'),
	bottom: {
		// The strip comes before the main image in the asset, so reversing puts the image on top.
		wrapper: { 'flex-direction': 'column-reverse', 'max-width': { value: 552, unit: 'px' } },
		strip: {
			padding: '2px',
			'flex-direction': 'row',
			width: FULL,
			height: { value: 132, unit: 'px' },
			contain: 'size',
			'overflow-x': 'auto',
			'overflow-y': 'hidden',
		},
		// Squares sized by the strip's depth, so a thumbnail comes out the same in every position.
		thumbnail: {
			width: AUTO,
			height: FULL,
			overflow: 'hidden',
			'flex-grow': 0,
			'flex-shrink': 0,
			'flex-basis': AUTO,
		},
	},
};

/** The strip somewhere under the gallery, with the row holding it and its thumbnails. */
const collectStripParts = (galleryId) => {
	const findStrip = (elementId) => {
		const element = kirki.getCanvasElement(elementId);
		if (!element) {
			return null;
		}
		if (element.name === ITEMS_ELEMENT && element.properties?.type === STRIP_TYPE) {
			return element;
		}

		return (element.children || []).reduce((found, childId) => found || findStrip(childId), null);
	};

	const strip = findStrip(galleryId);
	if (!strip) {
		return null;
	}

	return {
		// Only a slider has a row around the strip; without one there is nothing to turn.
		wrapper: strip.parentId === galleryId ? null : strip.parentId,
		strip: strip.id,
		thumbnails: (strip.children || []).filter((id) => {
			const child = kirki.getCanvasElement(id);
			return child?.name === ITEM_ELEMENT && child.properties?.type === THUMBNAIL_TYPE;
		}),
	};
};

export const applyGalleryStripType = (galleryId, stripType) => {
	const layout = STRIP_LAYOUTS[stripType];
	const parts = layout && collectStripParts(galleryId);
	if (!parts) {
		return;
	}

	updateElementsStyles([
		{ elementId: parts.wrapper, attributes: layout.wrapper },
		{ elementId: parts.strip, attributes: layout.strip },
		...parts.thumbnails.map((elementId) => ({ elementId, attributes: layout.thumbnail })),
	]);
};
