/**
 * Quantity and remove buttons of a cart line ([kirki-ecom-item="cart"], CartItem.php), in the
 * floating cart, the mini cart or the cart page. The line carries data-cart-item-id,
 * data-quantity and data-max-quantity (empty when unlimited).
 *
 * - quantity-add / quantity-subtract: PUT /cart/items/{id} with the new quantity.
 *   Subtracting below 1 removes the line.
 * - remove-from-cart: DELETE /cart/items/{id}. A line of the cart item instance (CartItemInstance.php)
 *   shows its removing state first, and is deleted after REMOVE_DELAY unless its undo button
 *   (undo-remove-from-cart) is pressed. Lines without a removing state are deleted straight away.
 *
 * After a change the line dispatches CART_EVENTS.UPDATE (bubbling), detail { cartItemId, quantity },
 * and the cart it sits in refreshes: a global asset on the same cart page,
 * a cart wrapper instance on the page in cartWrapper.js.
 */
import { CART_EVENTS } from '../../customEvents';
import { ASSET_ATTRIBUTE, refreshGlobalAsset } from '../globalAssets/globalAssets';
import { apiRoute } from '../../../utils/apiRoute';

const LINE_SELECTOR = '[kirki-ecom-item="cart"][data-cart-item-id]';
const BUTTON_SELECTOR = [
	'[kirki-ecom-action="quantity-add"]',
	'[kirki-ecom-action="quantity-subtract"]',
	'[kirki-ecom-action="remove-from-cart"]',
].join(', ');
const UNDO_SELECTOR = '[kirki-ecom-action="undo-remove-from-cart"]';
const LINE_STATE_SELECTOR = '[data-ecom-state="cart-item"]';
const REMOVING = 'removing';
const REMOVE_DELAY = 3000;

// cartItemId => timer of a line waiting in its removing state.
const pendingRemovals = new Map();

/**
 * @param {HTMLElement} line
 * @param {string} action
 * @returns {number} The line's new quantity, 0 to remove it.
 */
const nextQuantity = (line, action) => {
	const quantity = Number(line.dataset.quantity) || 1;

	if (action === 'remove-from-cart') {
		return 0;
	}

	const max = line.dataset.maxQuantity === '' ? Infinity : Number(line.dataset.maxQuantity);

	// Above the stock left, the server rejects any quantity over it, so subtracting drops straight to it.
	if (action === 'quantity-subtract') {
		if (max >= 1 && quantity - 1 > max) {
			return max;
		}
		return quantity - 1;
	}

	// At or above the most the shopper can order, adding keeps the quantity (never removes the line).
	return Math.max(quantity, Math.min(quantity + 1, max));
};

/**
 * @param {string} cartItemId
 * @param {number} quantity 0 removes the line.
 * @param {boolean} keepalive Let the request finish after the page unloads.
 */
const updateLine = async (cartItemId, quantity, keepalive = false) => {
	const { nonce } = window.wp_kirki_ecommerce || {};
	const { method, url } = apiRoute(quantity > 0 ? 'cart.items.update' : 'cart.items.remove', { id: cartItemId });

	const headers = { 'Content-Type': 'application/json' };
	if (nonce) {
		headers['X-WP-Nonce'] = nonce;
	}

	const request = { method, credentials: 'same-origin', headers, keepalive };
	if (quantity > 0) {
		request.body = JSON.stringify({ quantity });
	}

	const response = await fetch(url, request);
	if (!response.ok) {
		throw new Error(`Cart update failed: ${response.status}`);
	}
};

const saveLine = async (line, quantity) => {
	const { cartItemId } = line.dataset;

	line.setAttribute('aria-busy', 'true');
	try {
		await updateLine(cartItemId, quantity);
	} catch (error) {
		console.error(error);
		line.removeAttribute('aria-busy');
		return;
	}

	const updateTarget = line.isConnected ? line : document;
	updateTarget.dispatchEvent(new CustomEvent(CART_EVENTS.UPDATE, { bubbles: true, detail: { cartItemId, quantity } }));

	const asset = line.closest(`[${ASSET_ATTRIBUTE}]`);
	if (asset) {
		const cartPage = line.closest('[kirki-ecom-wrapper="cart-wrapper"]')?.dataset.cartPage;
		await refreshGlobalAsset(asset, { cartPage });
	}
	line.removeAttribute('aria-busy');
};

/** Every state of every copy of the line on the page (the cart page, the mini cart, ...). */
const lineStates = (cartItemId) => {
	const lineId = CSS.escape(cartItemId || '');
	return [...document.querySelectorAll(`${LINE_STATE_SELECTOR}[data-ecom-cart-line="${lineId}"]`)];
};

const showLineState = (states, value) => {
	states.forEach((state) => {
		if (state.dataset.ecomStateValue === value) {
			state.removeAttribute('data-element_hide');
		} else {
			state.setAttribute('data-element_hide', 'true');
		}
	});
};

// A cart refresh renders a waiting line in its default state again, so show it as removing again.
const refreshObserver = new MutationObserver(() => {
	pendingRemovals.forEach((_, cartItemId) => showLineState(lineStates(cartItemId), REMOVING));
});

const forgetRemoval = (cartItemId) => {
	pendingRemovals.delete(cartItemId);
	if (pendingRemovals.size === 0) {
		refreshObserver.disconnect();
	}
};

const startRemoving = (line) => {
	const lineState = line.closest(LINE_STATE_SELECTOR);
	const { cartItemId } = line.dataset;
	const states = lineState ? lineStates(cartItemId) : [];
	if (!states.some((state) => state.dataset.ecomStateValue === REMOVING)) {
		return false;
	}

	showLineState(states, REMOVING);

	const asset = line.closest(`[${ASSET_ATTRIBUTE}]`);
	const timer = setTimeout(() => {
		forgetRemoval(cartItemId);
		// The line may have been rendered again since the click: delete through its current copy in the same cart.
		const removing = lineStates(cartItemId).find(
			(state) => state.dataset.ecomStateValue === REMOVING && state.closest(`[${ASSET_ATTRIBUTE}]`) === asset,
		);
		saveLine(removing?.querySelector(LINE_SELECTOR) || line, 0);
	}, REMOVE_DELAY);
	pendingRemovals.set(cartItemId, { timer, activeState: lineState.dataset.ecomStateValue });
	refreshObserver.observe(document.body, { childList: true, subtree: true });

	return true;
};

/** @param {HTMLElement} undoButton */
const undoRemoving = (undoButton) => {
	const cartItemId = undoButton.closest(LINE_STATE_SELECTOR)?.dataset.ecomCartLine;
	const pending = pendingRemovals.get(cartItemId);
	if (!pending) {
		return;
	}

	clearTimeout(pending.timer);
	forgetRemoval(cartItemId);
	showLineState(lineStates(cartItemId), pending.activeState);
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
	const line = button?.closest(LINE_SELECTOR);
	if (!line) {
		return;
	}

	event.preventDefault();

	if (
		line.getAttribute('aria-busy') === 'true' ||
		line.closest('[kirki-ecom-instance="cart-wrapper"][aria-busy="true"]')
	) {
		return;
	}

	const action = button.getAttribute('kirki-ecom-action');

	// An out-of-stock line can only be removed.
	const outOfStock = line.closest(`${LINE_STATE_SELECTOR}[data-ecom-state-value="out-of-stock"]`);
	if (outOfStock && action !== 'remove-from-cart') {
		return;
	}

	if (action === 'remove-from-cart' && startRemoving(line)) {
		return;
	}

	const quantity = nextQuantity(line, action);
	if (quantity === Number(line.dataset.quantity)) {
		return;
	}

	await saveLine(line, quantity);
};

// Leaving the page before REMOVE_DELAY still deletes the lines waiting in their removing state.
const flushPendingRemovals = () => {
	pendingRemovals.forEach(({ timer }, cartItemId) => {
		clearTimeout(timer);
		updateLine(cartItemId, 0, true).catch((error) => console.error(error));
	});
	pendingRemovals.clear();
	refreshObserver.disconnect();
};

document.addEventListener('click', handleClick);
window.addEventListener('pagehide', flushPendingRemovals);
