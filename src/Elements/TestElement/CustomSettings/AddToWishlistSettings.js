import React from 'react';
import { EditOptionIcon } from '../Icons/EditOptionIcon';
import { EcomComponentIcon } from '../Icons/EcomComponentIcon';
import BannerSettings from './BannerSettings';

const { kirki } = window;
const { Button, Flex, Label, Wrapper, Popover, PopoverOptionItem } = kirki.molecules;
const { RemoveIcon } = kirki.icons;
const { useState } = kirki.hooks;
const { __ } = window.wp.i18n;

const RESPONSE_TYPES = [
	{ value: 'kirki-ecom-wishlist-none', title: 'None', icon: <RemoveIcon /> },
	{ value: 'kirki-ecom-wishlist-banner', title: 'Banner', icon: <EcomComponentIcon /> },
	{ value: 'kirki-ecom-wishlist-toast', title: 'Toast', icon: <EcomComponentIcon /> },
];

const AddToWishlistSettings = ({ assetId }) => {
	const [popover, setPopover] = useState(null);
	const [bannerSettingsOpen, setBannerSettingsOpen] = useState(false);
	const elementId = kirki.getSelectedElementId();
	const element = kirki.getCanvasElement(elementId);
	const settings = element?.properties?.settings || {};
	const update = (changes) => kirki.updateElementProperties(elementId, { settings: { ...settings, ...changes } });
	const closePopover = () => setPopover(null);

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
								RESPONSE_TYPES.find((option) => option.value === settings?.success)?.icon || <EcomComponentIcon />
							}
							text={RESPONSE_TYPES.find((option) => option.value === settings?.success)?.title || 'Banner'}
							style={{ flex: 1 }}
							onClick={(event) => setPopover({ key: 'success', anchor: event.currentTarget })}
						/>
						<Button
							disabled={settings?.success === 'kirki-ecom-wishlist-none'}
							icon={<EditOptionIcon />}
							onClick={() => setBannerSettingsOpen(true)}
						/>
					</Flex>
				</Wrapper>
				<Wrapper type="l-s">
					<Label name="Fail" />
					<Flex align="center" gap={4}>
						<Button
							cmsConnected
							fullWidth
							leftIcon={RESPONSE_TYPES.find((option) => option.value === settings?.fail)?.icon || <EcomComponentIcon />}
							text={RESPONSE_TYPES.find((option) => option.value === settings?.fail)?.title || 'Banner'}
							style={{ flex: 1 }}
							onClick={(event) => setPopover({ key: 'fail', anchor: event.currentTarget })}
						/>
						<Button
							disabled={settings?.fail === 'kirki-ecom-wishlist-none'}
							icon={<EditOptionIcon />}
							onClick={() => setBannerSettingsOpen(true)}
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
					{RESPONSE_TYPES.map((option) => {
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
			{bannerSettingsOpen && <BannerSettings />}
		</>
	);
};

export default AddToWishlistSettings;
