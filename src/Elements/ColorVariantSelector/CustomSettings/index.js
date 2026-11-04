import React from 'react';

const { kirki } = window;
const { Flex, Label, Wrapper, Select, ToggleButton } = kirki.molecules;
const { CloseIcon } = kirki.icons;
const { useState } = kirki.hooks;
const { __ } = window.wp.i18n;

const VARIANTS = [
	{ value: 'large', title: __('Large', 'kirki') },
	{ value: 'medium', title: __('Medium', 'kirki') },
	{ value: 'small', title: __('Small', 'kirki') },
];

const CustomSettings = () => {
	const elementId = kirki.getSelectedElementId();
	const element = kirki.getCanvasElement(elementId);
	const settings = element?.properties?.settings || {};
	const update = (changes) => kirki.updateElementProperties(elementId, { settings: { ...settings, ...changes } });

	return (
		<Wrapper>
			{/* <Wrapper type="l-s">
				<Label name={__('Variant', 'kirki')} />
				<Select
					name="variant"
					value={settings.variant || 'medium'}
					options={VARIANTS}
					onChange={(_event, value) => update({ variant: value })}
				/>
			</Wrapper> */}
			{/* <Wrapper type="l-s">
				<Label name={__('State', 'kirki')} />
				<span style={{ color: 'var(--kirki-purple-100)' }}>
					{settings.state === 'out-of-stock' ? __('Out of stock', 'kirki') : __('Stock in', 'kirki')}
				</span>
			</Wrapper> */}
			<Flex align="center" justify="between">
				<Label name={__('Current variant label', 'kirki')} />
				<ToggleButton
					name="currentVariantLabel"
					defaultChecked={settings.currentVariantLabel}
					onToggleChange={(value) => update({ currentVariantLabel: value })}
				/>
			</Flex>
			<Flex align="center" justify="between">
				<Label name={__('Hide when unavailable', 'kirki')} />
				<ToggleButton
					name="hideUnavailable"
					defaultChecked={settings.hideUnavailable}
					onToggleChange={(value) => update({ hideUnavailable: value })}
				/>
			</Flex>
		</Wrapper>
	);
};

export default CustomSettings;
