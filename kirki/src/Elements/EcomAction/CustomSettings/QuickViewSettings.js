import React from 'react';
import { EditOptionIcon } from '../../../EcommerceIcons/EditOptionIcon';
import { openEcommerceLibraryAssetEdit } from '../../../utils/libraryAssetEdit';
import { InstanceIcon } from '../../../EcommerceIcons/InstanceIcon';

const { kirki } = window;
const { Button, Flex, Label, Wrapper, Popover, PopoverOptionItem } = kirki.molecules;
const { useState, useRef } = kirki.hooks;
const { RemoveIcon } = kirki.icons;
const { __ } = window.wp.i18n;

const OVERLAY_TYPES = [
	{ value: 'none', title: 'None', icon: <RemoveIcon /> },
	{ value: 'quick-view-side-panel', title: 'Floating side panel', icon: <InstanceIcon /> },
	{ value: 'quick-view-popup', title: 'Popup', icon: <InstanceIcon /> },
	{ value: 'quick-view-bottom-drawer', title: 'Bottom drawer', icon: <InstanceIcon /> },
	{ value: 'quick-view-card-overlay', title: 'Overlay in card', icon: <InstanceIcon /> },
];

const QuickViewSettings = () => {
	const [popover, setPopover] = useState(false);
	const elementId = kirki.getSelectedElementId();
	const element = kirki.getCanvasElement(elementId);
	const settings = element?.properties?.settings || {};
	const anchorRef = useRef(null);
	const overlayTitle = OVERLAY_TYPES.find((option) => option.value === settings?.overlay) || OVERLAY_TYPES[1];
	const overlayIcon = OVERLAY_TYPES.find((option) => option.value === settings?.overlay) || OVERLAY_TYPES[1];

	const update = (changes) => kirki.updateElementProperties(elementId, { settings: { ...settings, ...changes } });
	const closePopover = () => setPopover(null);

	const editResponse = async (assetId) => {
		try {
			await openEcommerceLibraryAssetEdit(assetId);
		} catch (error) {
			kirki.showToastMessage('error', error.message || __('Unable to open the library asset.', 'kirki-ecommerce'));
		}
	};

	return (
		<>
			<Wrapper type="l-s">
				<Label name="Overlay" />
				<Flex align="center" gap={4}>
					<Button
						cmsConnected
						ref={anchorRef}
						fullWidth
						leftIcon={overlayIcon?.icon}
						text={overlayTitle?.title}
						style={{ flex: 1 }}
						onClick={() => {
							setPopover(true);
						}}
					/>
					{
						<Button
							icon={<EditOptionIcon />}
							title={__('Edit response component', 'kirki-ecommerce')}
							disabled={!settings.overlay}
							onClick={() => editResponse(settings.overlay)}
						/>
					}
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
		</>
	);
};

export default QuickViewSettings;
