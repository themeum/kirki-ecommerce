import React from 'react';
import { FORMS, FIELD_STATES, getClosestForm, getFieldStateItem, previewFieldState } from '../EcomForm/forms';
import { removeHyphenAndCapitalize } from '../utils';
import { EcomComponentIcon } from '../../EcommerceIcons/EcomComponentIcon';

const { kirki } = window;
const { Label, Wrapper, Select, Tabs, Tab } = kirki.molecules;
const { useState } = kirki.hooks;
const { __ } = window.wp.i18n;

const TYPES = [
	{ value: 'text', title: __('Text', 'kirki-ecommerce') },
	{ value: 'email', title: __('Email', 'kirki-ecommerce') },
	{ value: 'textarea', title: __('Text area', 'kirki-ecommerce') },
	{ value: 'rating', title: __('Rating', 'kirki-ecommerce') },
	{ value: 'hidden', title: __('Hidden', 'kirki-ecommerce') },
];

/** Input types that are an <input>; the others are a textarea or a container (rating). */
const TAGS = { textarea: 'textarea', rating: 'div' };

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
	return (
		<input
			{...attributes}
			type={properties.type === 'email' ? 'email' : 'text'}
			className={className}
			ref={elementRef}
			readOnly
		/>
	);
};

/** Input type, the form field it sends, and the state of its design (when it has one per state). */
const InputSettings = () => {
	const elementId = kirki.getSelectedElementId();
	const element = kirki.getCanvasElement(elementId);
	const fields = FORMS[getClosestForm(element)?.properties?.type]?.fields || [];
	// The store update does not re-render the right panel by itself.
	const [type, setType] = useState(element?.properties?.type || 'text');
	const [field, setField] = useState(element?.properties?.field || '');
	// A field with a design per state (core/Renderers/Item/FieldStateItem.php): the state the canvas shows.
	const stateItem = getFieldStateItem(element);
	const [state, setState] = useState(stateItem?.properties?.settings?.preview || 'default');
	const update = (properties) => kirki.updateElementProperties(elementId, properties);

	return (
		<Wrapper>
			<Wrapper type="l-s">
				<Label name={__('Type', 'kirki-ecommerce')} />
				<Select
					value={type}
					options={TYPES}
					onChange={(_event, value) => {
						update({ type: value, tag: TAGS[value] || 'input', noEndTag: !TAGS[value] });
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
			{stateItem ? (
				<Wrapper type="l-s">
					<Label name={__('State', 'kirki-ecommerce')} />
					<Tabs
						value={Math.max(0, FIELD_STATES.findIndex((item) => item.value === state))}
						onChange={(_event, index) => {
							previewFieldState(stateItem, FIELD_STATES[index].value);
							setState(FIELD_STATES[index].value);
						}}
						scrollable={false}
						isSecondary
					>
						{FIELD_STATES.map((item) => (
							<Tab key={item.value} label={item.label} />
						))}
					</Tabs>
				</Wrapper>
			) : null}
		</Wrapper>
	);
};

/** Keyed by element: selecting another input shows its own type and field. */
const CustomSettings = () => {
	const elementId = kirki.getSelectedElementId();
	return <InputSettings key={elementId} />;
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
