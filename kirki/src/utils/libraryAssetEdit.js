export const openEcommerceLibraryAssetEdit = (assetId) => {
	const reference = {
		library: 'ecommerce',
		sourceId: 'kirki-ecommerce',
		assetId,
	};

	return window.kirki.editEcommerceLibraryAsset(reference, { nested: true });
};
