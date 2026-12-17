import { isShownOnViewport } from '../../preview/scripts/filter/viewport';

export const getDrawerViewport = (properties, viewports) => {
	const { settings } = properties ?? {};
	return settings?.drawerBreakpoint || (viewports?.tablet ? 'tablet' : 'md');
};

const getDrawerViewportWidth = (id, viewports) => viewports?.[id]?.value;

export const isDrawerVisibleOnCanvas = (node, showOn, viewports, activeDevice) => {
	const frameId = node.ownerDocument.defaultView?.frameElement?.id;
	const frameDevice = frameId?.startsWith('iframe-') && frameId !== 'iframe-kirki-canvas' ? frameId.slice(7) : null;
	const device = node.closest('[data-device-id]')?.dataset.deviceId || frameDevice || activeDevice;
	const width = device === 'md' ? Infinity : getDrawerViewportWidth(device, viewports);
	return isShownOnViewport(showOn, width, viewports);
};
