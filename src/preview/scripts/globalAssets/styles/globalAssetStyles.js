/**
 * Visual state of a global asset container. The CSS for every attribute set here is in
 * globalAssets.scss next to this file.
 *
 * - hidden / data-open      open or closed
 * - data-enter              the live content is animating in
 * - data-closing            sliding back out on its dismiss time: the content plays its entrance
 *                           animation in reverse, then hideAsset hides it (animationend)
 * - data-loading            the live content is being fetched
 * - data-animation          the wrapper's animation setting, e.g. 'slide-up'
 * - data-overlay            the wrapper's overlayBackground setting is on
 * - data-close-button       'false' hides the close buttons (closeButton / overlayCloseBtn setting)
 * - data-dismiss            the loading indicator at the bottom of the toast that animates in dismiss time (add to cart toast)
 * - data-wrapper-type       where the asset sits: 'top-right', 'bottom-center', 'center',
 *                           'side-panel' (the wrapper renderers set it, see EcomWrapper)
 */
import { getSettings, getWrapperType } from '../settings';

/**
 * The asset's own markup. A loaded asset also brings its <style> and <script> (get_style in
 * RendersLibraryAsset), which never animate, so the animated element is never one of those.
 *
 * @param {HTMLElement} container
 * @returns {HTMLElement|null}
 */
const assetContent = (container) => container.querySelector(':scope > *:not(style):not(script)');

/**
 * Copies the asset's style settings (its wrapper's data-ecom-settings) and wrapper type to the
 * container, where the CSS reads them. Quick view wrappers name their settings overlayAnimation
 * and overlayCloseBtn. Called on open (the footer copy) and again after the live content is loaded.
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

	const wrapperType = getWrapperType(container);
	if (wrapperType) {
		container.dataset.wrapperType = wrapperType;
	} else {
		delete container.dataset.wrapperType;
	}
};

/** @param {HTMLElement} container */
export const showAsset = (container) => {
	container.hidden = false;
	container.dataset.open = '';
	// Cancel a dismissal that was still sliding back out (see hideAsset).
	delete container.dataset.closing;
};

/**
 *
 * @param {HTMLElement} container
 */
export const playEnterAnimation = (container) => {
	container.dataset.enter = '';
};

/**
 * this is needed to animate the progressbar underneath the toasts
 * @param {HTMLElement} container
 * @param {number|undefined} seconds The asset's dismiss time, undefined when it never closes by itself.
 */
export const setDismissProgress = (container, seconds) => {
	if (!seconds) {
		delete container.dataset.dismiss;
		container.style.removeProperty('--kirki-ecom-dismiss-duration');
		return;
	}

	container.dataset.dismiss = '';
	container.style.setProperty('--kirki-ecom-dismiss-duration', `${seconds}s`);
};

/**
 * Hides a global asset: straight away, or — when it is left to its dismiss time and has an
 * animation — once it has slid back out the way it came in.
 *
 * @param {HTMLElement} container
 * @param {boolean} [animate] True only for an asset closing on its own dismiss time.
 */
export const hideAsset = (container, animate = false) => {
	const content = assetContent(container);
	const hide = () => {
		container.hidden = true;
		delete container.dataset.open;
		delete container.dataset.enter;
		delete container.dataset.closing;
	};

	if (!animate || !container.dataset.animation || !content) {
		hide();
		return;
	}

	container.dataset.closing = '';

	if (!content.getAnimations().length) {
		hide();
		return;
	}

	const onAnimationEnd = (event) => {
		if (event.target !== content) {
			return;
		}

		content.removeEventListener('animationend', onAnimationEnd);

		if (container.dataset.closing !== undefined) {
			hide();
		}
	};

	content.addEventListener('animationend', onAnimationEnd);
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
