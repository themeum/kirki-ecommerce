import React from 'react';

const { kirki } = window;
const { Label, Wrapper, Button, Popover, PopoverOptionItem } = kirki.molecules;
const { ChevronDownIcon8 } = kirki.icons;
const { useState } = kirki.hooks;
const { __ } = window.wp.i18n;
// Dummy options
const TYPE_OPTIONS = [
	{ value: 'percentage', title: __('Percentage', 'kirki-ecommerce') },
	{ value: 'count', title: __('Count', 'kirki-ecommerce') },
];

const RatingBreakdown = () => {
	const [anchorEl, setAnchorEl] = useState(null);
	const elementId = kirki.getSelectedElementId();
	const settings = kirki.getCanvasElement(elementId)?.properties?.settings || {};
	const selected = TYPE_OPTIONS.find((option) => option.value === settings.type) || TYPE_OPTIONS[0];
	const closePopover = () => setAnchorEl(null);

	return (
		<Wrapper>
			<Wrapper type="l-s">
				<Label name={window.wp.i18n.__('Type', 'kirki-ecommerce')} />
				<Button
					secondary
					fullWidth
					styleItemBtn
					text={selected.title}
					rightIcon={<ChevronDownIcon8 />}
					active={Boolean(anchorEl)}
					onClick={(event) => setAnchorEl(event.currentTarget)}
				/>
			</Wrapper>
			<Popover
				open={Boolean(anchorEl)}
				onClose={closePopover}
				anchorEl={anchorEl}
				hidebackdrop={false}
				anchorOrigin={{ vertical: 'top', horizontal: 'left' }}
				transformOrigin={{ vertical: 'top', horizontal: 'right' }}
				margin={{ right: 24 }}
				size="md"
			>
				<div style={{ padding: '6px' }}>
					{TYPE_OPTIONS.map((option) => (
						<PopoverOptionItem
							key={option.value}
							title={option.title}
							isActive={selected.value === option.value}
							onClick={() => {
								const currentSettings = kirki.getCanvasElement(elementId)?.properties?.settings || {};
								kirki.updateElementProperties(elementId, {
									settings: { ...currentSettings, type: option.value },
								});
								closePopover();
							}}
						/>
					))}
				</div>
			</Popover>
		</Wrapper>
	);
};

export default RatingBreakdown;
