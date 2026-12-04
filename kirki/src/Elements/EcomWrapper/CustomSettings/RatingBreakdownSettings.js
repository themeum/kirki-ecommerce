import React from 'react';

const { kirki } = window;
const { Label, Wrapper, Select } = kirki.molecules;
const { __ } = window.wp.i18n;

const TYPE_OPTIONS = [
	{ value: 'percentage', title: __('Percentage', 'kirki-ecommerce') },
	{ value: 'numbers', title: __('Numbers', 'kirki-ecommerce') },
];

const RatingBreakdown = () => {
	const elementId = kirki.getSelectedElementId();
	const settings = kirki.getCanvasElement(elementId)?.properties?.settings || {};
	const selected = TYPE_OPTIONS.find((option) => option.value === settings.type) || TYPE_OPTIONS[0];
	const handleTypeChange = (_, value) => {
		const currentSettings = kirki.getCanvasElement(elementId)?.properties?.settings || {};
		kirki.updateElementProperties(elementId, {
			settings: { ...currentSettings, type: value },
		});
	};

	return (
		<Wrapper>
			<Wrapper type="l-s">
				<Label name={window.wp.i18n.__('Type', 'kirki-ecommerce')} />
				<Select
					options={TYPE_OPTIONS}
					value={selected.value}
					onChange={handleTypeChange}
					size="sm"
				/>
			</Wrapper>
		</Wrapper>
	);
};

export default RatingBreakdown;
