/** Opens an asset of this plugin in Library Edit, on the given variant when there is one. */
export const openEcommerceLibraryAssetEdit = (assetId, assetVariantId = '') => {
	const reference = {
		library: 'ecommerce',
		sourceId: 'kirki-ecommerce',
		assetId,
	};
	if (assetVariantId) reference.assetVariantId = assetVariantId;

	return window.kirki.editEcommerceLibraryAsset(reference, { nested: true });
};
