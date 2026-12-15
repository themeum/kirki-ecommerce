export const getDrawerViewport = (properties, viewports) => {
	const { settings } = properties ?? {};
	return settings?.drawerBreakpoint || (viewports?.tablet ? 'tablet' : 'md');
};

export const getDrawerViewportWidth = (id, viewports) => viewports?.[id]?.value;

export const isDrawerViewportVisible = (showOn, width = window.innerWidth, viewports = window.kirkiViewports) =>
	showOn === 'md' || width <= getDrawerViewportWidth(showOn, viewports);
