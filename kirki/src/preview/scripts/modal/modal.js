import { getGlobalAsset, openMountedAsset } from '../globalAssets/globalAssets';

/** Open the saved dialog through the same mounted asset flow as the filter drawer. */
export const openModal = (trigger, assetId) => {
	if (!assetId) return null;
	const selector = `[kirki-ecom-modal="${CSS.escape(assetId)}"]`;
	const container = getGlobalAsset(assetId);
	const dialog = (container || trigger.ownerDocument).querySelector(selector);
	if (!dialog || dialog.open) return null;

	openMountedAsset(assetId, container || dialog, trigger, () => dialog.close());
	dialog.showModal();
	return dialog;
};

document.addEventListener('click', (event) => {
	const trigger = event.target.closest('[data-ecom-modal-open]');
	if (!trigger) return;
	event.preventDefault();
	openModal(trigger, trigger.dataset.ecomModalOpen);
});
