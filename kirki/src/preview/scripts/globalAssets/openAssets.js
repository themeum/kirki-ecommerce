/**
 * The open global assets, in the order they were opened, and their auto dismiss timers.
 * assetId => { container, trigger, timer, onClose }
 */
export const openAssets = new Map();

/** Only a pending modal blocks dismissal. Other assets can close while loading. */
export const isBusyModal = (container) => {
	const selector = '[kirki-ecom-modal][aria-busy="true"]';
	return container.matches(selector) || Boolean(container.querySelector(selector));
};

/**
 * Calls onDismiss after the given seconds, if the asset is still open.
 *
 * @param {string} assetId
 * @param {number|undefined} seconds Nothing happens when empty.
 * @param {Function} onDismiss
 */
export const startDismissTimer = (assetId, seconds, onDismiss) => {
	const openAsset = openAssets.get(assetId);
	if (!openAsset || !seconds) {
		return;
	}

	openAsset.timer = setTimeout(onDismiss, seconds * 1000);
};

/** @param {string} assetId */
export const stopDismissTimer = (assetId) => {
	const openAsset = openAssets.get(assetId);
	if (openAsset) {
		clearTimeout(openAsset.timer);
	}
};
