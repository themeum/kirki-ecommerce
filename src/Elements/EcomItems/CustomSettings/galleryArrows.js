import { getGallerySettings } from '../../utils';

const { kirki } = window;

const ARROW_TYPES = ['previous-image', 'next-image'];
const NONE = 'none';

export const isArrowAction = (element) =>
	element?.name === 'kirki-ecom-action' && ARROW_TYPES.includes(element?.properties?.type);

const arrowSamples = (element) => {
	const parent = element?.parentId ? kirki.getCanvasElement(element.parentId) : null;

	return (parent?.children || [])
		.map((childId) => kirki.getCanvasElement(childId))
		.filter((child) => child?.name === element.name && child?.properties?.type === element.properties?.type);
};

export const isActiveArrowSample = (element) => {
	const chosen = getGallerySettings(element).arrowIconName || '';
	if (chosen === NONE) {
		return false;
	}

	const samples = arrowSamples(element);

	const match = chosen ? samples.find((s) => (s.properties?.settings?.arrowIcon || '') === chosen) : undefined;

	return (match || samples[0])?.id === element.id;
};
