import React from 'react';
// import { EditOptionIcon } from '../Icons/EditOptionIcon';
// import { EcomComponentIcon } from '../Icons/EcomComponentIcon';
import QuickViewOverlaySettings from './QuickViewOverlaySettings';
import { EcomComponentIcon } from '../../../EcommerceIcons/EcomComponentIcon';
import { EditOptionIcon } from '../../../EcommerceIcons/EditOptionIcon';

const { kirki } = window;
const { Button, Flex, Label, Wrapper, Popover, PopoverOptionItem } = kirki.molecules;
const { useState, useRef } = kirki.hooks;
const { __ } = window.wp.i18n;

const OVERLAY_TYPES = [
	{ value: 'kirki-ecom-quick-view-side-panel', title: 'Floating side panel', icon: <EcomComponentIcon /> },
	{ value: 'kirki-ecom-quick-view-popup', title: 'Popup', icon: <EcomComponentIcon /> },
	{ value: 'kirki-ecom-quick-view-bottom-drawer', title: 'Bottom drawer', icon: <EcomComponentIcon /> },
	{ value: 'kirki-ecom-quick-view-card-overlay', title: 'Overlay in card', icon: <EcomComponentIcon /> },
];

const QuickViewSettings = ({ assetId }) => {
	const [popover, setPopover] = useState(false);
	const [overlaySettingsOpen, setOverlaySettingsOpen] = useState(false);
	const elementId = kirki.getSelectedElementId();
	const element = kirki.getCanvasElement(elementId);
	const settings = element?.properties?.settings || {};
	const update = (changes) => kirki.updateElementProperties(elementId, { settings: { ...settings, ...changes } });
	const closePopover = () => setPopover(null);
	const anchorRef = useRef(null);
	const overlayTitle = OVERLAY_TYPES.find((option) => option.value === settings?.overlay)?.title;
	const overlayIcon = OVERLAY_TYPES.find((option) => option.value === settings?.overlay)?.icon;

	return (
		<>
			<Wrapper type="l-s">
				<Label name="Overlay" />
				<Flex align="center" gap={4}>
					<Button
						cmsConnected
						ref={anchorRef}
						fullWidth
						leftIcon={overlayIcon}
						text={overlayTitle}
						style={{ flex: 1 }}
						onClick={() => {
							setPopover(true);
						}}
					/>
					<Button
						icon={<EditOptionIcon />}
						title={__('Edit overlay settings', 'kirki')}
						onClick={() => setOverlaySettingsOpen(true)}
					/>
				</Flex>
				<Popover
					open={Boolean(popover)}
					onClose={closePopover}
					anchorEl={anchorRef.current}
					anchorOrigin={{ vertical: 'center', horizontal: 'center' }}
					transformOrigin={{ vertical: 'center', horizontal: 'center' }}
					size="md"
				>
					{OVERLAY_TYPES.map((option) => {
						return (
							<PopoverOptionItem
								key={option.value}
								title={option.title}
								disableCheckIcon
								leftIcon={option.icon}
								isActive={settings?.overlay === option.value}
								onClick={() => {
									update({ overlay: option.value });
									closePopover();
								}}
							/>
						);
					})}
				</Popover>
			</Wrapper>
			{overlaySettingsOpen && <QuickViewOverlaySettings />}
		</>
	);
};

export default QuickViewSettings;
