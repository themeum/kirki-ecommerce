import React from 'react';

const { kirki } = window;
const { Flex, Label, Wrapper, ToggleButton, Tabs, Tab } = kirki.molecules;
const { __ } = window.wp.i18n;

const STATES = [
	{ value: 'default', label: __('Default', 'kirki-ecommerce') },
	{ value: 'active', label: __('Active', 'kirki-ecommerce') },
	{ value: 'disabled', label: __('Disabled', 'kirki-ecommerce') },
];

const VariantItemSettings = () => {
	const elementId = kirki.getSelectedElementId();
	const element = kirki.getCanvasElement(elementId);
	const settings = element?.properties?.settings || {};
	const update = (changes) => {
		const currentSettings = kirki.getCanvasElement(elementId)?.properties?.settings || {};
		kirki.updateElementProperties(elementId, { settings: { ...currentSettings, ...changes } });
	};

	return (
		<>
			<Wrapper type="l-s">
				<Label name={__('State', 'kirki-ecommerce')} />
				<Tabs
					value={Math.max(
						0,
						STATES.findIndex((state) => state.value === settings?.state),
					)}
					onChange={(_event, index) => update({ state: STATES[index].value })}
					scrollable={false}
					isSecondary
				>
					{STATES.map((state) => (
						<Tab key={state.value} label={state.label} />
					))}
				</Tabs>
			</Wrapper>
			<Flex align="center" justify="between">
				<Label name={__('Variant name', 'kirki-ecommerce')} />
				<ToggleButton
					name="variantName"
					defaultChecked={settings?.variantName}
					onToggleChange={(value) => update({ variantName: value })}
				/>
			</Flex>
		</>
	);
};

export default VariantItemSettings;
