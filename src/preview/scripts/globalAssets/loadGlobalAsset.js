/** Loads a global asset's live HTML from the server and puts it in its container. */
import kirkiPreview from '../../kirki';
import { playEnterAnimation } from './styles/globalAssetStyles';

/**
 * @param {string} assetId
 * @param {object} context
 * @param {string|number} [context.productId] The product the action was about.
 * @param {string|number} [context.variantId] The variant just added to the cart.
 * @param {string|number} [context.cartPage] Pages of cart lines a cart wrapper shows (CartWrapper.php).
 * @returns {Promise<string>} The asset rendered with the visitor's cart and the product.
 */
const fetchGlobalAsset = async (assetId, { productId, variantId, cartPage }) => {
	const { restUrl, nonce } = window.wp_kirki_ecommerce || {};

	const query = new URLSearchParams();
	if (productId) {
		query.set('product_id', productId);
	}
	if (variantId) {
		query.set('variant_id', variantId);
	}
	if (cartPage) {
		query.set('ecom_cart_page', cartPage);
	}

	const url = `${restUrl}global-assets/${encodeURIComponent(assetId)}?${query}`;

	const headers = {};
	if (nonce) {
		headers['X-WP-Nonce'] = nonce;
	}

	const response = await fetch(url, { credentials: 'same-origin', headers });
	if (!response.ok) {
		throw new Error(`Could not load ${assetId}: ${response.status}`);
	}

	const data = await response.json();
	return data.html || '';
};

/**
 * Replaces the asset's content with the live version, starts Kirki's scripts inside it, then plays
 * its entrance animation — only now, on the content that is actually staying, not the loading
 * placeholder showAsset briefly revealed.
 *
 * @param {HTMLElement} container
 * @param {string} assetId
 * @param {object} context { productId, variantId, cartPage }, see fetchGlobalAsset().
 */
export const loadGlobalAsset = async (container, assetId, context) => {
	try {
		container.innerHTML = await fetchGlobalAsset(assetId, context);
		kirkiPreview?.initPreviewScripts?.(container);
	} catch (error) {
		console.error(error);
	} finally {
		playEnterAnimation(container);
	}
};
