import React from 'react';
import FloatingCartSettings from './FloatingCartSettings';
import { EditOptionIcon } from '../../../EcommerceIcons/EditOptionIcon';
import { EcomComponentIcon } from '../../../EcommerceIcons/EcomComponentIcon';

const { kirki } = window;
const { Button, Flex, Label, Wrapper, Popover, PopoverOptionItem } = kirki.molecules;
const { useState, useRef } = kirki.hooks;
const { __ } = window.wp.i18n;

const VIEW_CART_SHOW_OPTIONS = [
	{
		value: 'kirki-ecom-floating-cart',
		title: __('Floating Cart', 'kirki'),
		icon: <EcomComponentIcon />,
	},
];

const ViewCartSettings = ({ assetId }) => {
	const [popover, setPopover] = useState(false);
	const [openViewCartShowComp, setOpenViewCartShowComp] = useState(false);
	const elementId = kirki.getSelectedElementId();
	const element = kirki.getCanvasElement(elementId);
	const settings = element?.properties?.settings || {};
	const update = (changes) => kirki.updateElementProperties(elementId, { settings: { ...settings, ...changes } });
	const closePopover = () => setPopover(null);
	const anchorRef = useRef(null);
	const showTitle = VIEW_CART_SHOW_OPTIONS.find((option) => option.value === settings?.show)?.title;
	const showIcon = VIEW_CART_SHOW_OPTIONS.find((option) => option.value === settings?.show)?.icon;

	return (
		<>
			<Wrapper type="l-s">
				<Label name="Show" />
				<Flex align="center" gap={4}>
					<Button
						cmsConnected
						ref={anchorRef}
						fullWidth
						leftIcon={showIcon || <EcomComponentIcon />}
						text={showTitle || 'Floating Cart'}
						style={{ flex: 1 }}
						onClick={() => {
							setPopover(true);
						}}
					/>
					<Button icon={<EditOptionIcon />} onClick={() => setOpenViewCartShowComp(true)} />
				</Flex>
				<Popover
					open={Boolean(popover)}
					onClose={closePopover}
					anchorEl={anchorRef.current}
					anchorOrigin={{ vertical: 'center', horizontal: 'center' }}
					transformOrigin={{ vertical: 'center', horizontal: 'center' }}
					size="md"
				>
					{VIEW_CART_SHOW_OPTIONS.map((option) => {
						return (
							<PopoverOptionItem
								key={option.value}
								title={option.title}
								disableCheckIcon
								leftIcon={option.icon}
								isActive={settings?.show === option.value}
								onClick={() => {
									update({ show: option.value });
									closePopover();
								}}
							/>
						);
					})}
				</Popover>
			</Wrapper>
			{openViewCartShowComp && <FloatingCartSettings settings={settings} onChange={update} />}
		</>
	);
};

export default ViewCartSettings;
