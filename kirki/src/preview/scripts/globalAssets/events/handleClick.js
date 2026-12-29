/** A close button closes its asset; a click outside closes the assets set to close that way. */
import { closeGlobalAsset } from '../globalAssets';
import { closesOnClickOutside } from '../settings';
import { isBusyModal, openAssets } from '../openAssets';

const CLOSE_SELECTOR = '[data-ecom-close], [data-ecom-cancel]';
const OVERLAY_SELECTOR = '[kirki-ecom-meta="overlay"]';

/**
 * @param {Element} target The clicked element.
 * @returns {boolean} True when the target was a close button inside an asset, and it closed it.
 */
const closeFromCloseButton = (target) => {
	const closeButton = target.closest(CLOSE_SELECTOR);
	if (!closeButton) {
		return false;
	}

	for (const [assetId, { container }] of openAssets) {
		if (container.contains(closeButton)) {
			if (!isBusyModal(container)) closeGlobalAsset(assetId);
			return true;
		}
	}
	return false;
};

/** @param {Element} target The clicked element. */
const closeOnClickOutside = (target) => {
	openAssets.forEach((openAsset, assetId) => {
		const { container } = openAsset;

		const overlay = target.closest(OVERLAY_SELECTOR);
		const clickedOverlay = target === container || target.matches('[kirki-ecom-modal]') ||
			(overlay && container.contains(overlay));
		const clickedInside = container.contains(target) && !clickedOverlay;
		const clickedTrigger = openAsset.trigger && openAsset.trigger.contains(target);

		if (!clickedInside && !clickedTrigger && closesOnClickOutside(container) && !isBusyModal(container)) {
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
