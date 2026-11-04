import React from 'react';
import { AddToCartIcon16 } from '../../AddToCart/AddToCartIcon16';
import { EditOptionIcon } from '../Icons/EditOptionIcon';
import QuickViewOverlaySettings from './QuickViewOverlaySettings';

const { kirki } = window;
const { Button, Flex, Label, Wrapper, Select, Popover, PopoverOptionItem } = kirki.molecules;
const { useState, useRef } = kirki.hooks;
const { __ } = window.wp.i18n;

const RESPONSE_TYPES = [
	{ value: 'kirki-ecom-quick-view-side-panel', title: 'Floating side panel' },
	{ value: 'kirki-ecom-quick-view-popup', title: 'Popup' },
	{ value: 'kirki-ecom-quick-view-bottom-drawer', title: 'Bottom drawer' },
	{ value: 'kirki-ecom-quick-view-card-overlay', title: 'Overlay in card' },
];

const QuickViewSettings = ({ assetId }) => {
	const [popover, setPopover] = useState(false);
	const [overlaySettingsOpen, setOverlaySettingsOpen] = useState(false);
	const elementId = kirki.getSelectedElementId();
	const element = kirki.getCanvasElement(elementId);
	const settings = element?.properties?.settings || {};
	const update = (changes) => {
		const nextSettings = { ...settings, [assetId]: { ...(settings[assetId] || {}), ...changes } };
		// delete the prev overlay settings if new overlay is assigned
		const prevOverlay = settings[assetId]?.overlay;
		if ('overlay' in changes && prevOverlay && prevOverlay !== changes.overlay) {
			delete nextSettings[prevOverlay];
		}
		kirki.updateElementProperties(elementId, { settings: nextSettings });
	};
	const closePopover = () => setPopover(null);
	const anchorRef = useRef(null);
	const overlayTitle = RESPONSE_TYPES.find((option) => option.value === settings[assetId]?.overlay)?.title;

	return (
		<>
			<Wrapper type="l-s">
				<Label name="Overlay" />
				<Flex direction="column" gap={6}>
					<Flex align="center" gap={4}>
						<Button
							cmsConnected
							ref={anchorRef}
							fullWidth
							leftIcon={<AddToCartIcon16 />}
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
				</Flex>
				<Popover
					open={Boolean(popover)}
					onClose={closePopover}
					anchorEl={anchorRef.current}
					anchorOrigin={{ vertical: 'center', horizontal: 'left' }}
					transformOrigin={{ vertical: 'center', horizontal: 'right' }}
					margin={{ right: 24 }}
					size="default"
				>
					<div style={{ padding: '6px' }}>
						{RESPONSE_TYPES.map((option) => {
							return (
								<PopoverOptionItem
									key={option.value}
									title={option.title}
									disableCheckIcon
									leftIcon={<AddToCartIcon16 />}
									isActive={settings[assetId]?.overlay === option.value}
									onClick={() => {
										update({ overlay: option.value });
										closePopover();
									}}
								/>
							);
						})}
					</div>
				</Popover>
			</Wrapper>
			{overlaySettingsOpen && <QuickViewOverlaySettings assetId={settings[assetId]?.overlay} />}
		</>
	);
};

export default QuickViewSettings;
