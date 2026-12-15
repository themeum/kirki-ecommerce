import { getDrawerViewportWidth, isDrawerViewportVisible } from '../../preview/scripts/filter/filterDrawerViewport';

export const isDrawerVisibleOnCanvas = (node, showOn, viewports, activeDevice) => {
	const frameId = node.ownerDocument.defaultView?.frameElement?.id;
	const frameDevice = frameId?.startsWith('iframe-') && frameId !== 'iframe-kirki-canvas' ? frameId.slice(7) : null;
	const device = node.closest('[data-device-id]')?.dataset.deviceId || frameDevice || activeDevice;
	const width = device === 'md' ? Infinity : getDrawerViewportWidth(device, viewports);
	return isDrawerViewportVisible(showOn, width, viewports);
};
