import React from 'react';
import { openEcommerceLibraryAssetEdit } from '../../../utils/libraryAssetEdit';
import { InstanceIcon } from '../../../EcommerceIcons/InstanceIcon';
import { EditOptionIcon } from '../../../EcommerceIcons/EditOptionIcon';

const { kirki } = window;
const { Button, Flex, Label, Wrapper, Popover, PopoverOptionItem } = kirki.molecules;
const { RemoveIcon, ChevronDownIcon8 } = kirki.icons;
const { useState } = kirki.hooks;
const { __ } = window.wp.i18n;

const SUCCESS_RESPONSE_TYPES = [
	{ value: 'none', title: __('None', 'kirki-ecommerce'), icon: <RemoveIcon /> },
	{
		value: 'floating-cart',
		title: __('Floating Cart', 'kirki-ecommerce'),
		icon: <InstanceIcon />,
	},
	{
		value: 'mini-cart-overlay',
		title: __('Mini Cart Overlay', 'kirki-ecommerce'),
		icon: <InstanceIcon />,
	},
	{
		value: 'cart-success-toast',
		title: __('Toast (Cart success)', 'kirki-ecommerce'),
		icon: <InstanceIcon />,
	},
	{
		value: 'cart-success-banner',
		title: __('Banner (Cart success)', 'kirki-ecommerce'),
		icon: <InstanceIcon />,
	},
	// {
	// 	value: 'cart-success-response',
	// 	title: __('In Button Response', 'kirki-ecommerce'),
	// 	icon: <InstanceIcon />,
	// 	disabled: true,
	// },
];

const FAIL_RESPONSE_TYPES = [
	{ value: 'none', title: __('None', 'kirki-ecommerce'), icon: <RemoveIcon /> },
	{
		value: 'cart-fail-toast',
		title: __('Toast (Cart fail)', 'kirki-ecommerce'),
		icon: <InstanceIcon />,
	},
	{
		value: 'cart-fail-banner',
		title: __('Banner (Cart fail)', 'kirki-ecommerce'),
		icon: <InstanceIcon />,
	},
	// {
	// 	value: 'cart-fail-response',
	// 	title: __('In Button Response', 'kirki-ecommerce'),
	// 	icon: <InstanceIcon />,
	// 	disabled: true,
	// },
];

const RESPONSE_TYPES = [
	{ group: 'success', label: __('Success', 'kirki-ecommerce'), options: SUCCESS_RESPONSE_TYPES },
	{ group: 'fail', label: __('Fail', 'kirki-ecommerce'), options: FAIL_RESPONSE_TYPES },
];

const AddToCartCustomSettings = () => {
	const [popover, setPopover] = useState(null);
	const elementId = kirki.getSelectedElementId();
	const element = kirki.getCanvasElement(elementId);
	const settings = element?.properties?.settings || {};
	const closePopover = () => setPopover(null);
	const selectResponse = (group, value) => {
		const currentSettings = kirki.getCanvasElement(elementId)?.properties?.settings || {};
		if (currentSettings[group] !== value) {
			kirki.updateElementProperties(elementId, { settings: { ...currentSettings, [group]: value } });
		}
		closePopover();
	};
	const editResponse = async (assetId) => {
		try {
			await openEcommerceLibraryAssetEdit(assetId);
		} catch (error) {
			kirki.showToastMessage('error', error.message || __('Unable to open the library asset.', 'kirki-ecommerce'));
		}
	};

	return (
		<>
			{RESPONSE_TYPES.map(({ group, label, options }) => {
				const selected = options.find((option) => option.value === settings[group]) || options[1];
				return (
					<Wrapper key={group}>
						<Wrapper type="l-s">
							<Label name={label} />
							<Flex align="center" gap={4}>
								<Button
									cmsConnected={selected.value !== 'none'}
									fullWidth
									secondary={selected.value === 'none'}
									styleItemBtn
									leftIcon={selected.icon}
									rightIcon={<ChevronDownIcon8 />}
									text={selected.title}
									active={popover?.group === group}
									style={{ flex: 1 }}
									onClick={(event) => setPopover({ group, anchor: event.currentTarget })}
								/>
								{selected.value !== 'none' && (
									<Button
										icon={<EditOptionIcon />}
										title={__('Edit response component', 'kirki-ecommerce')}
										disabled={selected.disabled}
										onClick={() => editResponse(selected.value)}
									/>
								)}
							</Flex>
						</Wrapper>
						<Popover
							open={popover?.group === group}
							onClose={closePopover}
							anchorEl={popover?.anchor}
							hidebackdrop={false}
							anchorOrigin={{ vertical: 'center', horizontal: 'center' }}
							transformOrigin={{ vertical: 'center', horizontal: 'center' }}
							size="md"
						>
							{options.map((option) => (
								<PopoverOptionItem
									key={option.value}
									title={option.title}
									leftIcon={option.icon}
									isActive={option.value === selected.value}
									disableCheckIcon
									disabled={option.disabled}
									onClick={() => {
										if (option.disabled) return;
										selectResponse(group, option.value);
									}}
								/>
							))}
						</Popover>
					</Wrapper>
				);
			})}
		</>
	);
};

export default AddToCartCustomSettings;
