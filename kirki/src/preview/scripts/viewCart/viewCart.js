/**
 * The view-cart instance (ViewCartInstance.php). view-cart-link is a plain link.
 *
 * - A click opens the button's selected global asset.
 * - After the cart changed, every instance gets the new count and switches between its default
 *   (empty cart) and added states.
 */
import { CART_EVENTS } from '../../customEvents';
import { apiRoute } from '../../../utils/apiRoute';
import { ASSET_ATTRIBUTE, getGlobalAsset, openGlobalAsset } from '../globalAssets/globalAssets';

const BUTTON_SELECTOR = '[kirki-ecom-action="view-cart"]';
const STATE_SELECTOR = '[data-ecom-state="view-cart"]';
const COUNT_SELECTOR = '[kirki-ecom-meta="cart-count"]';
// Sent by the store plugin's own scripts (resources/site/ts), e.g. its cart page.
const STORE_CART_EVENT = 'kecom:cart-updated';

let latestRefresh = 0;

const handleClick = (event) => {
	const target = event.target;
	const button = target instanceof Element ? target.closest(BUTTON_SELECTOR) : null;
	if (!button) {
		return;
	}

	const { ecomShow: assetId } = button.dataset;
	if (!assetId) {
		return;
	}

	const container = getGlobalAsset(assetId);
	// Keep the cart-page link when the asset is unavailable or already contains this button.
	if (!container || button.closest(`[${ASSET_ATTRIBUTE}]`) === container) {
		return;
	}

	event.preventDefault();
	openGlobalAsset(assetId, { trigger: button });
};

/** @returns {Promise<number>} */
const fetchCartCount = async () => {
	const { nonce } = window.wp_kirki_ecommerce || {};
	const { method, url } = apiRoute('cart.show');
	const response = await fetch(url, {
		method,
		credentials: 'same-origin',
		cache: 'no-store',
		headers: nonce ? { 'X-WP-Nonce': nonce } : {},
	});
	if (!response.ok) {
		throw new Error(`Could not load the cart: ${response.status}`);
	}

	// Without a cart, data is an empty array.
	const { data } = await response.json();
	return Number(data?.items_count) || 0;
};

const refreshCount = async () => {
	if (!document.querySelector(STATE_SELECTOR)) {
		return;
	}

	latestRefresh += 1;
	const refresh = latestRefresh;
	try {
		const count = await fetchCartCount();
		// A newer cart change is loading its own count.
		if (refresh !== latestRefresh) {
			return;
		}

		document.querySelectorAll(STATE_SELECTOR).forEach((state) => {
			state.querySelectorAll(COUNT_SELECTOR).forEach((element) => {
				element.textContent = count;
			});

			const isEmptyState = state.dataset.ecomStateValue === 'default';
			if (isEmptyState === (count === 0)) {
				state.removeAttribute('data-element_hide');
			} else {
				state.setAttribute('data-element_hide', 'true');
			}
		});
	} catch (error) {
		console.error(error);
	}
};

document.addEventListener('click', handleClick);
document.addEventListener(CART_EVENTS.UPDATE, refreshCount);
document.addEventListener(STORE_CART_EVENT, refreshCount);
