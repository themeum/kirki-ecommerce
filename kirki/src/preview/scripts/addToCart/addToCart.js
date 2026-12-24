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
import { CART_EVENTS } from '../../customEvents';
import { openGlobalAsset } from '../globalAssets/globalAssets';
import { apiRoute } from '../../../utils/apiRoute';

const BUTTON_SELECTOR = '[kirki-ecom-action="add-to-cart"]';
const PRODUCT_SELECTOR = '[kirki-ecom-item="product"]';
const STEPPER_SELECTOR = '[data-ecom-state="quantity-stepper"]';
const STATE_SELECTOR = '[data-ecom-state="add-to-cart"]';

const ALL_STATES = ['in-stock', 'error', 'success', 'out-of-stock', 'loading'];
const ERROR_STATE = 'error';
const IN_STOCK_STATE = 'in-stock';
const LOADING_STATE = 'loading';
const SUCCESS_STATE = 'success';

/** How long a result state stays up before the button goes back to add to cart. */
const REVERT_SECONDS = 5;

/**
 * @param {HTMLElement} button
 * @returns {HTMLElement[]} The states of the instance the button sits in.
 */
const getStates = (button) => {
	const instance = button.closest(STATE_SELECTOR)?.parentElement;

	if (!instance) {
		return [];
	}

	return Array.from(instance.querySelectorAll(STATE_SELECTOR)).filter((state) => state.parentElement === instance);
};

/** Shows one state of the button's instance and hides the others, if that state is rendered. */
const setAddToCartState = (button, stateValue) => {
	const states = getStates(button);

	if (!states.some((state) => state.dataset.ecomStateValue === stateValue)) {
		return;
	}

	states.forEach((state) => {
		if (state.dataset.ecomStateValue === stateValue) {
			state.removeAttribute('data-element_hide');
		} else {
			state.setAttribute('data-element_hide', 'true');
		}
	});
};

/** A busy instance ignores clicks: handleClick turns them away, whichever state shows them. */
const setBusy = (button, isBusy) => {
	const buttons = new Set([button]);

	getStates(button).forEach((state) => {
		state.querySelectorAll(BUTTON_SELECTOR).forEach((element) => buttons.add(element));
	});

	buttons.forEach((element) => {
		if (isBusy) {
			element.setAttribute('aria-busy', 'true');
		} else {
			element.removeAttribute('aria-busy');
		}
	});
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
	const { nonce } = window.wp_kirki_ecommerce || {};
	const { method, url } = apiRoute('cart.items.add');

	const headers = { 'Content-Type': 'application/json' };

	if (nonce) {
		headers['X-WP-Nonce'] = nonce;
	}

	const response = await fetch(url, {
		method,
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

	let isAddedToCart = false;

	setBusy(button, true);
	setAddToCartState(button, LOADING_STATE);

	try {
		if (!variantId) {
			throw new Error('Add to cart: no variant matches the selected options.');
		}

		await addToCart(Number(variantId), quantity);
		isAddedToCart = true;
	} catch (error) {
		console.error(error);
	}

	setAddToCartState(button, isAddedToCart ? SUCCESS_STATE : ERROR_STATE);

	if (isAddedToCart) {
		button.dispatchEvent(
			new CustomEvent(CART_EVENTS.UPDATE, {
				bubbles: true,
				detail: { productId, variantId },
			}),
		);
	}

	const assetId = isAddedToCart ? ecomSuccess : ecomFail;

	if (assetId) {
		openGlobalAsset(assetId, { productId, variantId, trigger: button });
	}

	setTimeout(() => {
		setAddToCartState(button, IN_STOCK_STATE);
		setBusy(button, false);
	}, REVERT_SECONDS * 1000);
};

document.addEventListener('click', handleClick);
