/** Escape closes the asset opened last. */
import { closeGlobalAsset } from '../globalAssets';
import { isBusyReviewPopup, openAssets } from '../openAssets';

/** @param {KeyboardEvent} event */
export const handleKeydown = (event) => {
	if (event.key !== 'Escape') {
		return;
	}

	const openAssetIds = Array.from(openAssets.keys());
	const lastAssetId = openAssetIds[openAssetIds.length - 1];

	if (lastAssetId && !isBusyReviewPopup(openAssets.get(lastAssetId).container)) {
		closeGlobalAsset(lastAssetId);
	}
};
