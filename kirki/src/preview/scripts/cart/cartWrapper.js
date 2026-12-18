/**
 * The cart wrapper instance ([kirki-ecom-instance="cart-wrapper"], CartWrapperInstance.php), e.g.
 * on the cart page. The server also provides a hidden loading state for opt-in refreshes.
 *
 * Cart lines are paginated on the server: the wrapper (CartWrapper.php) renders the first
 * data-cart-page pages.
 * - Show more ([kirki-ecom-action="cart-show-more"]) renders the instance again with its
 *   data-next-page (the ecom_cart_page query arg). With data-cart-pagination="infinite-load" on the
 *   wrapper, it is clicked when it scrolls into view.
 * - On CART_EVENTS.UPDATE every instance renders again with its current page, so it switches
 *   between added and empty as the cart changes. The current cart stays visible while it refreshes.
 * Show more keeps the current rows visible. An open overlay refreshes through its asset.
 */
import kirkiPreview from '../../kirki';
import { CART_EVENTS } from '../../customEvents';
import { ASSET_ATTRIBUTE, refreshGlobalAsset } from '../globalAssets/globalAssets';
import { refreshContent } from '../refreshContent';

const INSTANCE_SELECTOR = '[kirki-ecom-instance="cart-wrapper"]';
const WRAPPER_SELECTOR = '[kirki-ecom-wrapper="cart-wrapper"]';
const STATE_SELECTOR = '[data-ecom-state="cart-wrapper"]';
const SHOW_MORE_SELECTOR = '[kirki-ecom-action="cart-show-more"]';
const PAGE_QUERY = 'ecom_cart_page';

/** @param {HTMLElement} instance */
/** Shows the cart loading state and returns a function that restores the previous view. */
const showLoading = (instance) => {
	const states = Array.from(instance.querySelectorAll(STATE_SELECTOR), (state) => [
		state,
		state.getAttribute('data-element_hide'),
	]);
	states.forEach(([state]) => {
		if (state.dataset.ecomStateValue === 'loading') {
			state.removeAttribute('data-element_hide');
		} else {
			state.setAttribute('data-element_hide', 'true');
		}
	});
	return () => {
		states.forEach(([state, hidden]) => {
			if (hidden === null) {
				state.removeAttribute('data-element_hide');
			} else {
				state.setAttribute('data-element_hide', hidden);
			}
		});
	};
};

/**
 * Replaces the instance with its server render of the given page.
 *
 * @param {HTMLElement} instance
 * @param {string|number} page
 * @param {object} [options]
 * @param {boolean} [options.displayLoading] Show the cart's loading state during the refresh.
 */
const reloadInstance = async (instance, page, { displayLoading = false } = {}) => {
	const idAttribute = kirkiPreview?.DATA_ATTRIBUTE_FOR_ELEMENT_ID || 'data-kirki';
	const id = instance.getAttribute(idAttribute);
	if (!id) {
		return;
	}

	const url = new URL(window.location.href);
	url.searchParams.set(PAGE_QUERY, page);

	const restoreLoading = displayLoading ? showLoading(instance) : null;
	await refreshContent(instance, {
		replaceElement: true,
		markBusy: true,
		load: async () => {
			const response = await fetch(url, { credentials: 'same-origin', cache: 'no-store' });
			if (!response.ok) {
				throw new Error(`Could not load the cart: ${response.status}`);
			}

			const fresh = new DOMParser().parseFromString(await response.text(), 'text/html');
			return fresh.querySelector(`${INSTANCE_SELECTOR}[${idAttribute}="${CSS.escape(id)}"]`);
		},
	});
	if (instance.isConnected) {
		restoreLoading?.();
	}
};

/** @param {HTMLElement} instance */
const currentPage = (instance) => {
	const wrapper = instance.querySelector('[data-cart-page]');
	return wrapper?.dataset.cartPage || 1;
};

const showMore = async (event) => {
	const target = event.target;
	const button = target instanceof Element ? target.closest(SHOW_MORE_SELECTOR) : null;
	const page = button?.dataset.nextPage;
	if (!page || button.getAttribute('aria-busy') === 'true') {
		return;
	}

	const asset = button.closest(`[${ASSET_ATTRIBUTE}]`);
	if (asset && button.closest(WRAPPER_SELECTOR)) {
		event.preventDefault();
		button.setAttribute('aria-busy', 'true');
		await refreshGlobalAsset(asset, { cartPage: page });
		button.removeAttribute('aria-busy');
		return;
	}

	const instance = button.closest(INSTANCE_SELECTOR);
	if (!instance) {
		return;
	}

	event.preventDefault();
	if (instance.getAttribute('aria-busy') === 'true') {
		return;
	}
	button.setAttribute('aria-busy', 'true');
	await reloadInstance(instance, page);
	button.removeAttribute('aria-busy');
};

const reloadInstances = () => {
	document.querySelectorAll(INSTANCE_SELECTOR).forEach((instance) => {
		if (!instance.closest(`[${ASSET_ATTRIBUTE}]`)) {
			reloadInstance(instance, currentPage(instance));
		}
	});
};

/**
 * Infinite loading: clicks a visible Show more of an infinite-load wrapper. Listens in the capture
 * phase, so it also sees scrolling inside a floating cart. aria-busy (set by showMore) stops repeats.
 */
const loadOnScroll = () => {
	const selector = `[data-cart-pagination="infinite-load"] ${SHOW_MORE_SELECTOR}[data-next-page]:not([aria-busy="true"])`;
	document.querySelectorAll(selector).forEach((button) => {
		const rect = button.getBoundingClientRect();
		if (rect.height > 0 && rect.top < window.innerHeight) {
			button.click();
		}
	});
};

document.addEventListener('click', showMore);
document.addEventListener('scroll', loadOnScroll, { capture: true, passive: true });
document.addEventListener(CART_EVENTS.UPDATE, reloadInstances);
