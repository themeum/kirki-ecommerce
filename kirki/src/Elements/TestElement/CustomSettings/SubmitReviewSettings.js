import React from 'react';
import { EcommerceIcon } from '../../../EcommerceIcons/EcommerceIcon';
import { EditOptionIcon } from '../../../EcommerceIcons/EditOptionIcon';

const { kirki } = window;
const { Wrapper, Label, Button, Popover, PopoverOptionItem } = kirki.molecules;
const { RemoveIcon, ChevronDownIcon8 } = kirki.icons;
const { useState } = kirki.hooks;
const { __ } = window.wp.i18n;

const SHOW_OPTIONS = [
	{ value: 'none', title: __('None', 'kirki-ecommerce'), icon: <RemoveIcon /> },
	{ value: 'review-form', title: __('Review form', 'kirki-ecommerce'), icon: <EcommerceIcon /> },
];

const SubmitReviewSettings = () => {
	const [anchorEl, setAnchorEl] = useState(null);
	const elementId = kirki.getSelectedElementId();
	const settings = kirki.getCanvasElement(elementId)?.properties?.settings || {};
	const selected = SHOW_OPTIONS.find((option) => option.value === settings.show) || SHOW_OPTIONS[0];
	const closePopover = () => setAnchorEl(null);
	const handlePopoverOpen = (event) => setAnchorEl(event.currentTarget);
	const handleShowClick = (value) => {
		const currentSettings = kirki.getCanvasElement(elementId)?.properties?.settings || {};
		kirki.updateElementProperties(elementId, { settings: { ...currentSettings, show: value } });
		closePopover();
	};
	const handleEditClick = () => {
		closePopover();
		console.log('Edit submit review settings:', selected.value);
	};

	return (
		<Wrapper>
			<Wrapper type="l-s">
				<Label name={window.wp.i18n.__('Show', 'kirki-ecommerce')} />
				<Wrapper type="s-i">
					<Button
						cmsConnected={selected.value !== 'none'}
						secondary={selected.value === 'none'}
						fullWidth
						styleItemBtn
						leftIcon={selected.icon}
						rightIcon={<ChevronDownIcon8 />}
						text={selected.title}
						active={Boolean(anchorEl)}
						onClick={handlePopoverOpen}
					/>
					<Button
						icon={<EditOptionIcon />}
						title={__('Edit review form', 'kirki-ecommerce')}
						disabled={selected.value === 'none'}
						onClick={handleEditClick}
					/>
				</Wrapper>
			</Wrapper>
			<Popover
				open={Boolean(anchorEl)}
				onClose={closePopover}
				anchorEl={anchorEl}
				hidebackdrop={false}
				anchorOrigin={{ vertical: 'top', horizontal: 'left' }}
				transformOrigin={{ vertical: 'top', horizontal: 'right' }}
				margin={{ right: -180, top: 28 }}
				size="md"
			>
				<div style={{ padding: '6px' }}>
					{SHOW_OPTIONS.map((option) => (
						<PopoverOptionItem
							key={option.value}
							title={option.title}
							leftIcon={option.icon}
							isActive={selected.value === option.value}
							onClick={() => handleShowClick(option.value)}
						/>
					))}
				</div>
			</Popover>
		</Wrapper>
	);
};

export default SubmitReviewSettings;
