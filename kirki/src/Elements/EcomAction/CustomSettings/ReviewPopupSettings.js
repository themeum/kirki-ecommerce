import React from 'react';
import { EditOptionIcon } from '../../../EcommerceIcons/EditOptionIcon';
import { openEcommerceLibraryAssetEdit } from '../../../utils/libraryAssetEdit';
import { InstanceIcon } from '../../../EcommerceIcons/InstanceIcon';
import ActionStateSettings from './ActionStateSettings';

const { kirki } = window;
const { Button, Flex, Label, Wrapper, Popover, PopoverOptionItem } = kirki.molecules;
const { useState, useRef } = kirki.hooks;
const { RemoveIcon } = kirki.icons;
const { __ } = window.wp.i18n;

const POPUP_TYPES = [
	{ value: '', title: __('None', 'kirki-ecommerce'), icon: <RemoveIcon /> },
	{ value: 'review-form-popup', title: __('Review form popup', 'kirki-ecommerce'), icon: <InstanceIcon /> },
];

/**
 * The global asset a review button opens (settings.popup, core/Renderers/Actions/SubmitReviewAction.php and
 * EditReviewAction.php), and a link to edit it in Library Edit, on the variant the button shows (variant: '' for
 * the base popup, 'inline' for the edit button, EditReviewAction::INLINE_VARIANT). Like QuickViewSettings.
 */
const ReviewPopupSettings = ({ variant = '' }) => {
	const [popover, setPopover] = useState(false);
	const elementId = kirki.getSelectedElementId();
	const element = kirki.getCanvasElement(elementId);
	const anchorRef = useRef(null);
	// The store update does not re-render the right panel by itself.
	const [popup, setPopup] = useState(element?.properties?.settings?.popup || '');
	const selected = POPUP_TYPES.find((option) => option.value === popup) || POPUP_TYPES[0];

	const update = (value) => {
		const settings = kirki.getCanvasElement(elementId)?.properties?.settings || {};
		kirki.updateElementProperties(elementId, { settings: { ...settings, popup: value } });
		setPopup(value);
	};

	const editPopup = async () => {
		try {
			await openEcommerceLibraryAssetEdit(popup, variant);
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
					ref={anchorRef}
					fullWidth
					leftIcon={selected.icon}
					text={selected.title}
					style={{ flex: 1 }}
					onClick={() => setPopover(true)}
				/>
				<Button
					icon={<EditOptionIcon />}
					title={__('Edit response component', 'kirki-ecommerce')}
					disabled={!popup}
					onClick={editPopup}
				/>
			</Flex>
			<Popover
				open={Boolean(popover)}
				onClose={() => setPopover(false)}
				anchorEl={anchorRef.current}
				anchorOrigin={{ vertical: 'center', horizontal: 'center' }}
				transformOrigin={{ vertical: 'center', horizontal: 'center' }}
				size="md"
			>
				{POPUP_TYPES.map((option) => (
					<PopoverOptionItem
						key={option.value || 'none'}
						title={option.title}
						disableCheckIcon
						leftIcon={option.icon}
						isActive={popup === option.value}
						onClick={() => {
							update(option.value);
							setPopover(false);
						}}
					/>
				))}
			</Popover>
		</Wrapper>
	);
};

/** "Write a review": the state the canvas shows, and the popup it opens. */
export const SubmitReviewSettings = () => (
	<>
		<ActionStateSettings />
		<ReviewPopupSettings />
	</>
);

/** "Change your review": the popup asset, whose inline variant it shows in place of the review. */
export const EditReviewSettings = () => <ReviewPopupSettings variant="inline" />;

export default ReviewPopupSettings;
