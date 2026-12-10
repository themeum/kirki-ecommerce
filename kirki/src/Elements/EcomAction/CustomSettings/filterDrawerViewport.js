const FALLBACK_WIDTHS = { tablet: 991, mobileLandscape: 767, mobile: 575 };

export const getDrawerViewport = (properties, viewports) => {
	const targets = properties?.interactions?.elementAsTrigger?.click?.custom?.[0]?.data;
	return properties?.settings?.navButtonViewPort ||
		(Object.keys(targets || {}).length && viewports.tablet ? 'tablet' : 'md');
};

const getDrawerViewportWidth = (id, viewports) => viewports?.[id]?.value ?? FALLBACK_WIDTHS[id];

export const isDrawerViewportVisible = (showOn, width, viewports) =>
	showOn === 'md' || width <= getDrawerViewportWidth(showOn, viewports);

export const isDrawerVisibleOnCanvas = (node, showOn, viewports, activeDevice) => {
	const frameId = node.ownerDocument.defaultView?.frameElement?.id;
	const frameDevice = frameId?.startsWith('iframe-') && frameId !== 'iframe-kirki-canvas' ? frameId.slice(7) : null;
	const device = node.closest('[data-device-id]')?.dataset.deviceId || frameDevice || activeDevice;
	const width = device === 'md' ? Infinity : getDrawerViewportWidth(device, viewports);
	return isDrawerViewportVisible(showOn, width, viewports);
};
