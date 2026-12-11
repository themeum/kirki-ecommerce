import React from 'react';
import { EcommerceIcon } from '../../../EcommerceIcons/EcommerceIcon';

const { kirki } = window;
const { Button, Label, Wrapper, Popover, PopoverOptionItem, ToggleButton, Flex } = kirki.molecules;
const { ChevronDownIcon8 } = kirki.icons;
const { useState } = kirki.hooks;
const { __ } = window.wp.i18n;

const CONTENT_OPTIONS = [{ value: 'product-review', title: __('Product Review', 'kirki-ecommerce') }];

const ReviewItemSettings = () => {
	const [anchorEl, setAnchorEl] = useState(null);
	const elementId = kirki.getSelectedElementId();
	const settings = kirki.getCanvasElement(elementId)?.properties?.settings || {};
	const { verifiedBadge = false } = settings;
	const selected = CONTENT_OPTIONS.find((option) => option.value === settings.content) || CONTENT_OPTIONS[0];
	const onChange = (changes) => {
		const currentSettings = kirki.getCanvasElement(elementId)?.properties?.settings || {};
		kirki.updateElementProperties(elementId, { settings: { ...currentSettings, ...changes } });
	};
	const closePopover = () => setAnchorEl(null);
	const handlePopoverOpen = (event) => setAnchorEl(event.currentTarget);
	const handleContentClick = (value) => {
		onChange({ content: value });
		closePopover();
	};
	const handleToggleChange = (value) => onChange({ verifiedBadge: value });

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
					text={selected.title}
					active={Boolean(anchorEl)}
					onClick={handlePopoverOpen}
				/>
			</Wrapper>
			<Flex align="center" justify="between">
				<Label name={window.wp.i18n.__('Verified badge', 'kirki-ecommerce')} />
				<ToggleButton name="verifiedBadge" defaultChecked={verifiedBadge} onToggleChange={handleToggleChange} />
			</Flex>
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
						isActive={selected.value === option.value}
						onClick={() => handleContentClick(option.value)}
					/>
				))}
			</Popover>
		</Wrapper>
	);
};

export default ReviewItemSettings;
