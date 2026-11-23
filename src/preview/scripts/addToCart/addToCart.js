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
 * Inside a product ([kirki-ecom-item="product"], ProductItem.php) the variant picker and the quantity
 * stepper (ProductDetails/variants.js, quantityStepper.js) choose what is added:
 * - the product's data-selected-variant-id, empty when the picked options match no variant
 * - the quantity stepper's data-quantity, 1 without a stepper
 *
 * After a successful add, the button dispatches CART_EVENTS.UPDATE (src/preview/customEvents.js, bubbling),
 * detail { productId, variantId }, for anything that shows the cart.
 */
import { CART_EVENTS, GLOBAL_ASSET_EVENTS } from '../../customEvents';
import { getGlobalAsset, openGlobalAsset } from '../globalAssets/globalAssets';

const BUTTON_SELECTOR = '[kirki-ecom-action="add-to-cart"]';
const PRODUCT_SELECTOR = '[kirki-ecom-item="product"]';
const STEPPER_SELECTOR = '[data-ecom-state="quantity-stepper"]';
const STATE_SELECTOR = '[data-ecom-state="add-to-cart"]';

/** Default duration for success/error states when the asset has no dismiss time. */
const DEFAULT_DISMISS_SECONDS = 3;
const ERROR_STATE = 'error';
const IN_STOCK_STATE = 'in-stock';

/** The states whose button posts: in stock buys, error retries. The rest are to be looked at. */
const ACTIONABLE_STATES = [IN_STOCK_STATE, ERROR_STATE];

const setAddToCartState = (button, stateValue) => {
	const currentState = button.closest(STATE_SELECTOR);
	const stateInstance = currentState?.parentElement;

	if (!stateInstance) {
		return;
	}

	const availableStates = Array.from(stateInstance.querySelectorAll(STATE_SELECTOR)).filter(
		(state) => state.parentElement === stateInstance,
	);

	const targetState = availableStates.find((state) => state.dataset.ecomStateValue === stateValue);

	if (!targetState) {
		return;
	}

	availableStates.forEach((state) => {
		const isActive = state === targetState;

		const isActionable = ACTIONABLE_STATES.includes(state.dataset.ecomStateValue);

		if (isActive) {
			state.removeAttribute('data-element_hide');
		} else {
			state.setAttribute('data-element_hide', 'true');
		}

		// The clicked button keeps the aria-busy it was given for the request in flight.
		if (state === currentState) {
			return;
		}

		state.querySelectorAll(BUTTON_SELECTOR).forEach((element) => {
			if (isActionable) {
				element.removeAttribute('aria-busy');
				element.style.pointerEvents = '';
			} else {
				element.setAttribute('aria-busy', 'true');
				element.style.pointerEvents = 'none';
			}
		});
	});
};

/**
 * Keep the result state up for as long as the asset it opened, then put the button back.
 *
 * @param {HTMLElement} button
 * @param {string} previousState The state to put back.
 * @param {string} [assetId] The global asset this click opened.
 * @param {HTMLElement} [asset] Its container, null when none is configured or on the page.
 */
const restorePreviousState = (button, previousState, assetId, asset) => {
	if (!previousState) {
		return;
	}

	let timer = null;
	let onAssetClose = null;
	let isRestored = false;

	const restore = () => {
		if (isRestored) {
			return;
		}

		isRestored = true;
		clearTimeout(timer);
		document.removeEventListener(GLOBAL_ASSET_EVENTS.CLOSE, onAssetClose);
		setAddToCartState(button, previousState);
	};

	onAssetClose = (event) => {
		if (event.detail?.assetId === assetId) {
			restore();
		}
	};

	if (asset) {
		document.addEventListener(GLOBAL_ASSET_EVENTS.CLOSE, onAssetClose);
		return;
	}

	// With no asset to follow, the result state just shows for a moment.
	timer = setTimeout(restore, DEFAULT_DISMISS_SECONDS * 1000);
};

/**
 * @param {HTMLElement} button
 * @returns {string} The variant to add: the product's selected variant, else the button's own.
 */
const getVariantId = (button) => {
	const product = button.closest(PRODUCT_SELECTOR);

	if (product && product.dataset.selectedVariantId !== undefined) {
		return product.dataset.selectedVariantId;
	}

	return button.dataset.variantId || '';
};

/**
 * @param {HTMLElement} button
 * @returns {number} The quantity in the product's own quantity stepper, 1 without one.
 */
const getQuantity = (button) => {
	const product = button.closest(PRODUCT_SELECTOR);

	if (!product) {
		return 1;
	}

	const steppers = Array.from(product.querySelectorAll(STEPPER_SELECTOR));
	const stepper = steppers.find((element) => element.closest(PRODUCT_SELECTOR) === product);

	const quantity = Number(stepper?.dataset.quantity);

	return quantity > 0 ? quantity : 1;
};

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

	const { productId, ecomSuccess, ecomFail } = button.dataset;
	const variantId = getVariantId(button);
	const quantity = getQuantity(button);
	const clickedState = button.closest(STATE_SELECTOR)?.dataset.ecomStateValue;
	// A retry is clicked from the error state, but finishes back at the buyable one.
	const previousState = clickedState === ERROR_STATE ? IN_STOCK_STATE : clickedState;

	let isAddedToCart = false;

	button.setAttribute('aria-busy', 'true');
	setAddToCartState(button, 'loading');

	try {
		if (!variantId) {
			throw new Error('Add to cart: no variant matches the selected options.');
		}

		await addToCart(Number(variantId), quantity);
		isAddedToCart = true;
	} catch (error) {
		console.error(error);
	} finally {
		button.removeAttribute('aria-busy');
	}

	const resultState = isAddedToCart ? 'success' : 'error';

	setAddToCartState(button, resultState);

	if (isAddedToCart) {
		button.dispatchEvent(
			new CustomEvent(CART_EVENTS.UPDATE, {
				bubbles: true,
				detail: { productId, variantId },
			}),
		);
	}

	const assetId = isAddedToCart ? ecomSuccess : ecomFail;
	const asset = assetId ? getGlobalAsset(assetId) : null;

	restorePreviousState(button, previousState, assetId, asset);

	if (asset) {
		openGlobalAsset(assetId, { productId, variantId, trigger: button });
	}
};

document.addEventListener('click', handleClick);
