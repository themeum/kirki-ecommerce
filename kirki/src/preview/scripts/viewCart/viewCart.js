/** Opens the view-cart button's selected global asset (the view-cart instance). view-cart-link is a plain link. */
import { ASSET_ATTRIBUTE, getGlobalAsset, openGlobalAsset } from '../globalAssets/globalAssets';

const BUTTON_SELECTOR = '[kirki-ecom-action="view-cart"]';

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

document.addEventListener('click', handleClick);
