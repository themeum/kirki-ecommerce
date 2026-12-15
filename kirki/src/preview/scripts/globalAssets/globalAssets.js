/**
 * Global assets (Ecommerce/core/GlobalAssets): toasts, banners, carts and panels that an
 * action opens after a click. Each one used on the page sits hidden before </body>:
 *
 *   <div kirki-ecom-global-asset="floating-cart" hidden>...the asset, in its loading state...</div>
 *
 * openGlobalAsset() shows it straight away, then loads the asset with live data from
 * GET /global-assets/{asset} and puts the returned HTML inside.
 *
 * How an asset closes comes from its own settings: the custom settings of its kirki-ecom-wrapper,
 * printed as data-ecom-settings, e.g. {"dismiss":"after-3-seconds","closeOnClickOutside":true}.
 * A click on anything with data-ecom-close inside the asset closes it, and so does Escape.
 *
 * Events, dispatched from the container and bubbling (same naming as kirki:ecom-variant-change):
 * GLOBAL_ASSET_EVENTS.OPEN / CLOSE (src/preview/customEvents.js), detail { assetId }.
 *
 * The helpers live next to this file:
 * - loadGlobalAsset.js  fetches the live HTML and puts it in the container
 * - settings.js         reads the asset's data-ecom-settings
 * - openAssets.js       the list of open assets and their auto dismiss timers
 * - scrollLock.js       stops the page behind a panel or an overlay from scrolling
 * - events/             close buttons, click outside and Escape (handleEvents.js, required in
 *                       scripts/index.js, adds handleClick.js and handleKeydown.js)
 * - styles/             the container's visual state: globalAssetStyles.js sets open, loading, the
 *                       wrapper's style settings (animation, overlay, close button) and the dismiss
 *                       countdown of the toasts' progress bar as attributes;
 *                       globalAssets.scss styles them (imported in src/preview/styles/main.scss,
 *                       built to assets/css/preview.min.css)
 */
import { GLOBAL_ASSET_EVENTS } from '../../customEvents';
import { loadGlobalAsset } from './loadGlobalAsset';
import { getDismissSeconds } from './settings';
import { openAssets, startDismissTimer, stopDismissTimer } from './openAssets';
import {
	applySettingsStyles,
	hideAsset,
	playEnterAnimation,
	setDismissProgress,
	setLoading,
	showAsset,
} from './styles/globalAssetStyles';
import { holdPageScroll, releasePageScroll } from './scrollLock';

export const ASSET_ATTRIBUTE = 'kirki-ecom-global-asset';

/**
 * @param {string} assetId e.g. 'floating-cart'
 * @returns {HTMLElement|null} The hidden container of the asset.
 */
export const getGlobalAsset = (assetId) => {
	const selector = `[${ASSET_ATTRIBUTE}="${CSS.escape(assetId)}"]`;
	return document.querySelector(selector);
};

const beginGlobalAssetOpen = (container, assetId, context) => {
	stopDismissTimer(assetId);
	openAssets.delete(assetId);
	const openAsset = { trigger: context.trigger || null, timer: null };
	openAssets.set(assetId, openAsset);

	openAssets.forEach((_asset, openId) => {
		if (openId !== assetId) closeGlobalAsset(openId);
	});

	applySettingsStyles(container);
	showAsset(container);
	holdPageScroll(container);
	container.dispatchEvent(new CustomEvent(GLOBAL_ASSET_EVENTS.OPEN, { bubbles: true, detail: { assetId } }));

	return openAsset;
};

/**
 * Opens an existing asset container whose content is already available.
 *
 * @param {HTMLElement} container
 * @param {string} assetId
 * @param {object} [context]
 * @param {HTMLElement} [context.trigger]
 */
export const openGlobalAssetElement = (container, assetId, context = {}) => {
	container.setAttribute(ASSET_ATTRIBUTE, assetId);
	beginGlobalAssetOpen(container, assetId, context);
	playEnterAnimation(container);
};

/**
 * Shows a global asset, loads its live content, then starts its auto dismiss.
 * Opening an asset that is already open reloads it.
 *
 * @param {string} assetId
 * @param {object} [context]
 * @param {string|number} [context.productId] The product the action was about.
 * @param {string|number} [context.variantId] The variant just added to the cart (cart toast, mini cart "added").
 * @param {string|number} [context.cartPage] Pages of cart lines its cart wrapper shows.
 * @param {HTMLElement} [context.trigger] Gets the focus back when the asset closes.
 */
export const openGlobalAsset = async (assetId, context = {}) => {
	const container = getGlobalAsset(assetId);
	if (!container) {
		return;
	}

	const openAsset = beginGlobalAssetOpen(container, assetId, context);

	setLoading(container, true);
	const isCurrent = () => openAssets.get(assetId) === openAsset;
	await loadGlobalAsset(container, assetId, context, isCurrent);
	if (!isCurrent()) {
		return;
	}
	setLoading(container, false);

	// Another asset may have opened (and closed this one) while it was loading.
	if (!openAssets.has(assetId)) {
		return;
	}

	applySettingsStyles(container);
	playEnterAnimation(container);
	holdPageScroll(container);

	const seconds = getDismissSeconds(container);
	setDismissProgress(container, seconds);
	startDismissTimer(assetId, seconds, () => closeGlobalAsset(assetId, { animate: true }));
};

/** Update an open cart while keeping its current content visible during the request. */
export const refreshGlobalAsset = async (container, context) => {
	const assetId = container.getAttribute(ASSET_ATTRIBUTE);
	const openAsset = openAssets.get(assetId);
	if (openAsset) {
		await loadGlobalAsset(container, assetId, context, () => openAssets.get(assetId) === openAsset);
	}
};

/**
 * @param {string} assetId
 * @param {object} [options]
 * @param {boolean} [options.animate] True to slide the asset back out first. Only its dismiss time
 *   does that: a close button, a click outside and Escape close it on the spot.
 */
export const closeGlobalAsset = (assetId, { animate = false } = {}) => {
	const container = getGlobalAsset(assetId);
	const openAsset = openAssets.get(assetId);
	if (!container || !openAsset) {
		return;
	}

	stopDismissTimer(assetId);
	openAssets.delete(assetId);

	const hadFocus = container.contains(document.activeElement);
	hideAsset(container, animate);
	releasePageScroll();

	if (hadFocus && openAsset.trigger) {
		openAsset.trigger.focus();
	}

	container.dispatchEvent(new CustomEvent(GLOBAL_ASSET_EVENTS.CLOSE, { bubbles: true, detail: { assetId } }));
};
