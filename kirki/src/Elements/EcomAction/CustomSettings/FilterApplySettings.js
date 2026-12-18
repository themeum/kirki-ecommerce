import React from 'react';

const { kirki } = window;
const { Label, Wrapper, Select, Tabs, Tab } = kirki.molecules;
const { useState } = kirki.hooks;
const { __ } = window.wp.i18n;

const STATES = [
	{ value: 'default', label: __('Default', 'kirki-ecommerce') },
	{ value: 'disabled', label: __('Disabled', 'kirki-ecommerce') },
];

/**
 * "Show on" of a filter panel's Apply button: from which device it shows, like the navigation's
 * hamburger "Show on". While it shows, its filter panels wait for it (Ecommerce/src/preview/scripts/filter/panel.js).
 * Saved as settings.applyOn: a viewport id, 'md' for every device, '' never.
 *
 * "State" (settings.state) picks which state child (EcomItem type filter-apply-state) the canvas shows, like
 * a collection's UI state. On the page the filters pick it: "disabled" while nothing is picked.
 */
const FilterApplySettings = () => {
	const elementId = kirki.getSelectedElementId();
	// The store update does not re-render the right panel by itself.
	const [applyOn, setApplyOn] = useState(kirki.getCanvasElement(elementId)?.properties?.settings?.applyOn || '');
	const [state, setState] = useState(kirki.getCanvasElement(elementId)?.properties?.settings?.state || 'default');
	const viewports = kirki.getViewPortList();
	const options = [
		{ value: '', title: __('None', 'kirki-ecommerce') },
		{ value: 'md', title: __('All devices', 'kirki-ecommerce') },
		...Object.keys(viewports)
			.filter((id) => id !== 'md')
			.sort((a, b) => viewports[b].value - viewports[a].value)
			.map((id) => ({ value: id, title: `${viewports[id].title} ${__('and below', 'kirki-ecommerce')}` })),
	];

	const updateSetting = (key, value) => {
		const settings = kirki.getCanvasElement(elementId)?.properties?.settings || {};
		kirki.updateElementProperties(elementId, { settings: { ...settings, [key]: value } });
	};

	return (
		<Wrapper>
			<Wrapper type="l-s">
				<Label name={__('State', 'kirki-ecommerce')} />
				<Tabs
					value={Math.max(0, STATES.findIndex((item) => item.value === state))}
					onChange={(_event, index) => {
						updateSetting('state', STATES[index].value);
						setState(STATES[index].value);
					}}
					scrollable={false}
					isSecondary
				>
					{STATES.map((item) => (
						<Tab key={item.value} label={item.label} />
					))}
				</Tabs>
			</Wrapper>
			<Wrapper type="l-s">
				<Label name={__('Show on', 'kirki-ecommerce')} />
				<Select
					value={applyOn}
					options={options}
					onChange={(_event, value) => {
						updateSetting('applyOn', value);
						setApplyOn(value);
					}}
				/>
			</Wrapper>
		</Wrapper>
	);
};

export default FilterApplySettings;
