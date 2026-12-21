import React from 'react';
import { useProductFilters } from './FilterSettings';

const { kirki } = window;
const { Label, Wrapper, Select } = kirki.molecules;
const { useState } = kirki.hooks;
const { __ } = window.wp.i18n;

/**
 * The filter whose picked values a selected count shows (properties.filterKey), e.g. on a tab. Inside a
 * filter it counts that filter's, so there is nothing to pick. Not in properties.settings: the canvas
 * fetches dynamic content for any element with settings (useDynamicContent) and would show its value.
 */
const FilterSelectedGroupSettings = () => {
	const elementId = kirki.getSelectedElementId();
	const element = kirki.getCanvasElement(elementId);
	const filters = useProductFilters();
	// The store update does not re-render the right panel by itself.
	const [key, setKey] = useState(element?.properties?.filterKey || '');

	let parentId = element?.parentId;
	while (parentId) {
		const parent = kirki.getCanvasElement(parentId);
		if (parent?.properties?.collectionFilter) return null;
		parentId = parent?.parentId;
	}

	const handleFilterChange = (elementId, element, filters, value, setKey) => {
		kirki.updateElementProperties(elementId, { filterKey: value });

		const filter = filters.find((item) => item.id === value);
		const labelId = (element.children || []).find(
			(id) => kirki.getCanvasElement(id)?.name === 'text',
		);

		if (filter && labelId) {
			kirki.updateElementProperties(labelId, {
				contents: [filter.title],
			});
		}

		setKey(value);
	};

	return (
		<Wrapper type="l-s">
			<Label name={__('Filter', 'kirki-ecommerce')} />
			<Select
				value={key}
				options={[
					{ value: '', title: __('Select a filter', 'kirki-ecommerce') },
					...filters.map((filter) => ({ value: filter.id, title: filter.title })),
				]}
				onChange={(_event, value) =>
					handleFilterChange(elementId, element, filters, value, setKey)
				}
			/>
		</Wrapper>
	);
};

export default FilterSelectedGroupSettings;
