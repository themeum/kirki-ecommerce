/**
 * Quantity and remove buttons of a cart line ([kirki-ecom-item="cart"], CartItem.php), in the
 * floating cart, the mini cart or the cart page. The line carries data-cart-item-id,
 * data-quantity and data-max-quantity (empty when unlimited).
 *
 * - quantity-add / quantity-subtract: PUT /cart/items/{id} with the new quantity.
 *   Subtracting below 1 removes the line.
 * - remove-from-cart: DELETE /cart/items/{id}
 *
 * After a change the line dispatches CART_EVENTS.UPDATE (bubbling), detail { cartItemId, quantity },
 * and the cart it sits in refreshes: a global asset on the same cart page,
 * a cart wrapper instance on the page in cartWrapper.js.
 */
import { CART_EVENTS } from '../../customEvents';
import { ASSET_ATTRIBUTE, refreshGlobalAsset } from '../globalAssets/globalAssets';

const LINE_SELECTOR = '[kirki-ecom-item="cart"][data-cart-item-id]';
const BUTTON_SELECTOR = [
	'[kirki-ecom-action="quantity-add"]',
	'[kirki-ecom-action="quantity-subtract"]',
	'[kirki-ecom-action="remove-from-cart"]',
].join(', ');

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

	if (action === 'quantity-subtract') {
		return quantity - 1;
	}

	// At or above the most the shopper can order, adding keeps the quantity (never removes the line).
	const max = line.dataset.maxQuantity === '' ? Infinity : Number(line.dataset.maxQuantity);
	return Math.max(quantity, Math.min(quantity + 1, max));
};

/**
 * @param {string} cartItemId
 * @param {number} quantity 0 removes the line.
 */
const updateLine = async (cartItemId, quantity) => {
	const { restUrl, nonce } = window.wp_kirki_ecommerce || {};

	const headers = { 'Content-Type': 'application/json' };
	if (nonce) {
		headers['X-WP-Nonce'] = nonce;
	}

	const request = { method: 'DELETE', credentials: 'same-origin', headers };
	if (quantity > 0) {
		request.method = 'PUT';
		request.body = JSON.stringify({ quantity });
	}

	const response = await fetch(`${restUrl}cart/items/${encodeURIComponent(cartItemId)}`, request);
	if (!response.ok) {
		throw new Error(`Cart update failed: ${response.status}`);
	}
};

const handleClick = async (event) => {
	const target = event.target;
	const button = target instanceof Element ? target.closest(BUTTON_SELECTOR) : null;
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

	const { cartItemId } = line.dataset;
	const quantity = nextQuantity(line, button.getAttribute('kirki-ecom-action'));
	if (quantity === Number(line.dataset.quantity)) {
		return;
	}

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

document.addEventListener('click', handleClick);
