import React from 'react';
import { EditOptionIcon } from '../../../EcommerceIcons/EditOptionIcon';
import { InstanceIcon } from '../../../EcommerceIcons/InstanceIcon';
import { openEcommerceLibraryAssetEdit } from '../../../utils/libraryAssetEdit';

const { kirki } = window;
const { Button, Flex, Label, Wrapper, Popover, PopoverOptionItem } = kirki.molecules;
const { useState } = kirki.hooks;
const { __ } = window.wp.i18n;

const DELETE_REVIEW_POPUP = {
	value: 'delete-review',
	title: __('Review delete popup', 'kirki-ecommerce'),
	icon: <InstanceIcon />,
};

const DeleteReviewSettings = () => {
	const [anchor, setAnchor] = useState(null);
	const elementId = kirki.getSelectedElementId();
	const settings = kirki.getCanvasElement(elementId)?.properties?.settings || {};
	const assetId = settings.popup ?? DELETE_REVIEW_POPUP.value;
	const selected = assetId === DELETE_REVIEW_POPUP.value;

	const selectPopup = () => {
		if (settings.popup !== DELETE_REVIEW_POPUP.value) {
			kirki.updateElementProperties(elementId, {
				settings: { ...settings, popup: DELETE_REVIEW_POPUP.value },
			});
		}
		setAnchor(null);
	};

	const editResponse = async () => {
		try {
			await openEcommerceLibraryAssetEdit(assetId);
		} catch (error) {
			kirki.showToastMessage('error', error.message || __('Unable to open the library asset.', 'kirki-ecommerce'));
		}
	};

	return (
		<Wrapper type="l-s">
			<Label name={__('Popup', 'kirki-ecommerce')} />
			<Flex align="center" gap={4}>
				<Button
					cmsConnected
					fullWidth
					leftIcon={DELETE_REVIEW_POPUP.icon}
					text={selected ? DELETE_REVIEW_POPUP.title : assetId}
					style={{ flex: 1 }}
					onClick={(event) => setAnchor(event.currentTarget)}
				/>
				<Button
					icon={<EditOptionIcon />}
					title={__('Edit Component', 'kirki-ecommerce')}
					disabled={!assetId}
					onClick={editResponse}
				/>
			</Flex>
			<Popover
				open={Boolean(anchor)}
				onClose={() => setAnchor(null)}
				anchorEl={anchor}
				anchorOrigin={{ vertical: 'center', horizontal: 'center' }}
				transformOrigin={{ vertical: 'center', horizontal: 'center' }}
				size="md"
			>
				<PopoverOptionItem
					title={DELETE_REVIEW_POPUP.title}
					leftIcon={DELETE_REVIEW_POPUP.icon}
					isActive={selected}
					disableCheckIcon
					onClick={selectPopup}
				/>
			</Popover>
		</Wrapper>
	);
};

export default DeleteReviewSettings;
