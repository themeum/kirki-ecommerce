import React from 'react';
import { EcomComponentIcon } from '../../../EcommerceIcons/EcomComponentIcon';
import { openEcommerceLibraryAssetEdit } from '../../../utils/libraryAssetEdit';
import { EditOptionIcon } from '../../../EcommerceIcons/EditOptionIcon';

const { kirki } = window;
const { Button, Flex, Label, Wrapper, Popover, PopoverOptionItem } = kirki.molecules;
const { RemoveIcon } = kirki.icons;
const { useState } = kirki.hooks;
const { __ } = window.wp.i18n;

const SUCCESS_WISHLIST = [
	{ value: 'wishlist-none', title: 'None', icon: <RemoveIcon /> },
	{ value: 'wishlist-success-toast', title: 'Toast (Wishlist success)', icon: <EcomComponentIcon /> },
	{ value: 'wishlist-success-banner', title: 'Banner (Wishlist success)', icon: <EcomComponentIcon /> },
	{ value: 'mini-wishlist', title: 'Mini wishlist', icon: <EcomComponentIcon /> },
];

const FAIL_WISHLIST = [
	{ value: 'wishlist-none', title: 'None', icon: <RemoveIcon /> },
	{ value: 'wishlist-fail-toast', title: 'Toast (Wishlist fail)', icon: <EcomComponentIcon /> },
	{ value: 'wishlist-fail-banner', title: 'Banner (Wishlist fail)', icon: <EcomComponentIcon /> },
	{ value: 'login-prompt-overlay', title: 'Login prompt overlay', icon: <EcomComponentIcon /> },
];

const RESPONSE_TYPES = {
	success: { options: SUCCESS_WISHLIST },
	fail: { options: FAIL_WISHLIST },
};

const AddToWishlistSettings = ({ assetId }) => {
	const [popover, setPopover] = useState(null);
	const elementId = kirki.getSelectedElementId();
	const element = kirki.getCanvasElement(elementId);
	const settings = element?.properties?.settings || {};
	const update = (changes) => kirki.updateElementProperties(elementId, { settings: { ...settings, ...changes } });
	const closePopover = () => setPopover(null);

	const editResponse = async (assetId) => {
		try {
			await openEcommerceLibraryAssetEdit(assetId);
		} catch (error) {
			kirki.showToastMessage('error', error.message || __('Unable to open the library asset.', 'kirki'));
		}
	};

	return (
		<>
			<Wrapper>
				<Wrapper type="l-s">
					<Label name="Success" />
					<Flex align="center" gap={4}>
						<Button
							cmsConnected
							fullWidth
							leftIcon={
								SUCCESS_WISHLIST.find((option) => option.value === settings?.success)?.icon || <EcomComponentIcon />
							}
							text={
								SUCCESS_WISHLIST.find((option) => option.value === settings?.success)?.title ||
								'Toast (Wishlist success)'
							}
							style={{ flex: 1 }}
							onClick={(event) => setPopover({ key: 'success', anchor: event.currentTarget })}
						/>
						<Button
							disabled={settings?.success === 'wishlist-none'}
							icon={<EditOptionIcon />}
							onClick={() => editResponse(settings?.success)}
						/>
					</Flex>
				</Wrapper>
				<Wrapper type="l-s">
					<Label name="Fail" />
					<Flex align="center" gap={4}>
						<Button
							cmsConnected
							fullWidth
							leftIcon={FAIL_WISHLIST.find((option) => option.value === settings?.fail)?.icon || <EcomComponentIcon />}
							text={FAIL_WISHLIST.find((option) => option.value === settings?.fail)?.title || 'Toast (Wishlist fail)'}
							style={{ flex: 1 }}
							onClick={(event) => setPopover({ key: 'fail', anchor: event.currentTarget })}
						/>
						<Button
							disabled={settings?.fail === 'wishlist-none'}
							icon={<EditOptionIcon />}
							onClick={() => editResponse(settings?.fail)}
						/>
					</Flex>
				</Wrapper>
				<Popover
					open={Boolean(popover)}
					onClose={closePopover}
					anchorEl={popover?.anchor}
					anchorOrigin={{ vertical: 'center', horizontal: 'center' }}
					transformOrigin={{ vertical: 'center', horizontal: 'center' }}
					size="md"
				>
					{(RESPONSE_TYPES[popover?.key || 'success'].options || []).map((option) => {
						return (
							<PopoverOptionItem
								key={option.value}
								title={option.title}
								disableCheckIcon
								leftIcon={option.icon}
								isActive={settings?.[popover?.key] === option.value}
								onClick={() => {
									update({ [popover.key]: option.value });
									closePopover();
								}}
							/>
						);
					})}
				</Popover>
			</Wrapper>
		</>
	);
};

export default AddToWishlistSettings;
