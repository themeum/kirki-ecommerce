/**
 * The cart wrapper instance ([kirki-ecom-instance="cart-wrapper"], CartWrapperInstance.php), e.g.
 * on the cart page. The server renders its added or empty state, plus a hidden loading state,
 * each with data-ecom-state="cart-wrapper" and data-ecom-state-value.
 *
 * Cart lines are paginated on the server: the wrapper (CartWrapper.php) renders the first
 * data-cart-page pages.
 * - Show more ([kirki-ecom-action="cart-show-more"]) renders the instance again with its
 *   data-next-page (the ecom_cart_page query arg). With data-cart-pagination="infinite-load" on the
 *   wrapper, it is clicked when it scrolls into view.
 * - On CART_EVENTS.UPDATE every instance renders again with its current page, so it switches
 *   between added and empty as the cart changes.
 * While it loads, the loading state shows. A cart wrapper inside a global asset (floating cart)
 * reloads through its asset instead.
 */
import kirkiPreview from '../../kirki';
import { CART_EVENTS } from '../../customEvents';
import { ASSET_ATTRIBUTE, openGlobalAsset } from '../globalAssets/globalAssets';

const INSTANCE_SELECTOR = '[kirki-ecom-instance="cart-wrapper"]';
const WRAPPER_SELECTOR = '[kirki-ecom-wrapper="cart-wrapper"]';
const STATE_SELECTOR = '[data-ecom-state="cart-wrapper"]';
const SHOW_MORE_SELECTOR = '[kirki-ecom-action="cart-show-more"]';
const PAGE_QUERY = 'ecom_cart_page';

/** @param {HTMLElement} instance */
const showLoading = (instance) => {
	instance.querySelectorAll(STATE_SELECTOR).forEach((state) => {
		if (state.dataset.ecomStateValue === 'loading') {
			state.removeAttribute('data-element_hide');
		} else {
			state.setAttribute('data-element_hide', 'true');
		}
	});
};

/**
 * Replaces the instance with its server render of the given page.
 *
 * @param {HTMLElement} instance
 * @param {string|number} page
 */
const reloadInstance = async (instance, page) => {
	const idAttribute = kirkiPreview?.DATA_ATTRIBUTE_FOR_ELEMENT_ID || 'data-kirki';
	const id = instance.getAttribute(idAttribute);
	if (!id) {
		return;
	}

	const url = new URL(window.location.href);
	url.searchParams.set(PAGE_QUERY, page);

	showLoading(instance);
	try {
		const response = await fetch(url, { credentials: 'same-origin', cache: 'no-store' });
		if (!response.ok) {
			throw new Error(`Could not load the cart: ${response.status}`);
		}

		const fresh = new DOMParser().parseFromString(await response.text(), 'text/html');
		const replacement = fresh.querySelector(`${INSTANCE_SELECTOR}[${idAttribute}="${CSS.escape(id)}"]`);
		if (!replacement) {
			return;
		}

		instance.replaceWith(replacement);
		kirkiPreview?.initPreviewScripts?.(replacement);
	} catch (error) {
		console.error(error);
	}
};

/** @param {HTMLElement} instance */
const currentPage = (instance) => {
	const wrapper = instance.querySelector('[data-cart-page]');
	return wrapper?.dataset.cartPage || 1;
};

const showMore = (event) => {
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
		openGlobalAsset(asset.getAttribute(ASSET_ATTRIBUTE), { cartPage: page });
		return;
	}

	const instance = button.closest(INSTANCE_SELECTOR);
	if (instance) {
		event.preventDefault();
		button.setAttribute('aria-busy', 'true');
		reloadInstance(instance, page);
	}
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
