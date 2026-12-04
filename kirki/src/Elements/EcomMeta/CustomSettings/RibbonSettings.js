import React from 'react';
import { EcommerceIcon } from '../../../EcommerceIcons/EcommerceIcon';

const { kirki } = window;
const { Label, Wrapper, Button, Popover, PopoverOptionItem } = kirki.molecules;
const { ChevronDownIcon8 } = kirki.icons;
const { useState } = kirki.hooks;
const { __ } = window.wp.i18n;

const CONTENT_OPTIONS = [{ value: 'product-ribbon', title: __('Product ribbon', 'kirki-ecommerce') }];

const RibbonSettings = () => {
	const [anchorEl, setAnchorEl] = useState(null);
	const elementId = kirki.getSelectedElementId();
	const settings = kirki.getCanvasElement(elementId)?.properties?.settings || {};
	const selected = CONTENT_OPTIONS.find((option) => option.value === settings.content) || CONTENT_OPTIONS[0];
	const closePopover = () => setAnchorEl(null);

	const handlePopoverOpen = (event) => setAnchorEl(event.currentTarget);
	const handleContentClick = (value) => {
		const currentSettings = kirki.getCanvasElement(elementId)?.properties?.settings || {};
		kirki.updateElementProperties(elementId, {
			settings: { ...currentSettings, content: value },
		});
		closePopover();
	};

	return (
		<Wrapper>
			<Wrapper type="l-s">
				<Label name={window.wp.i18n.__('Content', 'kirki-ecommerce')} />
				<Button
					cmsConnected
					fullWidth
					styleItemBtn
					leftIcon={<EcommerceIcon />}
					rightIcon={<ChevronDownIcon8 />}
					text={selected?.title || __('Select content', 'kirki-ecommerce')}
					active={Boolean(anchorEl)}
					onClick={handlePopoverOpen}
				/>
			</Wrapper>
			<Popover
				open={Boolean(anchorEl)}
				onClose={closePopover}
				anchorEl={anchorEl}
				hidebackdrop={false}
				anchorOrigin={{ vertical: 'center', horizontal: 'center' }}
				transformOrigin={{ vertical: 'center', horizontal: 'center' }}
				size="md"
			>
				{CONTENT_OPTIONS.map((option) => (
					<PopoverOptionItem
						key={option.value}
						title={option.title}
						isActive={selected?.value === option.value}
						onClick={() => handleContentClick(option.value)}
					/>
				))}
			</Popover>
		</Wrapper>
	);
};

export default RibbonSettings;
