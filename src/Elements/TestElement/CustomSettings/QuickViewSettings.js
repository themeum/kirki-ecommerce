import React from 'react';
import { AddToCartIcon16 } from '../../AddToCart/AddToCartIcon16';

const { kirki } = window;
const { Button, Flex, Label, Wrapper, Select, Popover, PopoverOptionItem } = kirki.molecules;
const { AddNormal, RemoveIcon, DesktopIcon, CloseIcon, EditIcon } = kirki.icons;
const { useState } = kirki.hooks;
const { __ } = window.wp.i18n;

const RESPONSE_TYPES = [
	{ value: 'kirki-ecom-quick-view-side-panel', title: 'Floating side panel' },
	{ value: 'kirki-ecom-quick-view-popup', title: 'Popup' },
	{ value: 'kirki-ecom-quick-view-bottom-drawer', title: 'Bottom drawer' },
	{ value: 'kirki-ecom-quick-view-card-overlay', title: 'Overlay in card' },
];

const QuickViewSettings = () => {
	const [popover, setPopover] = useState(null);
	const elementId = kirki.getSelectedElementId();
	const element = kirki.getCanvasElement(elementId);
	const settings = element?.properties?.settings || {};
	const update = (changes) => kirki.updateElementProperties(elementId, { settings: { ...settings, ...changes } });
	const closePopover = () => setPopover(null);

	return (
		<Wrapper type="l-s">
			<Label name="Overlay" />
			<Flex direction="column" gap={6}>
				<Flex align="center" gap={4}>
					<Button
						cmsConnected
						// styleItemBtn
						fullWidth
						leftIcon={<AddToCartIcon16 />}
						text={settings.overlay}
						// active={popover?.kind === 'response' && popover.group === key && popover.index === index}
						style={{ flex: 1 }}
						onClick={
							(event) => console.log('meow')
							// setPopover({ kind: 'response', group: key, index, response, anchor: event.currentTarget })
						}
					/>
					<Button
						icon={<EditIcon />}
						title={__('Remove response', 'kirki')}
						onClick={() => {
							// update({ [key]: responses.filter((_, itemIndex) => itemIndex !== index) });
							closePopover();
						}}
					/>
				</Flex>
			</Flex>
			<Popover
				open={Boolean(popover)}
				onClose={closePopover}
				anchorEl={popover?.anchor}
				hidebackdrop
				anchorOrigin={{ vertical: 'top', horizontal: 'left' }}
				transformOrigin={{ vertical: 'top', horizontal: 'right' }}
				margin={{ right: 24 }}
				size="default"
			>
				<div style={{ padding: '6px' }}>
					{RESPONSE_TYPES.map((option) => {
						return (
							<PopoverOptionItem
								key={option.value}
								title={option.title}
								// disabled={alreadyAdded}
								// disableCheckIcon
								onClick={() => {
									// if (alreadyAdded) return;
									// update({ [popover.group]: [...responses, option.value] });
									closePopover();
								}}
							/>
						);
					})}
				</div>
			</Popover>
		</Wrapper>
	);
};

export default QuickViewSettings;
