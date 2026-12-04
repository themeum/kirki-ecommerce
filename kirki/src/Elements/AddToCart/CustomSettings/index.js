import React from 'react';

const { kirki } = window;
const { Button, Flex, Label, Wrapper, Select, Popover, PopoverOptionItem } = kirki.molecules;
const { AddNormal, RemoveIcon, DesktopIcon, CloseIcon } = kirki.icons;
const { useState } = kirki.hooks;
const { __ } = window.wp.i18n;

const VARIANTS = [
	{ value: 'default', title: __('Default', 'kirki-ecommerce') },
	{ value: 'buy-now', title: __('Buy now', 'kirki-ecommerce') },
];
const RESPONSE_TYPES = [
	{ value: 'toast', title: __('Toast', 'kirki-ecommerce') },
	{ value: 'cart-overlay', title: __('Cart overlay', 'kirki-ecommerce') },
];

const CustomSettings = () => {
	const [popover, setPopover] = useState(null);
	const elementId = kirki.getSelectedElementId();
	const element = kirki.getCanvasElement(elementId);
	const settings = element?.properties?.settings || {};
	const update = (changes) => kirki.updateElementProperties(elementId, { settings: { ...settings, ...changes } });
	const getResponses = (key) =>
		Array.isArray(settings[key]) ? settings[key] : key === 'success' ? ['toast', 'cart-overlay'] : [];
	const responseTitle = (value) => RESPONSE_TYPES.find((option) => option.value === value)?.title || value;
	const closePopover = () => setPopover(null);
	const renderResponses = (key, label) => {
		const responses = getResponses(key);
		return (
			<Wrapper type="l-s">
				<Label name={label} />
				<Flex direction="column" gap={6}>
					{responses.map((response, index) => (
						<Flex align="center" gap={4} key={`${response}-${index}`}>
							<Button
								secondary
								styleItemBtn
								fullWidth
								leftIcon={<DesktopIcon />}
								text={responseTitle(response)}
								active={popover?.kind === 'response' && popover.group === key && popover.index === index}
								style={{ flex: 1 }}
								onClick={(event) =>
									setPopover({ kind: 'response', group: key, index, response, anchor: event.currentTarget })
								}
							/>
							<Button
								icon={<RemoveIcon />}
								title={__('Remove response', 'kirki-ecommerce')}
								onClick={() => {
									update({ [key]: responses.filter((_, itemIndex) => itemIndex !== index) });
									closePopover();
								}}
							/>
						</Flex>
					))}
					<Flex align="center" gap={4}>
						<Button
							secondary
							styleItemBtn
							fullWidth
							style={{ flex: 1 }}
							leftIcon={<AddNormal />}
							text={__('Add response', 'kirki-ecommerce')}
							onClick={(event) => setPopover({ kind: 'add', group: key, anchor: event.currentTarget })}
						/>
						<span aria-hidden="true" style={{ width: 24, flexShrink: 0 }} />
					</Flex>
				</Flex>
			</Wrapper>
		);
	};

	return (
		<Wrapper>
			<Wrapper type="l-s">
				<Label name={__('Variant', 'kirki-ecommerce')} />
				<Select
					name="variant"
					value={settings.variant || 'default'}
					options={VARIANTS}
					onChange={(_event, value) => update({ variant: value })}
				/>
			</Wrapper>
			<Wrapper type="l-s">
				<Label name={__('State', 'kirki-ecommerce')} />
				<span style={{ color: 'var(--kirki-purple-100)' }}>
					{settings.state === 'out-of-stock' ? __('Out of stock', 'kirki-ecommerce') : __('Stock in', 'kirki-ecommerce')}
				</span>
			</Wrapper>
			{renderResponses('success', __('Success', 'kirki-ecommerce'))}
			{renderResponses('fail', __('Fail', 'kirki-ecommerce'))}
			<Popover
				open={Boolean(popover)}
				onClose={closePopover}
				anchorEl={popover?.anchor}
				hidebackdrop
				anchorOrigin={{ vertical: 'top', horizontal: 'left' }}
				transformOrigin={{ vertical: 'top', horizontal: 'right' }}
				margin={{ right: 24 }}
				size="default"
				header={
					<Flex justify="between" align="center" style={{ padding: '8px 12px' }}>
						<Label
							name={popover?.kind === 'response' ? responseTitle(popover.response) : __('Add response', 'kirki-ecommerce')}
							size="large"
						/>
						<Button icon={<CloseIcon />} onClick={closePopover} />
					</Flex>
				}
			>
				{popover?.kind === 'add' ? (
					<div style={{ padding: '6px' }}>
						{RESPONSE_TYPES.map((option) => {
							const responses = getResponses(popover.group);
							const alreadyAdded = responses.includes(option.value);
							return (
								<PopoverOptionItem
									key={option.value}
									title={option.title}
									disabled={alreadyAdded}
									disableCheckIcon
									onClick={() => {
										if (alreadyAdded) return;
										update({ [popover.group]: [...responses, option.value] });
										closePopover();
									}}
								/>
							);
						})}
					</div>
				) : (
					<div style={{ padding: '8px 12px 16px' }}>
						<Label name={__('Response settings will be available later.', 'kirki-ecommerce')} />
					</div>
				)}
			</Popover>
		</Wrapper>
	);
};

export default CustomSettings;