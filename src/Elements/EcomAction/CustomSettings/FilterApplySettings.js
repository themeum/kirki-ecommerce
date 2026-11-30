import React from 'react';

const { kirki } = window;
const { Label, Wrapper, Select } = kirki.molecules;
const { useState } = kirki.hooks;
const { __ } = window.wp.i18n;

/**
 * "Show on" of a filter panel's Apply button: from which device it shows, like the navigation's
 * hamburger "Show on". While it shows, its filter panels wait for it (Ecommerce/src/preview/scripts/filter/panel.js).
 * Saved as settings.applyOn: a viewport id, 'md' for every device, '' never.
 */
const FilterApplySettings = () => {
	const elementId = kirki.getSelectedElementId();
	// The store update does not re-render the right panel by itself.
	const [applyOn, setApplyOn] = useState(kirki.getCanvasElement(elementId)?.properties?.settings?.applyOn || '');
	const viewports = kirki.getViewPortList();
	const options = [
		{ value: '', title: __('None', 'kirki') },
		{ value: 'md', title: __('All devices', 'kirki') },
		...Object.keys(viewports)
			.filter((id) => id !== 'md')
			.sort((a, b) => viewports[b].value - viewports[a].value)
			.map((id) => ({ value: id, title: `${viewports[id].title} ${__('and below', 'kirki')}` })),
	];

	return (
		<Wrapper type="l-s">
			<Label name={__('Show on', 'kirki')} />
			<Select
				value={applyOn}
				options={options}
				onChange={(_event, value) => {
					const settings = kirki.getCanvasElement(elementId)?.properties?.settings || {};
					kirki.updateElementProperties(elementId, { settings: { ...settings, applyOn: value } });
					setApplyOn(value);
				}}
			/>
		</Wrapper>
	);
};

export default FilterApplySettings;
