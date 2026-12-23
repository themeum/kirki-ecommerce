import React from 'react';
import { FORMS, getClosestForm } from '../EcomForm/forms';
import { removeHyphenAndCapitalize } from '../utils';
import { EcomComponentIcon } from '../../EcommerceIcons/EcomComponentIcon';

const { kirki } = window;
const { Label, Wrapper, Select } = kirki.molecules;
const { useState } = kirki.hooks;
const { __ } = window.wp.i18n;

const TYPES = [
	{ value: 'text', title: __('Text', 'kirki-ecommerce') },
	{ value: 'email', title: __('Email', 'kirki-ecommerce') },
	{ value: 'textarea', title: __('Text area', 'kirki-ecommerce') },
	{ value: 'rating', title: __('Rating', 'kirki-ecommerce') },
	{ value: 'hidden', title: __('Hidden', 'kirki-ecommerce') },
];

/**
 * One field of a kirki-ecom-form (core/Renderers/Input/). properties.field names the server field; the
 * server sets the name, value and rules. A rating input is a container of stars (children with the
 * attribute data-rating-value="1".."5"); the others are an input or a textarea.
 */
const EcomInput = ({ elementId, className, elementRef, renderChildren }) => {
	const element = kirki.getCanvasElement(elementId);
	const properties = element?.properties || {};
	const attributes = kirki.getAllAttributes(element);

	if (properties.type === 'rating') {
		return (
			<div {...attributes} className={className} ref={elementRef}>
				{renderChildren?.()}
			</div>
		);
	}
	if (properties.type === 'textarea') {
		return <textarea {...attributes} className={className} ref={elementRef} readOnly />;
	}
	return <input {...attributes} type="text" className={className} ref={elementRef} readOnly />;
};

/** Input type and the form field it sends. */
const CustomSettings = () => {
	const elementId = kirki.getSelectedElementId();
	const element = kirki.getCanvasElement(elementId);
	const fields = FORMS[getClosestForm(element)?.properties?.type]?.fields || [];
	// The store update does not re-render the right panel by itself.
	const [type, setType] = useState(element?.properties?.type || 'text');
	const [field, setField] = useState(element?.properties?.field || '');
	const update = (properties) => kirki.updateElementProperties(elementId, properties);

	return (
		<Wrapper>
			<Wrapper type="l-s">
				<Label name={__('Type', 'kirki-ecommerce')} />
				<Select
					value={type}
					options={TYPES}
					onChange={(_event, value) => {
						update({ type: value, tag: { textarea: 'textarea', rating: 'div' }[value] || 'input' });
						setType(value);
					}}
				/>
			</Wrapper>
			<Wrapper type="l-s">
				<Label name={__('Field', 'kirki-ecommerce')} />
				<Select
					value={field}
					options={[{ value: '', title: __('Select a field', 'kirki-ecommerce') }, ...fields]}
					onChange={(_event, value) => {
						update({ field: value });
						setField(value);
					}}
				/>
			</Wrapper>
		</Wrapper>
	);
};

export default {
	name: 'kirki-ecom-input',
	title: 'Ecommerce input',
	getTitle: (element) =>
		element?.properties?.field
			? removeHyphenAndCapitalize(element.properties.field.replace(/_/g, '-'))
			: 'Ecommerce input',
	getIcon: () => <EcomComponentIcon />,
	description: 'A field of an ecommerce form',
	category: 'ecommerce',
	visibility: false,
	source: 'KirkiEcommerce',
	children: [],
	properties: { tag: 'input', type: 'text', field: '' },
	rightPanel: {
		position: true,
		layout: true,
		sizing: true,
		typography: true,
		style: true,
		transforms: true,
		transitions: true,
	},
	controls: { margin: true, padding: true, height: true, width: true },
	Component: EcomInput,
	CustomSettings,
};
