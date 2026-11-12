/**
 * Global assets (Ecommerce/controller/GlobalAssets): toasts, banners, carts and panels that an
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
 * kirki:ecom-global-asset-open and kirki:ecom-global-asset-close, detail { assetId }.
 */
import kirkiPreview from '../../kirki';

const ASSET_ATTRIBUTE = 'kirki-ecom-global-asset';
const CLOSE_SELECTOR = '[data-ecom-close]';
const SETTINGS_SELECTOR = '[data-ecom-settings]';

/** Seconds per "dismiss" setting value. Values not listed here never close by themselves. */
const DISMISS_SECONDS = {
	'after-3-seconds': 3,
	'after-5-seconds': 5,
	'after-8-seconds': 8,
};

/**
 * The open global assets, in the order they were opened.
 * assetId => { trigger: the element that opened it, timer: its auto dismiss timer }
 */
const openAssets = new Map();

/* ---------- Reading the page ---------- */

/**
 * @param {string} assetId e.g. 'floating-cart'
 * @returns {HTMLElement|null} The hidden container of the asset.
 */
export const getGlobalAsset = (assetId) => {
	const selector = `[${ASSET_ATTRIBUTE}="${CSS.escape(assetId)}"]`;
	return document.querySelector(selector);
};

/**
 * @param {HTMLElement} container
 * @returns {object} The asset's wrapper settings, {} when it has none.
 */
const getSettings = (container) => {
	const wrapper = container.querySelector(SETTINGS_SELECTOR);
	if (!wrapper) {
		return {};
	}

	try {
		return JSON.parse(wrapper.dataset.ecomSettings);
	} catch (error) {
		return {};
	}
};

/* ---------- Loading the live content ---------- */

/**
 * @param {string} assetId
 * @param {object} context
 * @param {string|number} [context.productId] The product the action was about.
 * @param {string|number} [context.variantId] The variant just added to the cart.
 * @returns {Promise<string>} The asset rendered with the visitor's cart and the product.
 */
const fetchGlobalAsset = async (assetId, { productId, variantId }) => {
	const { restUrl, nonce } = window.wp_kirki_ecommerce || {};

	const query = new URLSearchParams();
	if (productId) {
		query.set('product_id', productId);
	}
	if (variantId) {
		query.set('variant_id', variantId);
	}

	const url = `${restUrl}global-assets/${encodeURIComponent(assetId)}?${query}`;

	const headers = {};
	if (nonce) {
		headers['X-WP-Nonce'] = nonce;
	}

	const response = await fetch(url, { credentials: 'same-origin', headers });
	if (!response.ok) {
		throw new Error(`Could not load ${assetId}: ${response.status}`);
	}

	const data = await response.json();
	return data.html || '';
};

/**
 * Replaces the asset's content with the live version and starts Kirki's scripts inside it.
 *
 * @param {HTMLElement} container
 * @param {string} assetId
 * @param {object} context { productId, variantId }, see fetchGlobalAsset().
 */
const loadGlobalAsset = async (container, assetId, context) => {
	container.dataset.loading = '';

	try {
		container.innerHTML = await fetchGlobalAsset(assetId, context);
		kirkiPreview?.initPreviewScripts?.(container);
	} catch (error) {
		console.error(error);
	}

	delete container.dataset.loading;
};

/* ---------- Opening and closing ---------- */

/**
 * Shows a global asset, loads its live content, then starts its auto dismiss.
 * Opening an asset that is already open reloads it.
 *
 * @param {string} assetId
 * @param {object} [context]
 * @param {string|number} [context.productId] The product the action was about.
 * @param {string|number} [context.variantId] The variant just added to the cart (cart toast, mini cart "added").
 * @param {HTMLElement} [context.trigger] Gets the focus back when the asset closes.
 */
export const openGlobalAsset = async (assetId, context = {}) => {
	const container = getGlobalAsset(assetId);
	if (!container) {
		return;
	}

	stopDismissTimer(assetId);
	openAssets.delete(assetId);
	openAssets.set(assetId, { trigger: context.trigger || null, timer: null });

	container.hidden = false;
	container.dataset.open = '';
	container.dispatchEvent(new CustomEvent('kirki:ecom-global-asset-open', { bubbles: true, detail: { assetId } }));

	await loadGlobalAsset(container, assetId, context);
	startDismissTimer(assetId, container);
};

/** @param {string} assetId */
export const closeGlobalAsset = (assetId) => {
	const container = getGlobalAsset(assetId);
	const openAsset = openAssets.get(assetId);
	if (!container || !openAsset) {
		return;
	}

	stopDismissTimer(assetId);
	openAssets.delete(assetId);

	const hadFocus = container.contains(document.activeElement);
	container.hidden = true;
	delete container.dataset.open;

	if (hadFocus && openAsset.trigger) {
		openAsset.trigger.focus();
	}

	container.dispatchEvent(new CustomEvent('kirki:ecom-global-asset-close', { bubbles: true, detail: { assetId } }));
};

/* ---------- Dismiss settings ---------- */

const startDismissTimer = (assetId, container) => {
	const openAsset = openAssets.get(assetId);
	const seconds = DISMISS_SECONDS[getSettings(container).dismiss];
	if (!openAsset || !seconds) {
		return;
	}

	openAsset.timer = setTimeout(() => closeGlobalAsset(assetId), seconds * 1000);
};

const stopDismissTimer = (assetId) => {
	const openAsset = openAssets.get(assetId);
	if (openAsset) {
		clearTimeout(openAsset.timer);
	}
};

const closesOnClickOutside = (container) => {
	const settings = getSettings(container);
	return settings.closeOnClickOutside === true || settings.dismiss === 'on-click-outside';
};

/* ---------- Events ---------- */

/** A close button closes its asset; a click outside closes the assets set to close that way. */
const handleClick = (event) => {
	const target = event.target;
	if (!(target instanceof Element)) {
		return;
	}

	const closeButton = target.closest(CLOSE_SELECTOR);
	const closeButtonAsset = closeButton ? closeButton.closest(`[${ASSET_ATTRIBUTE}]`) : null;
	if (closeButtonAsset) {
		event.preventDefault();
		closeGlobalAsset(closeButtonAsset.getAttribute(ASSET_ATTRIBUTE));
		return;
	}

	openAssets.forEach((openAsset, assetId) => {
		const container = getGlobalAsset(assetId);
		const clickedInside = container && container.contains(target);
		const clickedTrigger = openAsset.trigger && openAsset.trigger.contains(target);

		if (container && !clickedInside && !clickedTrigger && closesOnClickOutside(container)) {
			closeGlobalAsset(assetId);
		}
	});
};

/** Escape closes the asset opened last. */
const handleKeydown = (event) => {
	if (event.key !== 'Escape') {
		return;
	}

	let lastAssetId = null;
	openAssets.forEach((openAsset, assetId) => {
		lastAssetId = assetId;
	});

	if (lastAssetId) {
		closeGlobalAsset(lastAssetId);
	}
};

document.addEventListener('click', handleClick);
document.addEventListener('keydown', handleKeydown);
