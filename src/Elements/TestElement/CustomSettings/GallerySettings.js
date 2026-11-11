import React from 'react';
import { EcomComponentIcon } from '../Icons/EcomComponentIcon';
import GalleryNavigationSettings from './GalleryNavigationSettings';
import { GALLERY_NAV_TYPES } from './utils';
const { kirki } = window;
const { Wrapper, Label, Button, Popover, PopoverOptionItem, Tabs, Tab, Flex, ToggleButton, Select } = kirki.molecules;
const { Dots14Icon, Arrow14Icon, ChevronDownIcon8, CloseIcon } = kirki.icons;
const { __ } = window.wp.i18n;
const { useState } = kirki.hooks;

const STATE_TABS = [
	{ value: 'hidden', label: 'Hidden' },
	{ value: 'visible', label: 'Visible' },
	{ value: 'loading', label: 'Loading' },
];

const MAGNIFIER_OPTIONS = [
	{ value: 'window-zoom', title: __('Window zoom', 'kirki') },
	{ value: 'pinch-zoom', title: __('Pinch zoom', 'kirki') },
];

const TYPE_OPTIONS = [
	{ value: 'slider', title: __('Slider', 'kirki') },
	{ value: 'stacked', title: __('Stacked', 'kirki') },
	{ value: 'grid', title: __('Grid', 'kirki') },
];

const STRIP_TYPE_OPTIONS = [
	{ value: 'left', title: __('Left', 'kirki') },
	{ value: 'right', title: __('Right', 'kirki') },
	{ value: 'bottom', title: __('Bottom', 'kirki') },
];

const CONTENT_OPTIONS = [{ value: 'product-images', title: __('Product images', 'kirki') }];

const GallerySettings = () => {
	const [openPopover, setOpenPopover] = useState(false);
	const elementId = kirki.getSelectedElementId();
	const element = kirki.getCanvasElement(elementId);
	const settings = element?.properties?.settings || {};
	const {
		content = 'product-images',
		type = 'slider',
		stripType = 'left',
		magnifier = false,
		magnifierType = 'window-zoom',
		state,
		syncToVariant = false,
	} = settings;
	const update = (changes) => kirki.updateElementProperties(elementId, { settings: { ...settings, ...changes } });
	const closePopover = () => setOpenPopover(false);
	// Indicators and arrows share this one popover; its key picks the config
	// GalleryNavigationSettings renders. The 'content' key shows a dropdown of
	// CONTENT_OPTIONS in the same popover instead.
	const navType = GALLERY_NAV_TYPES[openPopover?.key];
	const isContentOpen = openPopover?.key === 'content';
	const navName = (key) => {
		const { names, settingKey, defaultName } = GALLERY_NAV_TYPES[key];
		return names[settings[settingKey] || defaultName];
	};

	return (
		<Wrapper>
			<Button
				cmsConnected
				leftIcon={<EcomComponentIcon />}
				rightIcon={<ChevronDownIcon8 />}
				text={CONTENT_OPTIONS.find((option) => option.value === content)?.title}
				active={isContentOpen}
				style={{ flex: 1 }}
				onClick={(event) => setOpenPopover({ key: 'content', anchor: event.currentTarget })}
			/>
			<Wrapper type="l-s">
				<Label name={__('Type', 'kirki')} />
				<Select
					secondary
					value={type}
					options={TYPE_OPTIONS}
					onChange={(e, value) => {
						update({ type: value });
					}}
				/>
			</Wrapper>
			<Wrapper type="l-s">
				<Label name={__('Strip type', 'kirki')} />
				<Select
					secondary
					value={stripType}
					options={STRIP_TYPE_OPTIONS}
					onChange={(e, value) => {
						update({ stripType: value });
					}}
				/>
			</Wrapper>
			<Wrapper type="l-s">
				<Label name={window.wp.i18n.__('Indicators', 'kirki')} />

				<Button
					secondary
					styleItemBtn
					leftIcon={<Dots14Icon />}
					text={navName('indicator')}
					active={openPopover?.key === 'indicator'}
					onClick={(event) => setOpenPopover({ key: 'indicator', anchor: event.currentTarget })}
				/>
			</Wrapper>

			<Wrapper type="l-s">
				<Label name={window.wp.i18n.__('Arrows', 'kirki')} />

				<Button
					secondary
					styleItemBtn
					leftIcon={<Arrow14Icon />}
					text={navName('arrow')}
					active={openPopover?.key === 'arrow'}
					onClick={(event) => setOpenPopover({ key: 'arrow', anchor: event.currentTarget })}
				/>
			</Wrapper>

			<Wrapper type="l-s">
				<Label name={__('Magnifier', 'kirki')} />
				<Flex align="center" gap={6}>
					{/* The zoom type only applies while the magnifier is on. */}
					<Select
						secondary
						disabled={!magnifier}
						value={magnifierType}
						options={MAGNIFIER_OPTIONS}
						onChange={(e, value) => {
							update({ magnifierType: value });
						}}
					/>
					<ToggleButton defaultChecked={magnifier} onToggleChange={(value) => update({ magnifier: value })} />
				</Flex>
			</Wrapper>

			<Wrapper type="l-s">
				<Label name={window.wp.i18n.__('State', 'kirki')} />
				<Tabs
					value={STATE_TABS.findIndex((tab) => tab.value === state) || 0}
					onChange={(_ev, index) => update({ state: STATE_TABS[index].value })}
					scrollable={false}
					isSecondary
				>
					{STATE_TABS.map((tab) => (
						<Tab key={tab.value} label={tab.label} />
					))}
				</Tabs>
			</Wrapper>

			<Flex align="center" justify="between">
				<Label name={__('Always sync to variant', 'kirki')} />
				<ToggleButton defaultChecked={syncToVariant} onToggleChange={(value) => update({ syncToVariant: value })} />
			</Flex>
			<Popover
				open={Boolean(navType) || isContentOpen}
				anchorEl={openPopover?.anchor}
				onClose={closePopover}
				hidebackdrop={false}
				context={window}
				anchorOrigin={{
					vertical: 'top',
					horizontal: 'left',
				}}
				transformOrigin={{
					vertical: 'top',
					horizontal: 'right',
				}}
				header={
					navType && (
						<>
							<Label name={navType.title} size="large" />
							<Button icon={<CloseIcon />} onClick={closePopover} />
						</>
					)
				}
				margin={{ right: 23 }}
				size={isContentOpen ? 'md' : 'default'}
			>
				{isContentOpen ? (
					CONTENT_OPTIONS.map((option) => (
						<PopoverOptionItem
							key={option.value}
							title={option.title}
							disableCheckIcon
							leftIcon={<EcomComponentIcon />}
							isActive={content === option.value}
							onClick={() => {
								update({ content: option.value });
								closePopover();
							}}
						/>
					))
				) : (
					<div style={{ padding: '0 12px 16px' }}>
						<GalleryNavigationSettings type={openPopover?.key} settings={settings} onChange={update} />
					</div>
				)}
			</Popover>
		</Wrapper>
	);
};

export default GallerySettings;
