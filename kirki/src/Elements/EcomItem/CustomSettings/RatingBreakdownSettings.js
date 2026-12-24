import React from 'react';

const { kirki } = window;
const { Label, Wrapper, Select } = kirki.molecules;
const { __ } = window.wp.i18n;

const COUNT_FORMATS = [
	{ value: 'numbers', title: __('Numbers', 'kirki-ecommerce') },
	{ value: 'percentage', title: __('Percentage', 'kirki-ecommerce') },
];

const COUNT_META_TYPES = { numbers: 'filter-count', percentage: 'rating-percent' };

const getCountMetas = (id) =>
	(kirki.getCanvasElement(id)?.children || []).flatMap((childId) => {
		const child = kirki.getCanvasElement(childId);
		const isCount =
			child?.name === 'kirki-ecom-meta' && Object.values(COUNT_META_TYPES).includes(child.properties?.type);
		return isCount ? [child] : getCountMetas(childId);
	});

const formatContents = (contents, format) =>
	(Array.isArray(contents) ? contents : [contents]).map((part) =>
		typeof part === 'string' ? part.replace(/%$/, '') + (format === 'percentage' ? '%' : '') : part,
	);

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
	// Written to every state row, so the rows never show different formats. The rows' count metas change type.
	// One update for all of them, so one undo brings everything back.
	const handleChange = (_, value) => {
		const elements = {};
		getStateRows(elementId).forEach((id) => {
			const currentSettings = kirki.getCanvasElement(id)?.properties?.settings || {};
			elements[id] = { settings: { ...currentSettings, countFormat: value } };
			getCountMetas(id).forEach((meta) => {
				elements[meta.id] = {
					type: COUNT_META_TYPES[value],
					contents: formatContents(meta.properties.contents, value),
				};
			});
		});
		kirki.updateElementsProperties({ elements });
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
