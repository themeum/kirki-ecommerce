import { INDICATOR_PROPERTIES } from './indicatorProperties';
import { indicatorPositionAttributes } from '../utils';
import { getGallerySettings, updateElementsStyles } from '../../../utils';

const { kirki } = window;

const META_ELEMENT = 'kirki-ecom-meta';
const INDICATOR_TYPE = 'gallery-indicator';
const NONE = 'none';

export const isIndicatorMeta = (element) =>
	element?.name === META_ELEMENT && element?.properties?.type === INDICATOR_TYPE;

export const isIndicatorHidden = (element) =>
	isIndicatorMeta(element) && (getGallerySettings(element).indicatorIconName || '') === NONE;

const collectIndicators = (elementId) => {
	const element = kirki.getCanvasElement(elementId);
	if (!element) {
		return [];
	}

	if (isIndicatorMeta(element)) {
		return [{ id: element.id, iconIds: element.children || [] }];
	}

	return (element.children || []).flatMap(collectIndicators);
};

const addIndicatorIcon = (indicatorName, parentId) => {
	const icon = INDICATOR_PROPERTIES[indicatorName];
	if (!icon?.type) {
		return;
	}

	const properties =
		icon.type === 'svg'
			? { tag: 'svg', svgOuterHtml: icon.data, name: 'Indicator', manualDelete: false }
			: { tag: 'span', contents: [icon.data], manualDelete: false };

	kirki.addElement({
		name: icon.type,
		parentId,
		index: 0,
		properties,
		changeSelectedElement: false,
		styleVariant: icon.styleVariant,
	});
};

export const applyGalleryIndicatorPosition = (galleryId, position) => {
	const attributes = indicatorPositionAttributes(position);

	updateElementsStyles(collectIndicators(galleryId).map(({ id }) => ({ elementId: id, attributes })));
};

export const applyGalleryIndicatorIcon = (galleryId, indicatorName) => {
	if (indicatorName === NONE) {
		return;
	}

	collectIndicators(galleryId).forEach(({ id, iconIds }) => {
		const icon = INDICATOR_PROPERTIES[indicatorName];
		if (!icon?.type) {
			return;
		}

		const [iconId] = iconIds;
		const onlyIcon = iconIds.length === 1 ? kirki.getCanvasElement(iconId) : null;

		// An svg replacing a lone svg only needs new markup: the element keeps its id and styling.
		if (icon.type === 'svg' && onlyIcon?.name === 'svg') {
			kirki.updateElementProperties(iconId, { svgOuterHtml: icon.data });
			return;
		}

		iconIds.forEach((strayId) => {
			kirki.deleteElement({ elementId: strayId, forceDelete: true, changeElementSelector: false });
		});

		addIndicatorIcon(indicatorName, id);
	});
};
