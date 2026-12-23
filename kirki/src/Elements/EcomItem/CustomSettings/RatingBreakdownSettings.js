import React from 'react';

const { kirki } = window;
const { Label, Wrapper, Select } = kirki.molecules;
const { __ } = window.wp.i18n;

const COUNT_FORMATS = [
	{ value: 'numbers', title: __('Numbers', 'kirki-ecommerce') },
	{ value: 'percentage', title: __('Percentage', 'kirki-ecommerce') },
];

const getStateRows = (elementId) => {
	const element = kirki.getCanvasElement(elementId);
	const siblings = kirki.getCanvasElement(element?.parentId)?.children || [];
	const rows = siblings.filter((id) => kirki.getCanvasElement(id)?.properties?.type === 'rating-option');

	return rows.length ? rows : [elementId];
};

const RatingBreakdownSettings = () => {
	const elementId = kirki.getSelectedElementId();
	const settings = kirki.getCanvasElement(elementId)?.properties?.settings || {};
	const selected = COUNT_FORMATS.find((option) => option.value === settings.countFormat) || COUNT_FORMATS[0];
	// Written to every state row, so the rows never show different formats.
	const handleChange = (_, value) => {
		getStateRows(elementId).forEach((id) => {
			const currentSettings = kirki.getCanvasElement(id)?.properties?.settings || {};
			kirki.updateElementProperties(id, { settings: { ...currentSettings, countFormat: value } });
		});
	};

	return (
		<Wrapper>
			<Wrapper type="l-s">
				<Label name={__('Type', 'kirki-ecommerce')} />
				<Select options={COUNT_FORMATS} value={selected.value} onChange={handleChange} size="sm" />
			</Wrapper>
		</Wrapper>
	);
};

export default RatingBreakdownSettings;
