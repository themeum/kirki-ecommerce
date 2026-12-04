/** A close button closes its asset; a click outside closes the assets set to close that way. */
import { ASSET_ATTRIBUTE, closeGlobalAsset, getGlobalAsset } from '../globalAssets';
import { closesOnClickOutside } from '../settings';
import { openAssets } from '../openAssets';

const CLOSE_SELECTOR = '[data-ecom-close]';

/**
 * @param {Element} target The clicked element.
 * @returns {boolean} True when the target was a close button inside an asset, and it closed it.
 */
const closeFromCloseButton = (target) => {
	const closeButton = target.closest(CLOSE_SELECTOR);
	if (!closeButton) {
		return false;
	}

	const container = closeButton.closest(`[${ASSET_ATTRIBUTE}]`);
	if (!container) {
		return false;
	}

	closeGlobalAsset(container.getAttribute(ASSET_ATTRIBUTE));
	return true;
};

/** @param {Element} target The clicked element. */
const closeOnClickOutside = (target) => {
	openAssets.forEach((openAsset, assetId) => {
		const container = getGlobalAsset(assetId);
		if (!container) {
			return;
		}

		// A click on the container itself or on its overlay meta (toggleOverlay) is a click outside the panel.
		const clickedOverlay = target === container || target.matches('[kirki-ecom-meta="overlay"]');
		const clickedInside = container.contains(target) && !clickedOverlay;
		const clickedTrigger = openAsset.trigger && openAsset.trigger.contains(target);

		if (!clickedInside && !clickedTrigger && closesOnClickOutside(container)) {
			closeGlobalAsset(assetId);
		}
	});
};

/** @param {MouseEvent} event */
export const handleClick = (event) => {
	const target = event.target;
	if (!(target instanceof Element)) {
		return;
	}

	if (closeFromCloseButton(target)) {
		event.preventDefault();
		return;
	}

	closeOnClickOutside(target);
};
