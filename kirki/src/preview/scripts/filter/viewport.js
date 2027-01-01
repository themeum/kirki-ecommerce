/**
 * Whether a control is visible at a viewport width. Viewport definitions come from Kirki.
 * `md` is the unrestricted desktop viewport used by the editor and filter controls.
 *
 * @param {string} showOn
 * @param {number} width
 * @param {object} [viewports]
 * @returns {boolean}
 */
export const isShownOnViewport = (showOn, width, viewports = window.kirkiViewports) => {
	if (!showOn || showOn === 'md') return true;
	const viewport = viewports?.[showOn];
	return Boolean(viewport) && width <= viewport.value;
};
