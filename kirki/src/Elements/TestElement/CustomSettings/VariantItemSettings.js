import React from 'react';

const { kirki } = window;
const { Flex, Label, Wrapper, ToggleButton, Tabs, Tab } = kirki.molecules;

const STATE_TABS = [
	{ value: 'default', label: 'Default' },
	{ value: 'active', label: 'Active' },
	{ value: 'disabled', label: 'Disabled' },
];

const VariantItemSettings = () => {
	const elementId = kirki.getSelectedElementId();
	const element = kirki.getCanvasElement(elementId);
	const settings = element?.properties?.settings || {};
	const update = (changes) => kirki.updateElementProperties(elementId, { settings: { ...settings, ...changes } });

	return (
		<Wrapper>
			<Wrapper type="l-s">
				<Label name={window.wp.i18n.__('State', 'kirki-ecommerce')} />
				<Tabs
					value={STATE_TABS.findIndex((tab) => tab.value === settings?.state) || 0}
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
				<Label name={window.wp.i18n.__('Variant name', 'kirki-ecommerce')} />
				<ToggleButton
					name="variantName"
					defaultChecked={settings.variantName}
					onToggleChange={(value) => update({ variantName: value })}
				/>
			</Flex>
		</Wrapper>
	);
};

export default VariantItemSettings;
