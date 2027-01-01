import { ARROW_ICON_STYLE_VARIANT, ARROW_PROPERTIES } from './arrowProperties';
import { getGallerySettings } from '../../../utils';

const { kirki } = window;

const ACTION_ELEMENT = 'kirki-ecom-action';
const NONE = 'none';

const ARROW_POSITIONS = {
	'previous-image': 'left',
	'next-image': 'right',
};

const ARROW_TYPES = Object.keys(ARROW_POSITIONS);

export const isArrowAction = (element) =>
	element?.name === ACTION_ELEMENT && ARROW_TYPES.includes(element?.properties?.type);

export const isArrowHidden = (element) =>
	isArrowAction(element) && (getGallerySettings(element).arrowIconName || '') === NONE;

const collectArrows = (elementId) => {
	const element = kirki.getCanvasElement(elementId);
	if (!element) {
		return [];
	}

	const position = element.name === ACTION_ELEMENT ? ARROW_POSITIONS[element.properties?.type] : undefined;
	if (position) {
		return [{ id: element.id, iconId: (element.children || [])[0], position }];
	}

	return (element.children || []).flatMap(collectArrows);
};

const addArrowIcon = (arrowName, position, parentId) => {
	const icon = ARROW_PROPERTIES[arrowName]?.[position];
	if (!icon) {
		return;
	}

	const properties =
		icon.type === 'svg'
			? { tag: 'svg', svgOuterHtml: icon.data, name: 'Arrow', manualDelete: false }
			: { tag: 'span', contents: [icon.data], manualDelete: false };

	kirki.addElement({
		name: icon.type,
		parentId,
		index: 0,
		properties,
		changeSelectedElement: false,
		styleVariant: ARROW_ICON_STYLE_VARIANT,
	});
};

export const applyGalleryArrowIcon = (galleryId, arrowName) => {
	if (arrowName === NONE) {
		return;
	}

	collectArrows(galleryId).forEach(({ id, iconId, position }) => {
		const icon = ARROW_PROPERTIES[arrowName]?.[position];
		if (!icon) {
			return;
		}

		const iconElement = iconId ? kirki.getCanvasElement(iconId) : null;

		if (icon.type === 'svg' && iconElement?.name === 'svg') {
			kirki.updateElementProperties(iconId, { svgOuterHtml: icon.data });
			return;
		}

		if (iconId) {
			kirki.deleteElement({ elementId: iconId, forceDelete: true, changeElementSelector: false });
		}

		addArrowIcon(arrowName, position, id);
	});
};
