/**
 * Wishlist actions open their success or failure global asset.
 * Inside a wishlist item (WishlistItemInstance.php, e.g. in the mini wishlist), remove-from-wishlist
 * shows the item's removing state first and removes the product after REMOVE_DELAY, unless its undo
 * button (undo-remove-from-wishlist) is pressed. Then the global asset it sits in loads again.
 * Items still waiting when the page unloads are removed with a keepalive request.
 */
import { ASSET_ATTRIBUTE, openGlobalAsset, refreshGlobalAsset } from '../globalAssets/globalAssets';
import { apiRoute } from '../../../utils/apiRoute';

const BUTTON_SELECTOR = '[kirki-ecom-action="add-to-wishlist"], [kirki-ecom-action="remove-from-wishlist"]';
const STATE_SELECTOR = '[data-ecom-state="add-to-wishlist"]';
const UNDO_SELECTOR = '[kirki-ecom-action="undo-remove-from-wishlist"]';
const ITEM_STATE_SELECTOR = '[data-ecom-state="wishlist-item"]';
const DEFAULT = 'default';
const REMOVING = 'removing';
const REMOVE_DELAY = 3000;

// product id => { timer, asset, productId, variantId }
const pendingRemovals = new Map();

const getState = (button, wishlisted) => {
	const instance = button.closest(STATE_SELECTOR)?.parentElement;
	if (!instance) {
		return;
	}

	const active = wishlisted ? 'remove-from-wishlist' : 'add-to-wishlist';
	instance.querySelectorAll(STATE_SELECTOR).forEach((state) => {
		if (state.parentElement !== instance) {
			return;
		}

		if (state.dataset.ecomStateValue === active) {
			state.removeAttribute('data-element_hide');
		} else {
			state.setAttribute('data-element_hide', 'true');
		}
	});
};

// keepalive lets the request finish after the page unloads.
const updateWishlist = async (productId, variantId, removing, keepalive = false) => {
	const { nonce } = window.wp_kirki_ecommerce || {};
	const headers = { 'Content-Type': 'application/json' };
	if (nonce) {
		headers['X-WP-Nonce'] = nonce;
	}

	const { method, url } = apiRoute(removing ? 'wishlist.remove' : 'wishlist.add', { id: productId });
	const options = {
		method,
		credentials: 'same-origin',
		headers,
		keepalive,
	};
	if (!removing) {
		const body = { product_id: productId };
		if (variantId) {
			body.variant_id = variantId;
		}
		options.body = JSON.stringify(body);
	}

	const response = await fetch(url, options);
	if (!response.ok) {
		throw new Error(`Wishlist update failed: ${response.status}`);
	}
};

const itemStates = (itemId) => {
	const id = CSS.escape(itemId || '');
	return [...document.querySelectorAll(`${ITEM_STATE_SELECTOR}[data-ecom-wishlist-line="${id}"]`)];
};

const showItemState = (states, value) => {
	states.forEach((state) => {
		if (state.dataset.ecomStateValue === value) {
			state.removeAttribute('data-element_hide');
		} else {
			state.setAttribute('data-element_hide', 'true');
		}
	});
};

// A re-render shows waiting items as default again, so show them as removing.
const refreshObserver = new MutationObserver(() => {
	pendingRemovals.forEach((_, itemId) => showItemState(itemStates(itemId), REMOVING));
});

const forgetRemoval = (itemId) => {
	pendingRemovals.delete(itemId);
	if (pendingRemovals.size === 0) {
		refreshObserver.disconnect();
	}
};

// Uses the item id and asset, not the clicked elements: the item may have re-rendered since the click.
const removeItem = async (itemId, { asset, productId, variantId }) => {
	try {
		await updateWishlist(Number(productId), undefined, true);
	} catch (error) {
		console.error(error);
		showItemState(itemStates(itemId), DEFAULT);
		return;
	}

	const updateTarget = asset?.isConnected ? asset : document;
	updateTarget.dispatchEvent(
		new CustomEvent('kirki:ecom-wishlist-update', {
			bubbles: true,
			detail: { productId, variantId, wishlisted: false },
		}),
	);

	if (asset) {
		await refreshGlobalAsset(asset, {});
		return;
	}
	itemStates(itemId).forEach((state) => state.remove());
};

// False when the item has no removing state.
const startRemoving = (button) => {
	const itemId = button.closest(ITEM_STATE_SELECTOR)?.dataset.ecomWishlistLine;
	const states = itemId ? itemStates(itemId) : [];
	if (!states.some((state) => state.dataset.ecomStateValue === REMOVING)) {
		return false;
	}

	showItemState(states, REMOVING);

	const { productId, variantId } = button.dataset;
	const removal = {
		asset: button.closest(`[${ASSET_ATTRIBUTE}]`),
		productId,
		variantId,
	};
	removal.timer = setTimeout(() => {
		forgetRemoval(itemId);
		removeItem(itemId, removal);
	}, REMOVE_DELAY);
	pendingRemovals.set(itemId, removal);
	refreshObserver.observe(document.body, { childList: true, subtree: true });

	return true;
};

const undoRemoving = (undoButton) => {
	const itemId = undoButton.closest(ITEM_STATE_SELECTOR)?.dataset.ecomWishlistLine;
	const pending = pendingRemovals.get(itemId);
	if (!pending) {
		return;
	}

	clearTimeout(pending.timer);
	forgetRemoval(itemId);
	showItemState(itemStates(itemId), DEFAULT);
};

// Leaving the page still removes the waiting items.
const flushPendingRemovals = () => {
	pendingRemovals.forEach(({ timer, productId }) => {
		clearTimeout(timer);
		updateWishlist(Number(productId), undefined, true, true).catch((error) => console.error(error));
	});
	pendingRemovals.clear();
	refreshObserver.disconnect();
};

const handleClick = async (event) => {
	const target = event.target;
	if (!(target instanceof Element)) {
		return;
	}

	const undoButton = target.closest(UNDO_SELECTOR);
	if (undoButton) {
		event.preventDefault();
		undoRemoving(undoButton);
		return;
	}

	const button = target.closest(BUTTON_SELECTOR);
	if (!button || button.getAttribute('aria-busy') === 'true') {
		return;
	}

	event.preventDefault();
	const { productId, variantId, ecomSuccess, ecomFail } = button.dataset;
	const removing = button.getAttribute('kirki-ecom-action') === 'remove-from-wishlist';
	if (removing && startRemoving(button)) {
		return;
	}

	let updated = false;

	button.setAttribute('aria-busy', 'true');
	try {
		const product = Number(productId);
		const variant = variantId ? Number(variantId) : undefined;
		if (!Number.isInteger(product) || product <= 0) {
			throw new Error('Wishlist update: the button has no valid product ID.');
		}
		if (!removing && variantId && (!Number.isInteger(variant) || variant <= 0)) {
			throw new Error('Wishlist update: the button has no valid variant ID.');
		}
		await updateWishlist(product, variant, removing);
		updated = true;
	} catch (error) {
		console.error(error);
	} finally {
		button.removeAttribute('aria-busy');
	}

	if (updated) {
		getState(button, !removing);
		button.dispatchEvent(
			new CustomEvent('kirki:ecom-wishlist-update', {
				bubbles: true,
				detail: { productId, variantId, wishlisted: !removing },
			}),
		);
	}

	const assetId = updated ? ecomSuccess : ecomFail;
	if (assetId) {
		openGlobalAsset(assetId, { productId, variantId, trigger: button });
	}
};

// Updates every wishlist button of the product on the page.
const syncProductButtons = (event) => {
	const { productId, wishlisted } = event.detail || {};
	if (!productId) {
		return;
	}

	const id = CSS.escape(String(productId));
	document
		.querySelectorAll(
			`[kirki-ecom-action="add-to-wishlist"][data-product-id="${id}"], [kirki-ecom-action="remove-from-wishlist"][data-product-id="${id}"]`,
		)
		.forEach((button) => getState(button, wishlisted));
};

document.addEventListener('click', handleClick);
document.addEventListener('kirki:ecom-wishlist-update', syncProductButtons);
window.addEventListener('pagehide', flushPendingRemovals);
