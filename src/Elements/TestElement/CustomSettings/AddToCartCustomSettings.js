import React from 'react';
import { EcommerceComponentIcon } from '../Icons/EcommerceComponentIcon';
import { EditIcon } from '../Icons/EditIcon';
import ToastSettings from './ToastSettings';
import FloatingCartSettings from './FloatingCartSettings';
import MiniCartSettings from './MiniCartSettings';
import BannerSettings from './BannerSettings';
import InButtonResponseSettings from './InButtonResponseSettings';

const { kirki } = window;
const { Button, Flex, Label, Wrapper, Popover, PopoverOptionItem } = kirki.molecules;
const { RemoveIcon } = kirki.icons;
const { useState } = kirki.hooks;
const { __ } = window.wp.i18n;

const SUCCESS_RESPONSE_TYPES = [
	{ value: 'none', title: __('None', 'kirki'), icon: <RemoveIcon /> },
	{
		value: 'floating-cart-overlay',
		title: __('Floating Cart', 'kirki'),
		icon: <EcommerceComponentIcon />,
		Component: FloatingCartSettings,
	},
	{
		value: 'mini-cart-overlay',
		title: __('Mini Cart Overlay', 'kirki'),
		icon: <EcommerceComponentIcon />,
		Component: MiniCartSettings,
	},
	{
		value: 'toast',
		title: __('Toast (Cart success)', 'kirki'),
		icon: <EcommerceComponentIcon />,
		Component: ToastSettings,
	},
	{
		value: 'banner',
		title: __('Banner (Cart success)', 'kirki'),
		icon: <EcommerceComponentIcon />,
		Component: BannerSettings,
	},
	{
		value: 'in-button-response',
		title: __('In Button Response', 'kirki'),
		icon: <EcommerceComponentIcon />,
		Component: InButtonResponseSettings,
	},
];

const FAIL_RESPONSE_TYPES = [
	{ value: 'none', title: __('None', 'kirki'), icon: <RemoveIcon /> },
	{
		value: 'toast',
		title: __('Toast (Cart fail)', 'kirki'),
		icon: <EcommerceComponentIcon />,
		Component: ToastSettings,
	},
	{
		value: 'banner',
		title: __('Banner (Cart fail)', 'kirki'),
		icon: <EcommerceComponentIcon />,
		Component: BannerSettings,
	},
	{
		value: 'in-button-response',
		title: __('In Button Response', 'kirki'),
		icon: <EcommerceComponentIcon />,
		Component: InButtonResponseSettings,
	},
];

const RESPONSE_TYPES = [
	{ group: 'success', label: __('Success', 'kirki'), options: SUCCESS_RESPONSE_TYPES },
	{ group: 'fail', label: __('Fail', 'kirki'), options: FAIL_RESPONSE_TYPES },
];

const AddToCartCustomSettings = () => {
	const [popover, setPopover] = useState(null);
	const [editingResponse, setEditingResponse] = useState(null);
	const [responses, setResponses] = useState({ success: 'none', fail: 'none' });
	const closePopover = () => setPopover(null);

	return (
		<>
			{RESPONSE_TYPES.map(({ group, label, options }) => {
				const selected = options.find((option) => option.value === responses[group]) || options[0];
				const ResponseSettings = selected.Component;
				return (
					<Wrapper key={group}>
						<Wrapper type="l-s">
							<Label name={label} />
							<Flex align="center" gap={4}>
								<Button
									cmsConnected
									fullWidth
									leftIcon={selected.icon}
									text={selected.title}
									active={popover?.group === group}
									style={{ flex: 1 }}
									onClick={(event) => setPopover({ group, anchor: event.currentTarget })}
								/>
								<Button
									icon={<EditIcon />}
									title={__('Edit response', 'kirki')}
									disabled={!ResponseSettings}
									onClick={() => {
										closePopover();
										setEditingResponse(group);
									}}
								/>
							</Flex>
						</Wrapper>
						{editingResponse === group && ResponseSettings && (
							<ResponseSettings key={`${group}-${selected.value}`} group={group} />
						)}
						<Popover
							open={popover?.group === group}
							onClose={closePopover}
							anchorEl={popover?.anchor}
							hidebackdrop
							anchorOrigin={{ vertical: 'top', horizontal: 'left' }}
							transformOrigin={{ vertical: 'top', horizontal: 'right' }}
							margin={{ right: 24 }}
							size="md"
						>
							<div style={{ padding: '6px' }}>
								{options.map((option) => (
									<PopoverOptionItem
										key={option.value}
										title={option.title}
										leftIcon={option.icon}
										disableCheckIcon
										onClick={() => {
											setResponses((previous) => ({ ...previous, [group]: option.value }));
											console.log('Add to cart response:', group, option.value);
											closePopover();
										}}
									/>
								))}
							</div>
						</Popover>
					</Wrapper>
				);
			})}
		</>
	);
};

export default AddToCartCustomSettings;
