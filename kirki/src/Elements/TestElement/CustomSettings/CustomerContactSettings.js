import React from 'react';

const { kirki } = window;
const { Wrapper, Label, Tabs, Tab } = kirki.molecules;
const { __ } = window.wp.i18n;

const STATE_TABS = [
	{ value: 'default', label: __('Default', 'kirki') },
	{ value: 'logged-in', label: __('Logged-in', 'kirki') },
];

const CustomerContactSettings = () => {
	const elementId = kirki.getSelectedElementId();
	const settings = kirki.getCanvasElement(elementId)?.properties?.settings || {};
	const handleStateChange = (_, index) => {
		const currentSettings = kirki.getCanvasElement(elementId)?.properties?.settings || {};
		kirki.updateElementProperties(elementId, {
			settings: { ...currentSettings, state: STATE_TABS[index].value },
		});
	};

	return (
		<Wrapper type="l-s">
			<Label name={window.wp.i18n.__('State', 'kirki')} />
			<Tabs
				value={Math.max(0, STATE_TABS.findIndex((tab) => tab.value === settings.state))}
				onChange={handleStateChange}
				scrollable={false}
				isSecondary
			>
				{STATE_TABS.map((tab) => (
					<Tab key={tab.value} label={tab.label} />
				))}
			</Tabs>
		</Wrapper>
	);
};

export default CustomerContactSettings;
