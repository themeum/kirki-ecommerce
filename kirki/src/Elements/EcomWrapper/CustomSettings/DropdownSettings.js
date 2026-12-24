import React from 'react';

const { kirki } = window;
const { useState } = kirki.hooks;
const { Label, Wrapper, Select } = kirki.molecules;
const { __ } = window.wp.i18n;

/**
 * Show on and Dismiss of a dropdown (kirki-ecom-wrapper of type sort or currency-dropdown), as the right
 * panel of a Kirki navigation item has them. Stored in properties.dropdown: { showOn, dismissOn }.
 * Rendered by EcomWrapper::dropdown() and opened by src/preview/scripts/dropdown/dropdown.js.
 * The options of the list come from data, so there is no Sub items setting.
 */

const SHOW_ON_OPTIONS = [
	{ value: 'hover', title: __('Hover', 'kirki-ecommerce') },
	{ value: 'click', title: __('Click', 'kirki-ecommerce') },
	{ value: 'always', title: __('Always', 'kirki-ecommerce') },
];

const DISMISS_OPTIONS = [
	{ value: 'mouseleave', title: __('Auto', 'kirki-ecommerce') },
	{ value: 'click', title: __('Click', 'kirki-ecommerce') },
];

const DropdownSettings = () => {
	const elementId = kirki.getSelectedElementId();
	const saved = kirki.getCanvasElement(elementId)?.properties?.dropdown || {};
	// The store update does not re-render the right panel by itself.
	const [dropdown, setDropdown] = useState({ showOn: 'click', dismissOn: 'click', ...saved });

	const update = (changes) => {
		const next = { ...dropdown, ...changes };
		kirki.updateElementProperties(elementId, { dropdown: next });
		setDropdown(next);
	};

	return (
		<>
			<Wrapper type="l-s">
				<Label name={__('Show on', 'kirki-ecommerce')} />
				<Select
					value={dropdown.showOn}
					options={SHOW_ON_OPTIONS}
					onChange={(_event, value) => update({ showOn: value, dismissOn: value === 'click' ? 'click' : 'mouseleave' })}
				/>
			</Wrapper>

			<Wrapper type="l-s">
				<Label name={__('Dismiss', 'kirki-ecommerce')} />
				<Select
					value={dropdown.dismissOn}
					options={DISMISS_OPTIONS}
					onChange={(_event, value) => update({ dismissOn: value })}
				/>
			</Wrapper>
		</>
	);
};

export default DropdownSettings;
