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

const BUTTON_SELECTOR = '[kirki-ecom-action="add-to-cart"]';
const PRODUCT_SELECTOR = '[kirki-ecom-item="product"]';
const STEPPER_SELECTOR = '[data-ecom-state="quantity-stepper"]';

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
	let added = false;

	button.setAttribute('aria-busy', 'true');
	try {
		if (!variantId) {
			throw new Error('Add to cart: no variant matches the selected options.');
		}
		await addToCart(Number(variantId), quantity);
		added = true;
	} catch (error) {
		console.error(error);
	} finally {
		button.removeAttribute('aria-busy');
	}

	if (added) {
		button.dispatchEvent(
			new CustomEvent(CART_EVENTS.UPDATE, { bubbles: true, detail: { productId, variantId } }),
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
