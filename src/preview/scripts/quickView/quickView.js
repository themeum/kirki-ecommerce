/** Opens the view-cart button's selected global asset with its own wrapper settings. */
import { getGlobalAsset, openGlobalAsset } from '../globalAssets/globalAssets';

const BUTTON_SELECTOR = '[kirki-ecom-action="quick-view"]';

const handleClick = (event) => {
	const target = event.target;
	const button = target instanceof Element ? target.closest(BUTTON_SELECTOR) : null;
	if (!button) {
		return;
	}

	event.preventDefault();

	const { ecomOverlay: assetId, productId, variantId } = button.dataset;

	if (!assetId) {
		return;
	}

	if (assetId === 'quick-view-card-overlay') {
		const card = button.closest('[kirki-ecom-item="product"]');
		const container = getGlobalAsset(assetId);
		if (card && container) {
			if (window.getComputedStyle(card).position === 'static') card.style.position = 'relative';
			card.appendChild(container);
		}
	}

	button.dispatchEvent(
		new CustomEvent('kirki:ecom-quick-view-open', {
			bubbles: true,
			detail: { productId, variantId },
		}),
	);

	if (assetId) openGlobalAsset(assetId, { productId, variantId, trigger: button });
};

document.addEventListener('click', handleClick);
