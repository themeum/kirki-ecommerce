/** Escape closes the asset opened last. */
import { closeGlobalAsset } from '../globalAssets';
import { isBusyModal, openAssets } from '../openAssets';

/** @param {KeyboardEvent} event */
export const handleKeydown = (event) => {
	if (event.key !== 'Escape') {
		return;
	}

	const openAssetIds = Array.from(openAssets.keys());
	const lastAssetId = openAssetIds[openAssetIds.length - 1];

	if (lastAssetId) {
		// Prevent the native dialog from dismissing itself while the asset is busy.
		if (isBusyModal(openAssets.get(lastAssetId).container)) {
			event.preventDefault();
			return;
		}
		closeGlobalAsset(lastAssetId);
	}
};
