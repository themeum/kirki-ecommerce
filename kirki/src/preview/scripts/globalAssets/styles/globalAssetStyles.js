/**
 * Visual state of a global asset container. The CSS for every attribute set here is in
 * globalAssets.scss next to this file.
 *
 * - hidden / data-open      open or closed
 * - data-enter              the container is animating in
 * - data-closing            sliding back out on its dismiss time: the container plays its entrance
 *                           animation in reverse, then hideAsset hides it (animationend)
 * - data-loading            the live content is being fetched
 * - data-animation          the animation the asset's anchors call for, e.g. 'slide-from-top'
 * - data-overlay            the wrapper's overlayBackground setting is on
 * - data-close-button       'false' hides the close buttons (closeButton / overlayCloseBtn setting)
 * - data-dismiss            the loading indicator at the bottom of the toast that animates in dismiss time (add to cart toast)
 * - data-position-x/y       the wrapper's saved viewport anchors
 * - data-offset-y-both      the saved vertical offset is applied to both edges
 * - --kirki-ecom-offset-x/y the wrapper's saved position offsets
 */
import { getSettings } from '../settings';

const POSITION_UNITS = ['px', '%', 'vw', 'vh'];

const POSITIONS_X = ['left', 'center', 'right'];
const POSITIONS_Y = ['top', 'center', 'bottom'];

const SLIDE_FROM_LEFT = 'slide-from-left';
const SLIDE_FROM_RIGHT = 'slide-from-right';
const SLIDE_FROM_TOP = 'slide-from-top';
const SLIDE_FROM_BOTTOM = 'slide-from-bottom';
const ZOOM = 'zoom';

const POSITION_ANIMATIONS = {
	'left-top': SLIDE_FROM_LEFT,
	'left-center': SLIDE_FROM_LEFT,
	'left-bottom': SLIDE_FROM_LEFT,
	'center-top': SLIDE_FROM_TOP,
	'center-center': ZOOM,
	'center-bottom': SLIDE_FROM_BOTTOM,
	'right-top': SLIDE_FROM_TOP,
	'right-center': SLIDE_FROM_RIGHT,
	'right-bottom': SLIDE_FROM_BOTTOM,
};

const SIDE_PANELS = ['floating-cart', 'quick-view-side-panel'];

// Add an asset ID here to apply its saved offsetY to both
// top and bottom and limit its height to the available space.
const BOTH_VERTICAL_OFFSET_ASSETS = ['quick-view-card-overlay'];

const ASSET_ATTRIBUTE = 'kirki-ecom-global-asset';

const positionOffset = (offset) => {
	const value = Number(offset?.value);
	const unit = POSITION_UNITS.includes(offset?.unit) ? offset.unit : 'px';
	return `${Number.isFinite(value) ? value : 0}${unit}`;
};

/**
 * @param {HTMLElement} container
 * @param {string} positionX left | center | right
 * @param {string} positionY top | center | bottom
 * @returns {string} The animation the position calls for, read by globalAssets.scss.
 */
const positionAnimation = (container, positionX, positionY) => {
	const isSidePanel = SIDE_PANELS.includes(container.getAttribute(ASSET_ATTRIBUTE));

	if (isSidePanel && positionX === 'left') {
		return SLIDE_FROM_LEFT;
	}

	if (isSidePanel && positionX === 'right') {
		return SLIDE_FROM_RIGHT;
	}

	return POSITION_ANIMATIONS[`${positionX}-${positionY}`];
};

/**
 * Copies the asset's style settings (its wrapper's data-ecom-settings) and position to the
 * container, where the CSS reads them. Quick view wrappers name their close button setting
 * overlayCloseBtn. Called on open (the footer copy) and again after the live content is loaded.
 *
 * @param {HTMLElement} container
 */
export const applySettingsStyles = (container) => {
	const settings = getSettings(container);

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

	const position = settings.position || {};
	const positionX = POSITIONS_X.includes(position.x) ? position.x : 'center';
	const positionY = POSITIONS_Y.includes(position.y) ? position.y : 'center';

	const hasBothOffsets = BOTH_VERTICAL_OFFSET_ASSETS.includes(container.getAttribute(ASSET_ATTRIBUTE));
	container.toggleAttribute('data-offset-y-both', hasBothOffsets);

	container.dataset.positionX = positionX;
	container.dataset.positionY = positionY;
	container.style.setProperty('--kirki-ecom-offset-x', positionOffset(position.offsetX));
	container.style.setProperty('--kirki-ecom-offset-y', positionOffset(position.offsetY));

	container.dataset.animation = positionAnimation(container, positionX, positionY);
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
	const hide = () => {
		container.hidden = true;
		delete container.dataset.open;
		delete container.dataset.enter;
		delete container.dataset.closing;
	};

	if (!animate) {
		hide();
		return;
	}

	container.dataset.closing = '';

	if (!container.getAnimations().length) {
		hide();
		return;
	}

	const onAnimationEnd = (event) => {
		// The asset's own markup may animate too, and those events bubble up to the container.
		if (event.target !== container) {
			return;
		}

		container.removeEventListener('animationend', onAnimationEnd);

		if (container.dataset.closing !== undefined) {
			hide();
		}
	};

	container.addEventListener('animationend', onAnimationEnd);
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
