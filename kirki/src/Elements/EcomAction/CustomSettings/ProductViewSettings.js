import React from 'react';
import { EcommerceIcon } from '../../../EcommerceIcons/EcommerceIcon';

const { kirki } = window;
const { Button, Label, Wrapper, Select, Popover, PopoverOptionItem } = kirki.molecules;
const { useState } = kirki.hooks;
const { __ } = window.wp.i18n;

const CONTENT_OPTIONS = [{ value: 'all-products', title: __('All products', 'kirki-ecommerce') }];

const TOGGLE_OPTIONS = [
	{ value: '1-grid-list', title: __('1 Grid + list', 'kirki-ecommerce') },
	{ value: '2-grids-list', title: __('2 Grids + list', 'kirki-ecommerce') },
	{ value: '3-grids-list', title: __('3 Grids + list', 'kirki-ecommerce') },
];
const HIDE_OPTIONS = [
	{ value: 'none', title: __('None', 'kirki-ecommerce') },
	{ value: 'from-mobile', title: __('From mobile', 'kirki-ecommerce') },
	{ value: 'from-tablet', title: __('From tablet', 'kirki-ecommerce') },
	{ value: 'from-desktop', title: __('From desktop', 'kirki-ecommerce') },
];

const ProductViewSettings = () => {
	const [anchorEl, setAnchorEl] = useState(null);
	const elementId = kirki.getSelectedElementId();
	const settings = kirki.getCanvasElement(elementId)?.properties?.settings || {};
	const update = (changes) => {
		const currentSettings = kirki.getCanvasElement(elementId)?.properties?.settings || {};
		kirki.updateElementProperties(elementId, { settings: { ...currentSettings, ...changes } });
	};

	const selected = CONTENT_OPTIONS.find((option) => option.value === settings.content) || CONTENT_OPTIONS[0];
	const closePopover = () => setAnchorEl(null);
	const handlePopoverOpen = (event) => setAnchorEl(event.currentTarget);
	const handleContentClick = (value) => {
		update({ content: value });
		closePopover();
	};
	const handleToggleChange = (_, value) => update({ toggle: value });
	const handleHideChange = (_, value) => update({ hide: value });

	return (
		<Wrapper>
			<Button
				cmsConnected
				fullWidth
				styleItemBtn
				leftIcon={<EcommerceIcon />}
				text={selected.title}
				active={Boolean(anchorEl)}
				onClick={handlePopoverOpen}
			/>
			<Popover
				open={Boolean(anchorEl)}
				onClose={closePopover}
				anchorEl={anchorEl}
				hidebackdrop={false}
				anchorOrigin={{ vertical: 'center', horizontal: 'center' }}
				transformOrigin={{ vertical: 'center', horizontal: 'center' }}
				margin={{ top: 32 }}
				size="md"
			>
				{CONTENT_OPTIONS.map((option) => (
					<PopoverOptionItem
						key={option.value}
						title={option.title}
						isActive={selected.value === option.value}
						onClick={() => handleContentClick(option.value)}
					/>
				))}
			</Popover>
			<Wrapper type="l-s">
				<Label name={window.wp.i18n.__('Toggle', 'kirki-ecommerce')} />
				<Select
					options={TOGGLE_OPTIONS}
					value={settings.toggle ?? '1-grid-list'}
					onChange={handleToggleChange}
					size="sm"
				/>
			</Wrapper>
			<Wrapper type="l-s">
				<Label name={window.wp.i18n.__('Hide', 'kirki-ecommerce')} />
				<Select options={HIDE_OPTIONS} value={settings.hide ?? 'none'} onChange={handleHideChange} size="sm" />
			</Wrapper>
		</Wrapper>
	);
};

export default ProductViewSettings;
