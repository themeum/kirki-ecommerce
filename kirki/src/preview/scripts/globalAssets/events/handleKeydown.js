/** Escape closes the asset opened last. */
import { closeGlobalAsset } from '../globalAssets';
import { isBusyAsset, openAssets } from '../openAssets';

/** @param {KeyboardEvent} event */
export const handleKeydown = (event) => {
	if (event.key !== 'Escape') {
		return;
	}

	const openAssetIds = Array.from(openAssets.keys());
	const lastAssetId = openAssetIds[openAssetIds.length - 1];

	if (lastAssetId && !isBusyAsset(openAssets.get(lastAssetId).container)) {
		closeGlobalAsset(lastAssetId);
	}
};
