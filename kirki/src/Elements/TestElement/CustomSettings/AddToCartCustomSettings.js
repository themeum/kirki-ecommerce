import React from 'react';
import ToastSettings from './ToastSettings';
import FloatingCartSettings from './FloatingCartSettings';
import MiniCartSettings from './MiniCartSettings';
import BannerSettings from './BannerSettings';
import InButtonResponseSettings from './InButtonResponseSettings';
import { EditOptionIcon } from '../../../EcommerceIcons/EditOptionIcon';
import { InstanceIcon } from '../../../EcommerceIcons/InstanceIcon';

const { kirki } = window;
const { Button, Flex, Label, Wrapper, Popover, PopoverOptionItem } = kirki.molecules;
const { RemoveIcon, ChevronDownIcon8 } = kirki.icons;
const { useState } = kirki.hooks;
const { __ } = window.wp.i18n;

const SUCCESS_RESPONSE_TYPES = [
	{ value: 'none', title: __('None', 'kirki-ecommerce'), icon: <RemoveIcon /> },
	{
		value: 'kirki-ecom-floating-cart',
		title: __('Floating Cart', 'kirki-ecommerce'),
		icon: <InstanceIcon />,
		Component: FloatingCartSettings,
	},
	{
		value: 'kirki-ecom-mini-cart-overlay',
		title: __('Mini Cart Overlay', 'kirki-ecommerce'),
		icon: <InstanceIcon />,
		Component: MiniCartSettings,
	},
	{
		value: 'kirki-ecom-cart-success-toast',
		title: __('Toast (Cart success)', 'kirki-ecommerce'),
		icon: <InstanceIcon />,
		Component: ToastSettings,
	},
	{
		value: 'kirki-ecom-cart-success-banner',
		title: __('Banner (Cart success)', 'kirki-ecommerce'),
		icon: <InstanceIcon />,
		Component: BannerSettings,
	},
	{
		value: 'kirki-ecom-cart-success-button-response',
		title: __('In Button Response', 'kirki-ecommerce'),
		icon: <InstanceIcon />,
		Component: InButtonResponseSettings,
		disabled: true,
	},
];

const FAIL_RESPONSE_TYPES = [
	{ value: 'none', title: __('None', 'kirki-ecommerce'), icon: <RemoveIcon /> },
	{
		value: 'kirki-ecom-cart-fail-toast',
		title: __('Toast (Cart fail)', 'kirki-ecommerce'),
		icon: <InstanceIcon />,
		Component: ToastSettings,
	},
	{
		value: 'kirki-ecom-cart-fail-banner',
		title: __('Banner (Cart fail)', 'kirki-ecommerce'),
		icon: <InstanceIcon />,
		Component: BannerSettings,
	},
	{
		value: 'kirki-ecom-cart-fail-button-response',
		title: __('In Button Response', 'kirki-ecommerce'),
		icon: <InstanceIcon />,
		Component: InButtonResponseSettings,
		disabled: true,
	},
];

const RESPONSE_TYPES = [
	{ group: 'success', label: __('Success', 'kirki-ecommerce'), options: SUCCESS_RESPONSE_TYPES },
	{ group: 'fail', label: __('Fail', 'kirki-ecommerce'), options: FAIL_RESPONSE_TYPES },
];

const RESPONSE_SETTING_KEYS = ['animation', 'dismiss', 'closeOnClickOutside', 'closeButton', 'overlayBackground'];

const AddToCartCustomSettings = () => {
	const [popover, setPopover] = useState(null);
	const [editingResponse, setEditingResponse] = useState(null);
	const elementId = kirki.getSelectedElementId();
	const element = kirki.getCanvasElement(elementId);
	const settings = element?.properties?.settings || {};
	const updateSettings = (changes) => {
		const currentSettings = kirki.getCanvasElement(elementId)?.properties?.settings || {};
		kirki.updateElementProperties(elementId, {
			settings: {
				...currentSettings,
				...changes,
			},
		});
	};
	const closePopover = () => setPopover(null);
	const selectResponse = (group, value) => {
		const currentSettings = kirki.getCanvasElement(elementId)?.properties?.settings || {};
		if ((currentSettings[group] || 'none') !== value) {
			const nextSettings = { ...currentSettings, [group]: value };
			RESPONSE_SETTING_KEYS.forEach((key) => delete nextSettings[key]);
			kirki.updateElementProperties(elementId, { settings: nextSettings });
		}
		closePopover();
	};

	return (
		<>
			{RESPONSE_TYPES.map(({ group, label, options }) => {
				const selected = options.find((option) => option.value === settings[group]) || options[0];
				const ResponseSettings = selected.Component;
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
								<Button
									icon={<EditOptionIcon />}
									title={__('Edit response', 'kirki-ecommerce')}
									disabled={!ResponseSettings || selected.disabled}
									onClick={() => {
										closePopover();
										setEditingResponse(group);
									}}
								/>
							</Flex>
						</Wrapper>
						{editingResponse === group && ResponseSettings && (
							<ResponseSettings
								key={`${elementId}-${group}-${selected.value}`}
								group={group}
								settings={settings}
								onChange={updateSettings}
							/>
						)}
						<Popover
							open={popover?.group === group}
							onClose={closePopover}
							anchorEl={popover?.anchor}
							hidebackdrop={false}
							anchorOrigin={{ vertical: 'top', horizontal: 'left' }}
							transformOrigin={{ vertical: 'top', horizontal: 'right' }}
							margin={{ right: -180, top: 28 }}
							size="md"
						>
							{options.map((option) => (
								<PopoverOptionItem
									key={option.value}
									title={option.title}
									leftIcon={option.icon}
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
