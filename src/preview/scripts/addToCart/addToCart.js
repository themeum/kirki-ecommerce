/**
 * Add to cart. A click on [kirki-ecom-action="add-to-cart"] adds the button's variant through the
 * ecommerce plugin (POST /cart/items), then opens the global asset the button's settings name
 * (AddToCartCustomSettings, printed by AddToCartAction.php):
 *
 *   <button kirki-ecom-action="add-to-cart" data-product-id="3" data-variant-id="5"
 *           data-ecom-success="floating-cart" data-ecom-fail="cart-fail-toast">
 *
 * The opened asset loads its live content itself (globalAssets.js).
 *
 * After a successful add, the button dispatches kirki:ecom-cart-update (bubbling),
 * detail { productId, variantId }, for anything that shows the cart.
 */
import { openGlobalAsset } from '../globalAssets/globalAssets';

const BUTTON_SELECTOR = '[kirki-ecom-action="add-to-cart"]';

/**
 * @param {number} variantId
 * @param {number} quantity
 * @returns {Promise<object>} The plugin's cart response.
 */
const addToCart = async (variantId, quantity) => {
	const { restUrl, nonce } = window.wp_kirki_ecommerce || {};

	const headers = { 'Content-Type': 'application/json' };
	if (nonce) {
		headers['X-WP-Nonce'] = nonce;
	}

	const response = await fetch(`${restUrl}cart/items`, {
		method: 'POST',
		credentials: 'same-origin',
		headers,
		body: JSON.stringify({ variant_id: variantId, quantity }),
	});

	if (!response.ok) {
		throw new Error(`Add to cart failed: ${response.status}`);
	}

	return response.json();
};

const handleClick = async (event) => {
	const target = event.target;
	const button = target instanceof Element ? target.closest(BUTTON_SELECTOR) : null;
	if (!button || button.getAttribute('aria-busy') === 'true') {
		return;
	}

	event.preventDefault();

	const { productId, variantId, ecomSuccess, ecomFail } = button.dataset;
	let added = false;

	button.setAttribute('aria-busy', 'true');
	try {
		if (!variantId) {
			throw new Error('Add to cart: the button has no variant to add.');
		}
		await addToCart(Number(variantId), 1);
		added = true;
	} catch (error) {
		console.error(error);
	} finally {
		button.removeAttribute('aria-busy');
	}

	if (added) {
		button.dispatchEvent(
			new CustomEvent('kirki:ecom-cart-update', { bubbles: true, detail: { productId, variantId } }),
		);
	}

	let assetId = ecomFail;
	if (added) {
		assetId = ecomSuccess;
	}

	if (assetId) {
		openGlobalAsset(assetId, { productId, variantId, trigger: button });
	}
};

document.addEventListener('click', handleClick);
