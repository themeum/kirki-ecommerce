import React from 'react';

const { kirki } = window;
const { Flex, Label, Wrapper, ToggleButton, Tabs, Tab } = kirki.molecules;
const { __ } = window.wp.i18n;

const STATES = [
	{ value: 'default', label: __('Default', 'kirki') },
	{ value: 'active', label: __('Active', 'kirki') },
	{ value: 'disabled', label: __('Disabled', 'kirki') },
];

const CustomSettings = () => {
	const elementId = kirki.getSelectedElementId();
	const element = kirki.getCanvasElement(elementId);
	if (element?.properties?.type !== 'variant-color') return null;

	const settings = element.properties.settings || {};
	const update = (changes) => {
		const currentSettings = kirki.getCanvasElement(elementId)?.properties?.settings || {};
		kirki.updateElementProperties(elementId, { settings: { ...currentSettings, ...changes } });
	};

	return (
		<Wrapper>
			<Wrapper type="l-s">
				<Label name={__('State', 'kirki')} />
				<Tabs
					value={Math.max(0, STATES.findIndex((state) => state.value === settings.state))}
					onChange={(_event, index) => update({ state: STATES[index].value })}
					scrollable={false}
					isSecondary
				>
					{STATES.map((state) => <Tab key={state.value} label={state.label} />)}
				</Tabs>
			</Wrapper>
			<Flex align="center" justify="between">
				<Label name={__('Variant name', 'kirki')} />
				<ToggleButton
					name="variantName"
					defaultChecked={settings.variantName}
					onToggleChange={(value) => update({ variantName: value })}
				/>
			</Flex>
		</Wrapper>
	);
};

export default CustomSettings;
