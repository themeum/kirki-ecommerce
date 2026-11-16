/**
 * Visual state of a global asset container. The CSS for every attribute set here is in
 * globalAssets.scss next to this file.
 *
 * - hidden / data-open      open or closed
 * - data-loading            the live content is being fetched
 * - data-animation          the wrapper's animation setting, e.g. 'slide-up'
 * - data-overlay            the wrapper's overlayBackground setting is on
 * - data-close-button       'false' hides the close buttons (closeButton / overlayCloseBtn setting)
 */
import { getSettings } from '../settings';

/**
 * Copies the asset's style settings (its wrapper's data-ecom-settings) to the container, where the
 * CSS reads them. Quick view wrappers name their settings overlayAnimation and overlayCloseBtn.
 * Called on open (the footer copy) and again after the live content is loaded.
 *
 * @param {HTMLElement} container
 */
export const applySettingsStyles = (container) => {
	const settings = getSettings(container);

	const animation = settings.animation || settings.overlayAnimation;
	if (animation && animation !== 'none') {
		container.dataset.animation = animation;
	} else {
		delete container.dataset.animation;
	}

	if (settings.overlayBackground === true) {
		container.dataset.overlay = '';
	} else {
		delete container.dataset.overlay;
	}

	// Only a saved "off" hides the close buttons, so assets without the setting keep them.
	const closeButton = settings.closeButton ?? settings.overlayCloseBtn;
	if (closeButton === false) {
		container.dataset.closeButton = 'false';
	} else {
		delete container.dataset.closeButton;
	}
};

/** @param {HTMLElement} container */
export const showAsset = (container) => {
	container.hidden = false;
	container.dataset.open = '';
};

/** @param {HTMLElement} container */
export const hideAsset = (container) => {
	container.hidden = true;
	delete container.dataset.open;
};

/**
 * @param {HTMLElement} container
 * @param {boolean} isLoading
 */
export const setLoading = (container, isLoading) => {
	if (isLoading) {
		container.dataset.loading = '';
	} else {
		delete container.dataset.loading;
	}
};
