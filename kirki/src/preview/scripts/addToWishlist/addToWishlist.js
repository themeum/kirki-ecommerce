/** Wishlist actions open their configured success or failure asset through the shared global asset flow. */
import { openGlobalAsset } from '../globalAssets/globalAssets';
import { apiRoute } from '../../../utils/apiRoute';

const BUTTON_SELECTOR = '[kirki-ecom-action="add-to-wishlist"], [kirki-ecom-action="remove-from-wishlist"]';
const STATE_SELECTOR = '[data-ecom-state="add-to-wishlist"]';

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

/** Adds or removes a product in the current shopper's wishlist, optionally selecting a variant. */
const updateWishlist = async (productId, variantId, removing) => {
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

const handleClick = async (event) => {
	const target = event.target;
	const button = target instanceof Element ? target.closest(BUTTON_SELECTOR) : null;
	if (!button || button.getAttribute('aria-busy') === 'true') {
		return;
	}

	event.preventDefault();
	const { productId, variantId, ecomSuccess, ecomFail } = button.dataset;
	const removing = button.getAttribute('kirki-ecom-action') === 'remove-from-wishlist';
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

document.addEventListener('click', handleClick);
